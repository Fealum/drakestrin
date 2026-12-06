<?php

namespace Tests\Feature;

use App\Data\Board\MessageElementData;
use App\Data\Board\PostCompositionData;
use App\Data\User\CreateMessageData;
use App\Jobs\SendWebPush;
use App\Models\Board\Board;
use App\Models\Board\Post;
use App\Models\Board\Thread;
use App\Models\Board\ThreadScene;
use App\Models\Board\ThreadSubscription;
use App\Models\Economy\Inventory;
use App\Models\Territory\Location;
use App\Models\User;
use App\Models\User\Character;
use App\Models\User\Message;
use App\Models\User\WebPushSubscription;
use App\Services\Board\PostWriter;
use App\Services\Board\ThreadNotificationMailer;
use App\Services\Board\ThreadReadService;
use App\Services\Board\ThreadSubscriptionService;
use App\Services\Notifications\PushLinks;
use App\Services\Notifications\PushTargets;
use App\Services\Notifications\WebPushTransport;
use App\Services\User\MessageWriter;
use App\Support\PermissionEntityType;
use App\Support\PushKind;
use App\Support\ThreadEmailFrequency;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Minishlink\WebPush\VAPID;
use RuntimeException;
use Tests\TestCase;

class WebPushTest extends TestCase
{
    use DatabaseTransactions;

    private const DEVICE_COOKIE = 'drachenstein_push_device';

    private User $sender;

    private User $recipient;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Mail::fake();
        config([
            'economy.process_labour_on_request' => false,
            'webpush.enabled' => true,
            'webpush.vapid' => ['subject' => 'https://drakestrin.example'] + VAPID::createVapidKeys(),
        ]);
        $this->sender = User::factory()->create(['password' => Hash::make('sender-test-password')]);
        $this->recipient = User::factory()->create(['password' => Hash::make('recipient-test-password')]);
    }

    public function test_live_status_uses_current_permissions_and_read_state_without_running_mail_catch_up(): void
    {
        $this->getJson(route('notifications.status'))->assertUnauthorized();
        $thread = $this->thread();
        $this->subscribe($this->recipient, $thread);
        $message = $this->writeMessage();
        $this->reply($thread);
        $gate = false;
        Gate::before(function (User $user, string $ability, array $arguments) use (&$gate) {
            return $ability === 'view' && ($arguments[0] ?? null) instanceof Thread ? $gate : null;
        });
        $this->mock(ThreadNotificationMailer::class)->shouldNotReceive('processPending');
        $this->actingAs($this->recipient)->getJson(route('notifications.status'))
            ->assertExactJson(['private_messages' => true, 'subscribed_threads' => false])
            ->assertHeader('Cache-Control', 'no-store, private');

        $gate = true;
        $message->update(['view' => 1]);
        $this->getJson(route('notifications.status'))
            ->assertExactJson(['private_messages' => false, 'subscribed_threads' => true]);
        app(ThreadReadService::class)->markPost($this->recipient, $thread->fresh(), $thread->fresh()->last_post_id);
        $this->getJson(route('notifications.status'))
            ->assertExactJson(['private_messages' => false, 'subscribed_threads' => false]);
    }

    public function test_device_registration_is_validated_private_idempotent_and_account_owned(): void
    {
        $data = $this->browserSubscription('browser-device');
        $this->postJson(route('notifications.store'), $data)->assertUnauthorized();
        $this->actingAs($this->recipient)->postJson(route('notifications.store'), array_replace($data, [
            'endpoint' => 'https://fcm.googleapis.com.example.test/push/invalid',
        ]))->assertUnprocessable()->assertJsonValidationErrors('endpoint');
        $this->postJson(route('notifications.store'), array_replace($data, [
            'keys' => ['p256dh' => 'B'.str_repeat('A', 86), 'auth' => $data['keys']['auth']],
        ]))->assertUnprocessable()->assertJsonValidationErrors('keys.p256dh');

        $id = $this->postJson(route('notifications.store'), $data)
            ->assertOk()->assertCookie(self::DEVICE_COOKIE)->json('id');
        $this->postJson(route('notifications.store'), $data)->assertOk()->assertJsonPath('id', $id);
        $device = WebPushSubscription::findOrFail($id);
        $this->assertSame($data['endpoint'], $device->endpoint);
        $this->assertNotSame($data['endpoint'], $device->getRawOriginal('endpoint'));
        $this->assertNotSame($data['keys']['auth'], $device->getRawOriginal('auth_token'));
        $this->assertTrue($device->thread_replies && $device->private_messages);

        $this->actingAs($this->sender)->postJson(route('notifications.store'), $data)->assertConflict();
        $this->patch(route('notifications.update', $id), ['private_messages' => '1'])->assertNotFound();
        $this->deleteJson(route('notifications.destroy', $id))->assertNoContent();
        $this->assertModelExists($device);

        $this->actingAs($this->recipient)->patch(route('notifications.update', $id), ['private_messages' => '1'])
            ->assertRedirect(route('notifications.settings'));
        $this->assertFalse($device->fresh()->thread_replies);
        $this->withCookie(self::DEVICE_COOKIE, $id)->get(route('notifications.settings'))
            ->assertOk()->assertSee('Dieses Gerät')->assertDontSee($data['endpoint']);
        $this->withCredentials()->deleteJson(route('notifications.destroy', $id))
            ->assertNoContent()->assertCookieExpired(self::DEVICE_COOKIE);
        $this->assertModelMissing($device);
    }

    public function test_logout_revokes_only_this_device_and_a_login_with_another_account_revokes_its_old_binding(): void
    {
        $first = $this->device($this->recipient);
        $second = $this->device($this->recipient);
        $this->actingAs($this->recipient)->withCookie(self::DEVICE_COOKIE, $first->id)
            ->post(route('log.out'))->assertRedirect(route('index'))->assertCookieExpired(self::DEVICE_COOKIE);
        $this->assertModelMissing($first);
        $this->assertModelExists($second);

        $this->withCookie(self::DEVICE_COOKIE, $second->id)->post(route('log.in'), [
            'email' => $this->sender->email,
            'password' => 'sender-test-password',
        ])->assertRedirect();
        $this->assertModelMissing($second);
    }

    public function test_message_and_jobs_commit_or_rollback_together_and_target_only_opted_in_devices(): void
    {
        $first = $this->device($this->recipient);
        $second = $this->device($this->recipient);
        $this->device($this->recipient, ['private_messages' => false]);
        $this->device($this->sender);

        try {
            DB::transaction(function () {
                $this->writeMessage();
                $this->assertCount(2, $this->jobs());
                throw new RuntimeException('rollback');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('rollback', $exception->getMessage());
        }

        $this->assertFalse(Message::query()->unreadFor($this->recipient)->exists());
        $this->assertCount(0, $this->jobs());
        $this->actingAs($this->sender)->post(route('conversation.create', $this->recipient), ['message' => 'Privater Text'])
            ->assertRedirect(route('conversation.view', $this->recipient));
        $this->assertEqualsCanonicalizing([$first->id, $second->id], $this->jobs()->pluck('deviceId')->all());
        $this->assertFalse(str_contains(DB::table('jobs')->where('queue', SendWebPush::QUEUE)->first()->payload, 'Privater Text'));

        config(['webpush.enabled' => false]);
        $this->writeMessage();
        $this->assertCount(2, $this->jobs());
    }

    public function test_all_reply_publication_paths_queue_one_job_per_device_without_self_notifications(): void
    {
        $thread = $this->thread();
        $subscription = $this->subscribe($this->recipient, $thread);
        $this->subscribe($this->sender, $thread);
        $recipientDevice = $this->device($this->recipient);
        $this->device($this->sender);
        $character = Character::factory()->create(['user_id' => $this->sender->id]);
        $other = Character::factory()->create(['user_id' => $this->recipient->id]);
        $this->grantThreadPosting($thread);

        $this->actingAs($this->sender)->post(route('post.create', $thread), [
            'character' => $character->id,
            'message' => 'Normale Antwort',
        ])->assertRedirect();
        $this->assertCount(1, $this->jobs());
        $this->post(route('draft.reply.update', $thread), [
            'intent' => 'publish',
            'version' => 0,
            'character' => $character->id,
            'elements' => [['type' => 'message', 'message' => 'Beitragseditor']],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertCount(2, $this->jobs());

        $location = Location::factory()->create();
        ThreadScene::create([
            'thread_id' => $thread->id, 'location_id' => $location->id,
            'story_started_at' => now()->timestamp, 'created_by_user_id' => $this->sender->id,
        ]);
        $inventory = Inventory::create([
            'item_id' => 1, 'stack' => 2, 'wear' => 0, 'owner_type' => PermissionEntityType::CHARACTER->value,
            'owner_id' => $character->id, 'timelastvalue' => 0, 'data' => '',
        ]);
        $this->post(route('post.create', $thread), [
            'character' => $character->id,
            'recipient' => $other->id,
            'transfer_action' => 'give',
            'inventory' => [$inventory->id => $inventory->id],
            'inventorystack' => [$inventory->id => '1'],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $jobs = $this->jobs();
        $this->assertCount(3, $jobs);
        $this->assertCount(3, $jobs->pluck('contentId')->unique());
        $this->assertSame([$recipientDevice->id], $jobs->pluck('deviceId')->unique()->values()->all());
        $this->assertEquals([$subscription->id], $jobs->pluck('threadSubscriptionId')->unique()->values()->all());
    }

    public function test_delivery_rechecks_permissions_subscription_and_read_state_and_removes_expired_devices(): void
    {
        $thread = $this->thread();
        $subscription = $this->subscribe($this->recipient, $thread);
        $device = $this->device($this->recipient);
        $gate = false;
        Gate::before(function (User $user, string $ability, array $arguments) use (&$gate) {
            return $ability === 'view' && ($arguments[0] ?? null) instanceof Thread ? $gate : null;
        });
        $post = $this->reply($thread);
        $job = $this->jobs()->sole();
        $transport = $this->mock(WebPushTransport::class);
        $transport->shouldNotReceive('send');
        $this->runJob($job);
        $gate = true;
        app(ThreadReadService::class)->markPost($this->recipient, $thread, $post->id);
        $this->runJob($job);
        $freshPost = $this->reply($thread);
        $subscription->delete();
        $this->subscribe($this->recipient, $thread);
        $this->runJob($this->jobs()->firstWhere('contentId', $freshPost->id));

        $message = $this->writeMessage();
        $messageJob = $this->jobs()->firstWhere('kind', PushKind::PrivateMessage);
        $message->update(['view' => 1]);
        $this->runJob($messageJob);
        $message->update(['view' => 0]);

        $transport = $this->mock(WebPushTransport::class);
        $transport->shouldReceive('send')->once()
            ->withArgs(function ($subscription, $payload, $tag, $ttl) use ($device) {
                return $subscription->is($device)
                    && $payload['body'] === 'Neue private Nachricht'
                    && ! str_contains(json_encode($payload), 'Privater Text')
                    && preg_match('/^[a-f0-9]{32}$/', $tag)
                    && $ttl > 0 && $ttl <= 86400;
            })->andReturn(new Response(410));
        $this->runJob($messageJob);
        $this->assertModelMissing($device);
        $this->runJob($messageJob);
    }

    public function test_retry_after_is_honoured_and_jobs_expire(): void
    {
        $this->device($this->recipient);
        $this->writeMessage();
        $job = $this->jobs()->sole()->withFakeQueueInteractions();
        $transport = $this->mock(WebPushTransport::class);
        $transport->shouldReceive('send')->once()->andReturn(new Response(429, ['Retry-After' => '180']));
        $this->runJob($job);
        $job->assertReleased(180);
        $this->travel(25)->hours();
        $this->runJob($job);
    }

    public function test_pilot_restricts_registrations_and_sends_to_the_selected_accounts(): void
    {
        config(['webpush.pilot_user_ids' => [$this->sender->id]]);
        $this->device($this->recipient);
        $this->actingAs($this->recipient)->postJson(route('notifications.store'), $this->browserSubscription('pilot'))
            ->assertForbidden();
        $this->writeMessage();
        $this->assertCount(0, $this->jobs());
    }

    public function test_clicks_require_the_intended_account_and_resume_after_login(): void
    {
        $message = $this->writeMessage();
        $path = app(PushLinks::class)->url(PushKind::PrivateMessage, $message->id, $this->recipient->id);
        $this->get($path)->assertRedirect(route('index'))->assertHeader('Referrer-Policy', 'no-referrer');
        $this->post(route('log.in'), ['email' => $this->recipient->email, 'password' => 'recipient-test-password'])
            ->assertRedirect(url($path));
        $this->get($path)->assertRedirect(route('conversation.view', $this->sender));
        $this->get(route('conversation.view', $this->sender))->assertOk();
        $this->assertFalse($message->fresh()->isUnreadFor($this->recipient));
        $message->delete();
        $this->get($path)->assertRedirect(route('conversation'));

        $this->actingAs($this->sender)->get($path)->assertRedirect(route('notifications.settings'));

        $thread = $this->thread();
        $post = $this->reply($thread);
        $threadPath = app(PushLinks::class)->url(PushKind::ThreadReply, $post->id, $this->recipient->id);
        $this->actingAs($this->recipient)->get($threadPath)->assertRedirect(route('post.view', $post));
        Gate::before(fn (User $user, string $ability) => $ability === 'view' ? false : null);
        $this->get($threadPath)->assertRedirect(route('subscriptions.index'));
    }

    private function browserSubscription(string $suffix): array
    {
        return [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/'.$suffix,
            'keys' => [
                'p256dh' => config('webpush.vapid.publicKey'),
                'auth' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='),
            ],
        ];
    }

    private function device(User $user, array $overrides = []): WebPushSubscription
    {
        $data = $this->browserSubscription(bin2hex(random_bytes(8)));

        return WebPushSubscription::create($overrides + [
            'user_id' => $user->id,
            'endpoint_hash' => hash('sha256', $data['endpoint']),
            'endpoint' => $data['endpoint'],
            'public_key' => $data['keys']['p256dh'],
            'auth_token' => $data['keys']['auth'],
            'thread_replies' => true,
            'private_messages' => true,
        ]);
    }

    private function thread(): Thread
    {
        return Thread::factory()->create(['board_id' => Board::factory()->create()->id]);
    }

    private function subscribe(User $user, Thread $thread): ThreadSubscription
    {
        app(ThreadReadService::class)->preference($user);

        return app(ThreadSubscriptionService::class)->subscribe($user, $thread, ThreadEmailFrequency::NONE);
    }

    private function grantThreadPosting(Thread $thread): void
    {
        foreach (DB::table('permits')->whereIn('name', ['createpost', 'transfer'])->pluck('id') as $permitId) {
            DB::table('permissions')->insert([
                'recipient_type' => PermissionEntityType::USER->value, 'recipient_id' => $this->sender->id,
                'subject_type' => PermissionEntityType::THREAD->value, 'subject_id' => $thread->id,
                'permit_id' => $permitId, 'value' => 2,
            ]);
        }
    }

    private function reply(Thread $thread, ?Character $character = null): Post
    {
        $character ??= Character::factory()->create(['user_id' => $this->sender->id]);

        return app(PostWriter::class)->createComposition(
            $thread, $this->sender, $character->id, new PostCompositionData([new MessageElementData('Antwort')]), '127.0.0.1',
        );
    }

    private function writeMessage(): Message
    {
        return app(MessageWriter::class)->create($this->sender, $this->recipient, new CreateMessageData('Privater Text'));
    }

    private function jobs(): Collection
    {
        return DB::table('jobs')->where('queue', SendWebPush::QUEUE)->orderBy('id')->pluck('payload')
            ->map(fn ($payload) => unserialize(json_decode($payload, true, flags: JSON_THROW_ON_ERROR)['data']['command']));
    }

    private function runJob(SendWebPush $job): void
    {
        $job->handle(app(WebPushTransport::class), app(PushTargets::class), app(PushLinks::class));
    }
}
