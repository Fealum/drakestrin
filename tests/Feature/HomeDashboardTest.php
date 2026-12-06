<?php

namespace Tests\Feature;

use App\Models\Board\Board;
use App\Models\Board\Post;
use App\Models\Board\PostDraft;
use App\Models\Board\Thread;
use App\Models\User;
use App\Models\User\Message;
use App\Models\User\UserPreference;
use App\Support\PermissionEntityType;
use App\Support\ThreadEmailFrequency;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HomeDashboardTest extends TestCase
{
    use DatabaseTransactions;

    public function test_member_home_shows_the_three_latest_accessible_items_in_each_section(): void
    {
        $user = User::factory()->create();
        $people = User::factory()->count(4)->create();
        $board = Board::factory()->create();
        $now = now();

        UserPreference::create([
            'user_id' => $user->id,
            'read_tracking_started_at' => $now->timestamp,
            'read_tracking_started_post_id' => 0,
        ]);

        $threads = collect(range(1, 5))->map(fn (int $number) => Thread::factory()->create([
            'board_id' => $board->id,
            'name' => 'Abonniertes Thema '.$number,
            'last_post_at' => $now->copy()->addMinutes($number),
        ]));

        $hidden = $threads->last();
        DB::table('permissions')->insert([
            'recipient_type' => PermissionEntityType::USER->value,
            'recipient_id' => $user->id,
            'subject_type' => PermissionEntityType::THREAD->value,
            'subject_id' => $hidden->id,
            'permit_id' => DB::table('permits')->where('name', 'show')->value('id'),
            'value' => 0,
        ]);

        foreach ($threads->reverse() as $thread) {
            $user->threadSubscriptions()->create(['thread_id' => $thread->id, 'email_frequency' => ThreadEmailFrequency::NONE]);
        }

        $post = Post::factory()->create([
            'board_id' => $board->id,
            'thread_id' => $threads[3]->id,
            'user_id' => $people[0]->id,
            'time' => $threads[3]->last_post_at,
        ]);
        $threads[3]->update(['last_post_id' => $post->id]);

        foreach (range(1, 4) as $number) {
            PostDraft::forceCreate([
                'user_id' => $user->id,
                'title' => 'Gespeicherter Entwurf '.$number,
                'payload' => [],
                'updated_at' => $now->copy()->addMinutes($number),
            ]);
        }
        $emptyDraft = PostDraft::forceCreate(['user_id' => $user->id, 'payload' => [], 'updated_at' => $now->copy()->addHour()]);
        PostDraft::create(['user_id' => $people[0]->id, 'title' => 'Fremder Entwurf', 'payload' => []]);
        $hiddenDraft = PostDraft::forceCreate([
            'user_id' => $user->id,
            'thread_id' => $hidden->id,
            'payload' => [['type' => 'message', 'message' => 'Ein geheimer Entwurf']],
            'updated_at' => $now->copy()->addHour(),
        ]);

        foreach ($people as $index => $person) {
            Message::forceCreate([
                'sender_user_id' => $user->id,
                'recipient_user_id' => $person->id,
                'message' => 'Eine Nachricht',
                'view' => 0,
                'created_at' => $now->copy()->addMinutes($index),
            ]);
        }
        $newestMessage = Message::forceCreate([
            'sender_user_id' => $people[3]->id,
            'recipient_user_id' => $user->id,
            'message' => 'Die neueste Nachricht',
            'view' => 0,
            'created_at' => $now->copy()->addMinutes(3),
        ]);
        Message::forceCreate([
            'sender_user_id' => $people[0]->id,
            'recipient_user_id' => $people[3]->id,
            'message' => 'Eine fremde Nachricht',
            'view' => 0,
            'created_at' => $now->copy()->addHour(),
        ]);

        $response = $this->actingAs($user)->get('/')->assertOk()
            ->assertSeeInOrder(['Abonniertes Thema 4', 'Abonniertes Thema 3', 'Abonniertes Thema 2', 'Alle Abonnements'])
            ->assertSeeInOrder(['Gespeicherter Entwurf 4', 'Gespeicherter Entwurf 3', 'Gespeicherter Entwurf 2', 'Alle Entwürfe'])
            ->assertSeeInOrder([$people[3]->name, $people[2]->name, $people[1]->name, 'Alle Konversationen', 'Aus Drachenstein'])
            ->assertSee('href="'.route('post.view', $post).'"', false)
            ->assertSee('href="'.route('conversation.view', $people[3]).'"', false)
            ->assertSee('id="index-fief"', false)
            ->assertDontSee('Abonniertes Thema 5')
            ->assertDontSee('Abonniertes Thema 1')
            ->assertDontSee('Gespeicherter Entwurf 1')
            ->assertDontSee('Fremder Entwurf')
            ->assertDontSee('Teil dieser Welt werden')
            ->assertDontSee('wanderer.svg', false);

        $dashboard = $response->viewData('dashboard');
        $this->assertCount(3, $dashboard->threads);
        $this->assertCount(3, $dashboard->drafts);
        $this->assertSame([$people[3]->id, $people[2]->id, $people[1]->id], $dashboard->conversations->pluck('otherUser.id')->all());
        $this->assertSame($newestMessage->id, $dashboard->conversations->first()->latestMessage->id);
        $this->assertSame(2, $dashboard->conversations->first()->messageCount);
        $this->assertModelExists($emptyDraft);
        $this->assertModelExists($hiddenDraft);
        $this->assertSame(0, $newestMessage->fresh()->view);

        $this->get(route('conversation'))->assertOk()->assertSee('2 Nachrichten')->assertSee($people[0]->name);
    }
}
