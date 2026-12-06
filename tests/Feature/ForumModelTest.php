<?php

namespace Tests\Feature;

use App\Data\Board\PostCompositionData;
use App\Data\Economy\InventoryStateChange;
use App\Http\Middleware\FetchPermissions;
use App\Jobs\GenerateMarkdownExport;
use App\Models\Board\Board;
use App\Models\Board\Post;
use App\Models\Board\PostDraft;
use App\Models\Board\Thread as ForumThread;
use App\Models\Board\ThreadScene;
use App\Models\Board\ThreadSubscription;
use App\Models\Economy\Inventory;
use App\Models\Economy\Item;
use App\Models\Territory\Location;
use App\Models\Territory\Territory;
use App\Models\User;
use App\Models\User\Character;
use App\Repositories\Board\ThreadParticipantRepository;
use App\Repositories\Territory\LocationRepository;
use App\Services\Board\ForumFormatter;
use App\Services\Board\PostComposerPreview;
use App\Services\Board\PostComposerViewData;
use App\Services\Board\PostDraftService;
use App\Services\Board\PostElementMigrationAuditor;
use App\Services\Board\PostMarkdownRenderer;
use App\Services\Board\PostMarkerParser;
use App\Services\Board\PostWriter;
use App\Services\Economy\InventoryTimeline;
use App\Services\InventoryService;
use App\Services\MarkdownArchiveExporter;
use App\Services\PermissionService;
use App\Support\InventoryStockState;
use App\Support\PermissionEntityType;
use App\Support\ThreadEmailFrequency;
use App\View\Components\Datetime;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Tests\TestCase;
use ZipArchive;

class ForumModelTest extends TestCase
{
    private string $prefix;

    private int $parentBoardId;

    private int $childBoardId;

    private int $otherBoardId;

    private int $userId;

    private int $characterId;

    private int $secondCharacterId;

    private int $threadId;

    private int $postId;

    private int $postTime;

    private int $locationId;

    private int $originalSetThreadSceneStandard;

    private int $originalEndThreadSceneStandard;

    private int $exportMarkdownPermitId;

    private ?int $originalExportMarkdownPermitStandard;

    private ?int $originalExportMarkdownAdminPermissionValue;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prefix = 'ct_forum_'.substr(str_replace('.', '_', uniqid('', true)), 0, 12);
        $this->postTime = now()->subHour()->timestamp;
        $this->originalSetThreadSceneStandard = (int) DB::table('permits')->where('name', 'setthreadscene')->value('standard');
        $this->originalEndThreadSceneStandard = (int) DB::table('permits')->where('name', 'endthreadscene')->value('standard');
        $this->rememberAndGrantMarkdownExportPermit();

        $user = User::factory()->create([
            'name' => $this->prefix.'_user',
            'password' => 'secret',
            'email' => $this->prefix.'@example.test',
            'regemail' => $this->prefix.'@example.test',
            'regdate' => $this->postTime,
            'lastvisit' => $this->postTime,
            'lastactivity' => $this->postTime,
            'interests' => '',
            'location' => '',
            'work' => '',
            'usertext' => '',
            'wohnort' => '',
        ]);
        $this->userId = $user->id;

        $character = Character::factory()->create([
            'name' => $this->prefix.'_character',
            'regdate' => $this->postTime,
            'interests' => '',
            'location' => '',
            'work' => '',
            'usertext' => '',
            'user_id' => $this->userId,
        ]);
        $this->characterId = $character->id;

        $secondCharacter = Character::factory()->create([
            'name' => $this->prefix.'_second_character',
            'regdate' => $this->postTime + 100,
            'interests' => '',
            'location' => '',
            'work' => '',
            'usertext' => '',
            'user_id' => $this->userId,
        ]);
        $this->secondCharacterId = $secondCharacter->id;

        DB::table('group_user')->insert([
            'user_id' => $this->userId,
            'group_id' => 2,
        ]);

        $parentBoard = Board::factory()->category()->create([
            'parent_id' => 0,
            'name' => $this->prefix.'_parent',
            'password' => '',
            'description' => '',
            'sort' => 1,
            'cat' => 1,
        ]);
        $this->parentBoardId = $parentBoard->id;

        $childBoard = Board::factory()->create([
            'parent_id' => $this->parentBoardId,
            'name' => $this->prefix.'_child',
            'password' => '',
            'description' => '',
            'sort' => 1,
            'cat' => 0,
        ]);
        $this->childBoardId = $childBoard->id;

        $otherBoard = Board::factory()->create([
            'parent_id' => $this->parentBoardId,
            'name' => $this->prefix.'_other_child',
            'password' => '',
            'description' => '',
            'sort' => 2,
            'cat' => 0,
        ]);
        $this->otherBoardId = $otherBoard->id;

        $territoryId = (int) Territory::query()->whereDoesntHave('children')->value('id');
        $location = Location::factory()->create([
            'parent_type' => PermissionEntityType::TERRITORY->value,
            'parent_id' => $territoryId,
            'name' => $this->prefix.'_location',
            'description' => '',
            'priority' => 1,
        ]);
        $this->locationId = $location->id;

        $thread = ForumThread::factory()->create([
            'board_id' => $this->childBoardId,
            'name' => $this->prefix.'_thread',
            'first_post_at' => $this->postTime,
            'last_post_at' => $this->postTime,
        ]);
        $this->threadId = $thread->id;

        $post = Post::factory()->withMessage($this->prefix.'_message')->create([
            'board_id' => $this->childBoardId,
            'thread_id' => $this->threadId,
            'user_id' => $this->userId,
            'character_id' => $this->characterId,
            'time' => $this->postTime,
            'ip' => '127.0.0.1',
        ]);
        $this->postId = $post->id;

        DB::table('threads')
            ->where('id', $this->threadId)
            ->update([
                'post_count' => 1,
                'first_post_id' => $this->postId,
                'last_post_id' => $this->postId,
            ]);

        DB::table('boards')
            ->where('id', $this->childBoardId)
            ->update([
                'thread_count' => 1,
                'post_count' => 1,
                'last_post_id' => $this->postId,
                'last_post_at' => $this->postTime,
            ]);
    }

    protected function tearDown(): void
    {
        DB::table('thread_scenes')
            ->whereIn('thread_id', [$this->threadId])
            ->orWhere('location_id', $this->locationId)
            ->delete();

        $postIds = Post::query()
            ->whereRelation('messages', 'message', 'like', $this->prefix.'%')
            ->orWhere('thread_id', $this->threadId)
            ->pluck('id');
        $transferIds = DB::table('transfers')->whereIn('post_id', $postIds)->pluck('id');

        DB::table('inventory_mutations')
            ->where('source_type', 'transfer')
            ->whereIn('source_id', $transferIds)
            ->delete();
        DB::table('transfer_items')->whereIn('transfer_id', $transferIds)->delete();
        DB::table('transfers')->whereIn('id', $transferIds)->delete();
        DB::table('posts')->whereIn('id', $postIds)->delete();

        $companyIds = DB::table('companies')
            ->where('name', 'like', $this->prefix.'%')
            ->pluck('id');
        $companySiteIds = DB::table('company_sites')->whereIn('company_id', $companyIds)->pluck('id');
        DB::table('company_representatives')->whereIn('company_id', $companyIds)->delete();
        DB::table('company_role_events')->whereIn('company_id', $companyIds)->delete();
        DB::table('company_owners')->whereIn('company_id', $companyIds)->delete();
        DB::table('companies')->whereIn('id', $companyIds)->update(['headquarters_site_id' => null]);
        DB::table('company_sites')->whereIn('company_id', $companyIds)->delete();

        $itemIds = DB::table('items')->where('name', 'like', $this->prefix.'%')->pluck('id');
        DB::table('inventory_mutations')->whereIn('item_id', $itemIds)->delete();

        DB::table('inventories')
            ->where(function ($query) use ($companySiteIds) {
                $query->where(function ($query) {
                    $query->whereIn('owner_id', [$this->characterId, $this->secondCharacterId])
                        ->where('owner_type', PermissionEntityType::CHARACTER->value);
                })->orWhere(function ($query) {
                    $query->where('owner_id', $this->locationId)
                        ->where('owner_type', PermissionEntityType::LOCATION->value);
                })->orWhere(function ($query) use ($companySiteIds) {
                    $query->whereIn('owner_id', $companySiteIds)
                        ->where('owner_type', PermissionEntityType::COMPANY_SITE->value);
                });
            })
            ->delete();

        DB::table('items')
            ->where('name', 'like', $this->prefix.'%')
            ->delete();

        DB::table('companies')->whereIn('id', $companyIds)->delete();

        DB::table('threads')
            ->where('name', 'like', $this->prefix.'%')
            ->delete();

        DB::table('locations')
            ->where('name', 'like', $this->prefix.'%')
            ->delete();

        DB::table('pages')
            ->where('name', 'like', $this->prefix.'%')
            ->delete();

        DB::table('boards')
            ->where('name', 'like', $this->prefix.'%')
            ->delete();

        DB::table('configurations')
            ->where('recipient_type', 0)
            ->where('recipient_id', $this->userId)
            ->where('subject_type', 3)
            ->delete();

        DB::table('permissions')
            ->where(function ($query) {
                $query->where('recipient_id', $this->userId)
                    ->orWhereIn('subject_id', [$this->parentBoardId, $this->childBoardId, $this->otherBoardId]);
            })
            ->delete();

        DB::table('group_user')
            ->where('user_id', $this->userId)
            ->delete();

        DB::table('characters')
            ->where('name', 'like', $this->prefix.'%')
            ->delete();

        DB::table('users')
            ->where('name', 'like', $this->prefix.'%')
            ->delete();

        collect(File::glob(storage_path('app/exports/*'.$this->prefix.'*')) ?: [])
            ->each(fn (string $path) => File::delete($path));

        DB::table('permits')->where('name', 'setthreadscene')->update(['standard' => $this->originalSetThreadSceneStandard]);
        DB::table('permits')->where('name', 'endthreadscene')->update(['standard' => $this->originalEndThreadSceneStandard]);
        $this->restoreMarkdownExportPermit();
        Cache::forget('user_permits:'.$this->userId);
        Cache::forget('user_permissions:'.$this->userId);
        app()->forgetInstance(PermissionService::class);

        parent::tearDown();
    }

    public function test_company_goods_can_be_given_and_received_in_a_scene_at_its_site(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $sceneId = $this->createSceneAt($this->postTime);
        $territoryId = (int) DB::table('territories')->where('type', '5')->value('id');
        $companyId = DB::table('companies')->insertGetId([
            'name' => $this->prefix.'_scene_company',
            'type' => 3,
            'description' => '',
            'territory_id' => $territoryId,
            'thread_id' => 0,
            'volksgeld' => 0,
        ]);
        DB::table('company_owners')->insert([
            'company_id' => $companyId,
            'character_id' => $this->characterId,
            'added_by_user_id' => $this->userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $companySiteId = DB::table('company_sites')->insertGetId([
            'company_id' => $companyId,
            'location_id' => $this->locationId,
            'name' => 'Hauptstandort',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('companies')->where('id', $companyId)->update(['headquarters_site_id' => $companySiteId]);
        $otherLocationId = DB::table('locations')->insertGetId([
            'parent_type' => PermissionEntityType::TERRITORY->value,
            'parent_id' => $territoryId,
            'created_by_user_id' => $this->userId,
            'name' => $this->prefix.'_other_company_location',
            'description' => '',
            'priority' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('company_sites')->insert([
            'company_id' => $companyId,
            'location_id' => $otherLocationId,
            'name' => 'Zweigstelle',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $itemId = $this->createStackableItem($this->prefix.'_company_scene_item');
        $characterInventoryId = DB::table('inventories')->insertGetId([
            'item_id' => $itemId,
            'stack' => 3,
            'wear' => 0,
            'owner_id' => $this->characterId,
            'owner_type' => PermissionEntityType::CHARACTER->value,
            'timelastvalue' => 0,
            'data' => '',
        ]);
        $futureItemId = $this->createStackableItem($this->prefix.'_future_company_item');
        $futureInventoryId = DB::table('inventories')->insertGetId([
            'item_id' => $futureItemId,
            'stack' => 1,
            'wear' => -2,
            'owner_id' => $companySiteId,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
            'timelastvalue' => 0,
            'data' => '',
        ]);
        DB::table('inventory_mutations')->insert([
            'inventory_id' => $futureInventoryId,
            'item_id' => $futureItemId,
            'kind' => 'production',
            'clock' => 'simulation',
            'effective_at' => $this->postTime + 60,
            'source_type' => 'test',
            'source_id' => 1,
            'before_state' => null,
            'after_state' => json_encode([
                'item_id' => $futureItemId,
                'stack' => 1,
                'wear' => -2,
                'owner_type' => PermissionEntityType::COMPANY_SITE->value,
                'owner_id' => $companySiteId,
                'timelastvalue' => 0,
                'data' => '',
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);

        $draftService = app(PostDraftService::class);
        $thread = ForumThread::findOrFail($this->threadId);
        $payload = $draftService->command($draftService->replyState(User::findOrFail($this->userId), $thread)->payload, 'add_transfer');
        $draftService->saveReply($thread, User::findOrFail($this->userId), [
            'character' => $this->characterId,
            'elements' => $draftService->bindAndValidateScenes($payload, $thread),
        ], 0);

        $this->get(route('thread.view', $thread))
            ->assertOk()
            ->assertSee($this->prefix.'_scene_company')
            ->assertSee('<legend>'.$this->prefix.'_scene_company (Hauptstandort)</legend>', false)
            ->assertSee('name="elements[1][source]"', false)
            ->assertSee('value="company_site:'.$companySiteId.'"', false)
            ->assertDontSee($this->prefix.'_future_company_item');

        $this->post('/post/create/'.$this->threadId, [
            'character' => $this->characterId,
            'message' => $this->prefix.'_premature_company_withdrawal',
            'transfer_action' => 'company_withdrawal',
            'company_site' => $companySiteId,
            'recipient' => $this->secondCharacterId,
            'inventory' => [$futureInventoryId => $futureInventoryId],
            'inventorystack' => [$futureInventoryId => '1'],
        ])->assertSessionHasErrors('inventory');
        $this->assertDatabaseMissing('post_messages', ['message' => $this->prefix.'_premature_company_withdrawal']);

        $deposit = $this->post('/post/create/'.$this->threadId, [
            'character' => $this->characterId,
            'message' => $this->prefix.'_company_deposit',
            'transfer_action' => 'company_deposit',
            'company_site' => $companySiteId,
            'inventory' => [$characterInventoryId => $characterInventoryId],
            'inventorystack' => [$characterInventoryId => '2'],
        ]);
        $depositPost = Post::whereRelation('messages', 'message', $this->prefix.'_company_deposit')->firstOrFail();

        $deposit->assertRedirect('/thread/view/'.$this->threadId.'/last#post'.$depositPost->id);
        $this->assertDatabaseHas('transfers', [
            'post_id' => $depositPost->id,
            'thread_scene_id' => $sceneId,
            'sender_type' => PermissionEntityType::CHARACTER->value,
            'sender_id' => $this->characterId,
            'recipient_type' => PermissionEntityType::COMPANY_SITE->value,
            'recipient_id' => $companySiteId,
            'acted_by_character_id' => $this->characterId,
        ]);
        $companyInventoryId = (int) DB::table('inventories')
            ->where('owner_type', PermissionEntityType::COMPANY_SITE->value)
            ->where('owner_id', $companySiteId)
            ->where('item_id', $itemId)
            ->where('wear', -2)
            ->value('id');
        $this->assertGreaterThan(0, $companyInventoryId);

        $this->get(route('thread.view', $this->threadId))
            ->assertOk()
            ->assertDontSee('value="'.$companyInventoryId.'"', false);

        $this->post('/post/create/'.$this->threadId, [
            'character' => $this->characterId,
            'message' => $this->prefix.'_production_company_withdrawal',
            'transfer_action' => 'company_withdrawal',
            'company_site' => $companySiteId,
            'recipient' => $this->secondCharacterId,
            'inventory' => [$companyInventoryId => $companyInventoryId],
            'inventorystack' => [$companyInventoryId => '1'],
        ])->assertSessionHasErrors('inventory');
        $this->assertDatabaseMissing('post_messages', ['message' => $this->prefix.'_production_company_withdrawal']);

        DB::table('inventories')->where('id', $companyInventoryId)->update([
            'wear' => InventoryStockState::RESERVED->value,
        ]);

        $this->get(route('thread.view', $this->threadId))
            ->assertOk()
            ->assertSee('value="'.$companyInventoryId.'"', false);

        $withdrawal = $this->post('/post/create/'.$this->threadId, [
            'character' => $this->characterId,
            'message' => $this->prefix.'_company_withdrawal',
            'transfer_action' => 'company_withdrawal',
            'company_site' => $companySiteId,
            'recipient' => $this->secondCharacterId,
            'inventory' => [$companyInventoryId => $companyInventoryId],
            'inventorystack' => [$companyInventoryId => '1'],
        ]);
        $withdrawalPost = Post::whereRelation('messages', 'message', $this->prefix.'_company_withdrawal')->firstOrFail();

        $withdrawal->assertRedirect('/thread/view/'.$this->threadId.'/last#post'.$withdrawalPost->id);
        $this->assertDatabaseHas('transfers', [
            'post_id' => $withdrawalPost->id,
            'sender_type' => PermissionEntityType::COMPANY_SITE->value,
            'sender_id' => $companySiteId,
            'recipient_type' => PermissionEntityType::CHARACTER->value,
            'recipient_id' => $this->secondCharacterId,
            'acted_by_character_id' => $this->characterId,
        ]);
        $this->assertDatabaseHas('inventories', [
            'item_id' => $itemId,
            'owner_type' => PermissionEntityType::CHARACTER->value,
            'owner_id' => $this->secondCharacterId,
            'stack' => 1,
        ]);

        $this->get('/thread/view/'.$this->threadId)
            ->assertOk()
            ->assertSee('>'.$this->prefix.'_scene_company (Hauptstandort)</a>', false)
            ->assertDontSee('>Hauptstandort</a>', false);
    }

    public function test_board_thread_and_post_relationships_match_legacy_foreign_keys(): void
    {
        $parent = Board::with('children')->findOrFail($this->parentBoardId);
        $childBoard = Board::with(['parent', 'threads.lastPost', 'lastPost'])->findOrFail($this->childBoardId);
        $thread = ForumThread::with(['board', 'posts', 'firstPost', 'lastPost'])->findOrFail($this->threadId);
        $post = Post::with(['board', 'thread'])->findOrFail($this->postId);

        $this->assertTrue($parent->cat);
        $this->assertSame($this->childBoardId, $parent->children->first()->id);

        $this->assertSame($this->parentBoardId, $childBoard->parent->id);
        $this->assertSame($this->threadId, $childBoard->threads->first()->id);
        $this->assertSame($this->postId, $childBoard->lastPost->id);
        $this->assertSame($this->postTime, $childBoard->last_post_at->timestamp);

        $this->assertSame($this->childBoardId, $thread->board->id);
        $this->assertSame($this->postId, $thread->posts->first()->id);
        $this->assertSame($this->postId, $thread->firstPost->id);
        $this->assertSame($this->postId, $thread->lastPost->id);

        $this->assertSame($this->childBoardId, $post->board->id);
        $this->assertSame($this->threadId, $post->thread->id);
        $this->assertTrue($post->messages()->firstOrFail()->smilies);
        $this->assertSame($this->postTime, $post->time->timestamp);
    }

    public function test_forum_and_transfer_write_tables_use_transactional_storage(): void
    {
        $engines = DB::table('information_schema.TABLES')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->whereIn('TABLE_NAME', [
                'boards',
                'threads',
                'posts',
                'users',
                'characters',
                'inventories',
                'transfers',
                'transfer_items',
            ])
            ->pluck('ENGINE', 'TABLE_NAME');

        $this->assertCount(8, $engines);
        $this->assertSame(['InnoDB'], $engines->unique()->values()->all());
    }

    public function test_forum_counter_repair_command_restores_denormalized_counts(): void
    {
        DB::table('threads')
            ->where('id', $this->threadId)
            ->update([
                'post_count' => 99,
                'first_post_id' => 0,
                'first_post_at' => 0,
                'last_post_id' => 0,
                'last_post_at' => 0,
            ]);

        DB::table('boards')
            ->where('id', $this->childBoardId)
            ->update([
                'thread_count' => 99,
                'post_count' => 99,
                'last_post_id' => 0,
                'last_post_at' => 0,
            ]);

        DB::table('users')->where('id', $this->userId)->update(['post_count' => 99]);
        DB::table('characters')->where('id', $this->characterId)->update(['post_count' => 99]);

        $this->artisan(sprintf(
            'forum:repair-counters --threads --boards --users --characters --thread=%d --board=%d --user=%d --character=%d',
            $this->threadId,
            $this->childBoardId,
            $this->userId,
            $this->characterId,
        ))
            ->expectsOutputToContain('Rows repaired:')
            ->assertExitCode(0);

        $thread = DB::table('threads')->where('id', $this->threadId)->first();
        $board = DB::table('boards')->where('id', $this->childBoardId)->first();
        $user = DB::table('users')->where('id', $this->userId)->first();
        $character = DB::table('characters')->where('id', $this->characterId)->first();

        $this->assertSame(1, (int) $thread->post_count);
        $this->assertSame($this->postId, (int) $thread->first_post_id);
        $this->assertSame($this->postTime, (int) $thread->first_post_at);
        $this->assertSame($this->postId, (int) $thread->last_post_id);
        $this->assertSame($this->postTime, (int) $thread->last_post_at);

        $this->assertSame(1, (int) $board->thread_count);
        $this->assertSame(1, (int) $board->post_count);
        $this->assertSame($this->postId, (int) $board->last_post_id);
        $this->assertSame($this->postTime, (int) $board->last_post_at);

        $this->assertSame(1, (int) $user->post_count);
        $this->assertSame(1, (int) $character->post_count);
    }

    public function test_forum_counter_repair_command_can_dry_run_without_updating(): void
    {
        DB::table('threads')
            ->where('id', $this->threadId)
            ->update(['post_count' => 99]);

        $this->artisan('forum:repair-counters --dry-run --threads --thread='.$this->threadId)
            ->expectsOutputToContain('Mismatches found: 1')
            ->assertExitCode(0);

        $this->assertSame(99, (int) DB::table('threads')->where('id', $this->threadId)->value('post_count'));
    }

    public function test_board_export_command_outputs_markdown_archive(): void
    {
        $path = sys_get_temp_dir().'/'.$this->prefix.'_board_export.md';

        $this->artisan('forum:export-board '.$this->childBoardId.' --path='.$path)
            ->expectsOutputToContain('Export written to '.$path)
            ->assertExitCode(0);

        $markdown = File::get($path);
        File::delete($path);

        $this->assertStringContainsString('# Forum '.$this->childBoardId.': '.$this->prefix.'_child', $markdown);
        $this->assertStringContainsString('## Thema '.$this->threadId.': '.$this->prefix.'_thread', $markdown);
        $this->assertStringContainsString('### Beitrag von '.$this->prefix.'_character', $markdown);
        $this->assertStringContainsString($this->prefix.'_message', $markdown);
    }

    public function test_markdown_export_page_lists_finished_exports_and_queues_new_export(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        Queue::fake();

        $directory = storage_path('app/exports');
        File::ensureDirectoryExists($directory);
        $filename = 'markdown-export-'.$this->prefix.'.zip';
        File::put($directory.'/'.$filename, 'finished export');

        $response = $this->get('/export/markdown');

        $response->assertOk();
        $response->assertSee('Markdown-Export erstellen');
        $response->assertSee($filename);
        $response->assertSee('herunterladen');
        $response->assertSee('löschen');

        $createResponse = $this->post('/export/markdown');

        $createResponse->assertRedirect('/export/markdown');
        Queue::assertPushed(GenerateMarkdownExport::class);
    }

    public function test_markdown_export_endpoint_requires_export_permission(): void
    {
        $user = User::factory()->create([
            'name' => $this->prefix.'_no_export_user',
            'email' => $this->prefix.'_no_export@example.test',
            'regemail' => $this->prefix.'_no_export@example.test',
            'regdate' => $this->postTime,
            'lastvisit' => $this->postTime,
            'lastactivity' => $this->postTime,
            'interests' => '',
            'location' => '',
            'work' => '',
            'usertext' => '',
            'wohnort' => '',
        ]);

        $this->mock(MarkdownArchiveExporter::class, function ($mock) {
            $mock->shouldNotReceive('exportTo');
        });

        $response = $this->actingAs($user)->get('/export/markdown');

        $response->assertForbidden();
    }

    public function test_markdown_export_can_download_and_delete_finished_exports(): void
    {
        $this->actingAs(User::findOrFail($this->userId));

        $directory = storage_path('app/exports');
        File::ensureDirectoryExists($directory);
        $filename = 'markdown-export-'.$this->prefix.'-download.zip';
        $path = $directory.'/'.$filename;
        File::put($path, 'finished export');

        $downloadResponse = $this->get('/export/markdown/'.$filename);

        $downloadResponse->assertOk();
        $downloadResponse->assertDownload($filename);

        $deleteResponse = $this->delete('/export/markdown/'.$filename);

        $deleteResponse->assertRedirect('/export/markdown');
        $this->assertFileDoesNotExist($path);
    }

    public function test_markdown_exporter_writes_board_and_encyclopedia_zip(): void
    {
        $this->actingAs(User::findOrFail($this->userId));

        $pageId = DB::table('pages')->insertGetId([
            'sort' => 1,
            'name' => $this->prefix.'_page',
            'title' => $this->prefix.'_page_title',
            'slug' => $this->prefix.'_page',
            'page_id' => 0,
            'text' => $this->prefix.'_page_text',
            'user_id' => $this->userId,
            'created_at' => $this->postTime,
            'activated' => 1,
        ]);
        $childPageId = DB::table('pages')->insertGetId([
            'sort' => 1,
            'name' => $this->prefix.'_child_page',
            'title' => $this->prefix.'_child_page_title',
            'slug' => $this->prefix.'_child_page',
            'page_id' => $pageId,
            'text' => $this->prefix.'_child_page_text',
            'user_id' => $this->userId,
            'created_at' => $this->postTime,
            'activated' => 1,
        ]);

        $path = sys_get_temp_dir().'/'.$this->prefix.'_markdown_export.zip';
        app(MarkdownArchiveExporter::class)->exportTo($path, [$this->parentBoardId], [$pageId]);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));

        $threadPath = 'board/'
            .str_pad((string) $this->parentBoardId, 4, '0', STR_PAD_LEFT).' '.$this->prefix.'_parent/'
            .str_pad((string) $this->childBoardId, 4, '0', STR_PAD_LEFT).' '.$this->prefix.'_child/'
            .str_pad((string) $this->threadId, 4, '0', STR_PAD_LEFT).' '.$this->prefix.'_thread.md';
        $pagePath = 'encyclopedia/'
            .str_pad((string) $pageId, 4, '0', STR_PAD_LEFT).' '.$this->prefix.'_page.md';
        $childPagePath = 'encyclopedia/'
            .str_pad((string) $pageId, 4, '0', STR_PAD_LEFT).' '.$this->prefix.'_page/'
            .str_pad((string) $childPageId, 4, '0', STR_PAD_LEFT).' '.$this->prefix.'_child_page.md';

        $this->assertNotFalse($zip->locateName($threadPath));
        $this->assertNotFalse($zip->locateName($pagePath));
        $this->assertNotFalse($zip->locateName($childPagePath));

        $threadMarkdown = $zip->getFromName($threadPath);
        $pageMarkdown = $zip->getFromName($pagePath);
        $childPageMarkdown = $zip->getFromName($childPagePath);
        $zip->close();
        File::delete($path);

        $this->assertStringContainsString('# Thema: '.$this->prefix.'_thread (ID: '.$this->threadId.')', $threadMarkdown);
        $this->assertStringContainsString('Board: '.$this->prefix.'_child (ID: '.$this->childBoardId.')', $threadMarkdown);
        $this->assertStringContainsString('Erstellt: '.CarbonImmutable::createFromTimestamp($this->postTime, config('app.timezone'))->toIso8601String(), $threadMarkdown);
        $this->assertStringContainsString('## Beitrag 1', $threadMarkdown);
        $this->assertStringContainsString('Charakter: '.$this->prefix.'_character (ID: '.$this->characterId.')', $threadMarkdown);
        $this->assertStringContainsString($this->prefix.'_message', $threadMarkdown);
        $this->assertStringContainsString('# '.$this->prefix.'_page_title (ID: '.$pageId.')', $pageMarkdown);
        $this->assertStringContainsString($this->prefix.'_page_text', $pageMarkdown);
        $this->assertStringContainsString('# '.$this->prefix.'_child_page_title (ID: '.$childPageId.')', $childPageMarkdown);
        $this->assertStringContainsString($this->prefix.'_child_page_text', $childPageMarkdown);
    }

    public function test_sitemap_lists_each_public_page_and_excludes_topics_only_the_viewer_can_read(): void
    {
        $this->app->instance('env', 'production');
        config(['app.url' => 'https://drakestrin.example']);
        $privateThread = ForumThread::factory()->create([
            'board_id' => $this->otherBoardId,
            'name' => $this->prefix.'_private',
        ]);
        $showPermitId = DB::table('permits')->where('name', 'show')->value('id');
        foreach ([0 => 0, $this->userId => 1] as $recipient => $value) {
            DB::table('permissions')->insert([
                'recipient_type' => PermissionEntityType::USER->value,
                'recipient_id' => $recipient,
                'subject_type' => PermissionEntityType::BOARD->value,
                'subject_id' => $this->otherBoardId,
                'permit_id' => $showPermitId,
                'value' => $value,
            ]);
        }
        $this->createExtraPosts(21);

        $this->actingAs(User::findOrFail($this->userId));
        $sitemap = $this->get('/sitemap.xml');
        $sitemap->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $xml = simplexml_load_string($sitemap->streamedContent());
        $this->assertNotFalse($xml);
        $this->assertSame('http://www.sitemaps.org/schemas/sitemap/0.9', $xml->getDocNamespaces()['']);

        $urls = array_map('strval', $xml->xpath('//*[local-name()="loc"]'));
        $topic = 'https://drakestrin.example/thread/view/'.$this->threadId;
        $this->assertContains('https://drakestrin.example/register', $urls);
        $this->assertSame([$topic, $topic.'/2'], array_values(array_filter($urls,
            fn (string $url) => $url === $topic || str_starts_with($url, $topic.'/'))));
        $this->assertNotContains('https://drakestrin.example/thread/view/'.$privateThread->id, $urls);
        $this->get('/thread/view/'.$privateThread->id)->assertOk();
        $this->get('/robots.txt')->assertSee('Sitemap: https://drakestrin.example/sitemap.xml');

        $canonical = '<link rel="canonical" href="'.$topic;
        $this->get('/thread/view/'.$this->threadId.'/1')->assertOk()->assertSee($canonical.'"', false);
        $this->get('/thread/view/'.$this->threadId.'/last')->assertOk()->assertSee($canonical.'/2"', false);
        $this->get('/thread/view/'.$this->threadId.'/3')->assertNotFound();
        $this->get('/board/filter/title:'.$this->prefix)->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
    }

    public function test_legacy_forum_links_redirect_to_their_current_destinations(): void
    {
        $this->createExtraPosts(21);
        $threadUrl = '/thread/view/'.$this->threadId;
        $boardUrl = '/board/filter/board:'.$this->childBoardId;

        $this->get('/forum/thread.php?threadid='.$this->threadId.'&boardid='.$this->childBoardId.'&styleid=1')
            ->assertStatus(301)->assertRedirect($threadUrl);
        $this->get('/forum/wbboard/thread.php?threadid='.$this->threadId.'&page=2&sid=obsolete')
            ->assertStatus(301)->assertRedirect($threadUrl.'/2');
        $this->get('/forum/wbboard/board.php?boardid='.$this->childBoardId)
            ->assertStatus(301)->assertRedirect($boardUrl);
        $this->get('/forum/thread.php?threadid='.$this->threadId.'&page=3')->assertNotFound();
        $this->get('/forum/thread.php?threadid[]='.$this->threadId)->assertNotFound();
        $this->get('/forum/board.php?boardid='.PHP_INT_MAX)->assertNotFound();
        $this->get($threadUrl.'/2?quote='.$this->postId)->assertStatus(301)->assertRedirect($threadUrl.'/2');
        $this->get($threadUrl.'/last?quote='.$this->postId)->assertStatus(301)->assertRedirect($threadUrl.'/last');
    }

    public function test_thread_page_only_loads_posts_from_that_page(): void
    {
        $this->createExtraPosts(21);
        DB::table('threads')->where('id', $this->threadId)->update(['post_count' => 999]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $response = $this->get('/thread/view/'.$this->threadId.'/2')->assertOk();
            $postQueries = collect(DB::getQueryLog())->filter(fn (array $query) =>
                str_starts_with($query['query'], 'select * from `posts` where `posts`.`thread_id` =')
                && (int) $query['bindings'][0] === $this->threadId
            )->pluck('query');
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->assertCount(1, $postQueries);
        $this->assertStringContainsString('limit 20 offset 20', $postQueries->first());
        $this->assertSame(22, $response->viewData('posts')->total());
        $response->assertSee($this->prefix.'_extra_message_21')->assertDontSee($this->prefix.'_extra_message_19');
        $response->assertSee('<title>'.e($this->prefix.'_thread – Seite 2 | '.config('app.name')).'</title>', false);
    }

    public function test_forum_read_routes_render_board_filter_board_detail_and_thread(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $this->createExtraThreads(21);
        $this->createExtraPosts(21);

        $filterResponse = $this->get('/board/filter/date_last:1d');

        $filterResponse->assertOk();
        $filterResponse->assertSee('<form id="filter" role="search"', false);
        $filterResponse->assertSee('<nav class="pagination" aria-label="Themenseiten oberhalb der Liste">', false);
        $filterResponse->assertSee('<nav class="pagination" aria-label="Themenseiten unterhalb der Liste">', false);
        $filterResponse->assertSee('aria-label="Seite 1" aria-current="page">1</a>', false);
        $filterResponse->assertSee('rel="next"', false);
        $filterResponse->assertSee('Weiter zur nächsten Seite');
        $filterResponse->assertDontSee('rel="prev"', false);
        $filterResponse->assertSee('<title>'.e('Forum | '.config('app.name')).'</title>', false);
        $filterResponse->assertSee('Forum');
        $filterResponse->assertSee($this->prefix.'_thread');
        $filterResponse->assertSee($this->prefix.'_character');
        $filterResponse->assertSee('/board/changeshow/'.$this->parentBoardId, false);
        $filterResponse->assertSee('fetch($el.href', false);
        $filterResponse->assertSee("'fa-refresh': loading", false);
        $filterResponse->assertSee("'fa-spin': loading", false);
        $filterResponse->assertSee("classList.remove('fa-toggle-down', 'fa-toggle-right')", false);
        $filterResponse->assertSee('loading = true', false);
        $filterResponse->assertSee('verkürzen');
        $filterResponse->assertSee('Zum ersten ungelesenen Beitrag');
        $filterResponse->assertSee('/board/filter/date_last:1d/2', false);
        $filterResponse->assertDontSee('?page=2', false);
        $this->get('/board/filter/date_last:1d/2')->assertOk()
            ->assertSee('<title>'.e('Forum – Seite 2 | '.config('app.name')).'</title>', false);

        $legacyBoardResponse = $this->get('/board/view/'.$this->childBoardId);

        $legacyBoardResponse->assertRedirect('/board/filter/board:'.$this->childBoardId);

        $boardResponse = $this->get('/board/filter/board:'.$this->childBoardId);

        $boardResponse->assertOk();
        $boardResponse->assertSee($this->prefix.'_child');
        $boardResponse->assertSee($this->prefix.'_thread');
        $boardResponse->assertSee('Zum ersten ungelesenen Beitrag');
        $boardResponse->assertSee('/board/filter/board:'.$this->childBoardId.'/2', false);
        $boardResponse->assertDontSee('?page=2', false);

        $threadResponse = $this->get('/thread/view/'.$this->threadId);

        $threadResponse->assertOk();
        $threadResponse->assertSee($this->prefix.'_thread');
        $threadResponse->assertSee($this->prefix.'_character');
        $threadResponse->assertSee($this->prefix.'_message');
        $threadResponse->assertSee('js/htmx.min.js', false);
        $threadResponse->assertSee('js/alpine.min.js', false);
        $threadResponse->assertSee('/thread/view/'.$this->threadId.'/2', false);
        $threadResponse->assertSee('<nav class="pagination" aria-label="Beitragsseiten oberhalb des Themas">', false);
        $this->assertMatchesRegularExpression('/<article\b[^>]*\bid="post'.$this->postId.'"/', $threadResponse->getContent());
        $threadResponse->assertSee('/thread/edit/'.$this->threadId, false);
        $threadResponse->assertSee('/thread/delete/'.$this->threadId, false);
        $threadResponse->assertSee('/post/edit/'.$this->postId, false);
        $threadResponse->assertSee('/post/delete/'.$this->postId, false);
        $threadResponse->assertSee('form="post-composer" name="intent" value="quote:'.$this->postId.'"', false);
        $threadResponse->assertSee('action="'.route('draft.reply.update', $this->threadId).'"', false);
        $threadResponse->assertSee('id="post-composer"', false);
        $this->assertDatabaseMissing('post_drafts', ['user_id' => $this->userId, 'thread_id' => $this->threadId]);
        $threadResponse->assertDontSee('?page=2', false);
        $threadResponse->assertSee('1 Aufrufe');
        $threadResponse->assertSee('(Neu)');
        $threadResponse->assertDontSee('name="newpost"', false);

        $this->assertDatabaseHas('threads', [
            'id' => $this->threadId,
            'views' => 1,
        ]);

        $secondThreadResponse = $this->get('/thread/view/'.$this->threadId);

        $secondThreadResponse->assertOk();
        $secondThreadResponse->assertDontSee('(Neu)');
        $this->assertDatabaseHas('threads', [
            'id' => $this->threadId,
            'views' => 2,
        ]);

        $emptyDraftResponse = $this->post(route('draft.reply.update', $this->threadId), [
            'version' => 0,
            'character' => $this->characterId,
            'intent' => 'save',
            'elements' => [['type' => 'message', 'message' => '', 'smilies' => '1']],
        ]);
        $emptyDraftResponse->assertRedirect(route('thread.view', $this->threadId).'#post-composer');
        $this->assertDatabaseMissing('post_drafts', ['user_id' => $this->userId, 'thread_id' => $this->threadId]);

        $quotedThreadResponse = $this->post(route('draft.reply.update', $this->threadId), [
            'version' => 0,
            'character' => $this->characterId,
            'intent' => 'quote:'.$this->postId,
            'elements' => [['type' => 'message', 'message' => 'Eigener Anfang', 'smilies' => '1']],
        ]);
        $quotedThreadResponse->assertRedirect(route('thread.view', $this->threadId).'#post-composer');
        $draft = PostDraft::query()->where('user_id', $this->userId)->where('thread_id', $this->threadId)->firstOrFail();
        $this->assertStringContainsString('Eigener Anfang', $draft->payload[0]['message']);
        $this->assertStringContainsString('[q='.$this->prefix.'_character]'.$this->prefix.'_message[/q]', $draft->payload[0]['message']);
        $secondQuote = $this->post(route('draft.reply.update', $this->threadId), [
            'version' => $draft->version,
            'character' => $this->characterId,
            'intent' => 'quote:'.$this->postId,
            'elements' => $draft->payload,
        ]);
        $secondQuote->assertRedirect(route('thread.view', $this->threadId).'#post-composer');
        $draft->refresh();
        $this->assertSame(2, substr_count($draft->payload[0]['message'], '[q='.$this->prefix.'_character]'));
        $this->followRedirects($quotedThreadResponse)->assertSee('Eigener Anfang');

        $pageTwoCommand = $this->post(route('draft.reply.update', $this->threadId), [
            'version' => $draft->version,
            'thread_page' => 2,
            'character' => $this->characterId,
            'intent' => 'insert:add_message:1',
            'elements' => $draft->payload,
        ]);
        $pageTwoCommand->assertRedirect(route('thread.view', ['thread' => $this->threadId, 'page' => 2]).'#post-composer');
        $this->followRedirects($pageTwoCommand)->assertSee('name="thread_page" value="2"', false);
    }

    public function test_thread_posts_render_legacy_bbcode_and_smilies_safely(): void
    {
        $this->actingAs(User::findOrFail($this->userId));

        DB::table('post_messages')
            ->whereIn('post_element_id', DB::table('post_elements')->where('post_id', $this->postId)->where('type', 'message')->select('id'))
            ->update([
                'message' => '[b]'.$this->prefix.'_bold[/b]'.PHP_EOL
                    .'[h]'.$this->prefix.'_action[/h]'.PHP_EOL
                    .'[q='.$this->prefix.'_character]'.$this->prefix.'_quote[/q]'.PHP_EOL
                    .'Warten... "Hallo" - "Welt"'.PHP_EOL
                    .':) <script>alert(1)</script>',
                'smilies' => 1,
            ]);

        $response = $this->get('/thread/view/'.$this->threadId);

        $response->assertOk();
        $response->assertSee('<b>'.$this->prefix.'_bold</b>', false);
        $response->assertSee('<div class="action post">'.$this->prefix.'_action</div>', false);
        $response->assertSee('<blockquote><cite>'.$this->prefix.'_character</cite>'.$this->prefix.'_quote</blockquote>', false);
        $response->assertSee('Warten… »Hallo«', false);
        $response->assertSee('–', false);
        $response->assertSee('»Welt«', false);
        $response->assertSee('/images/emoticon/30.gif', false);
        $response->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
        $response->assertDontSee('<script>alert(1)</script>', false);

        $this->get('/img/emoticon/30.gif')->assertRedirect('/images/emoticon/30.gif');

        DB::table('post_messages')
            ->whereIn('post_element_id', DB::table('post_elements')->where('post_id', $this->postId)->where('type', 'message')->select('id'))
            ->update(['message' => ':)', 'smilies' => 0]);

        $withoutSmilies = $this->get('/thread/view/'.$this->threadId);

        $withoutSmilies->assertOk();
        $withoutSmilies->assertSee(':)', false);
    }

    public function test_board_tree_toggle_persists_show_setting_and_can_be_used_without_javascript(): void
    {
        $this->actingAs(User::findOrFail($this->userId));

        $response = $this->get('/board/changeshow/'.$this->parentBoardId.'/0');

        $response->assertRedirect();
        $this->assertDatabaseHas('configurations', [
            'recipient_type' => 0,
            'recipient_id' => $this->userId,
            'subject_type' => 3,
            'subject_id' => $this->parentBoardId,
            'setting' => 4,
            'value' => 0,
        ]);

        $collapsed = $this->get('/board');

        $collapsed->assertOk();
        $collapsed->assertSee('fa-toggle-right', false);
        $collapsed->assertSee('erweitern');
        $collapsed->assertSee('style="display: none;"', false);

        $ajaxResponse = $this->get('/board/changeshow/'.$this->parentBoardId.'/1/1');

        $ajaxResponse->assertOk();
        $ajaxResponse->assertSeeText('1');
        $this->assertDatabaseHas('configurations', [
            'recipient_type' => 0,
            'recipient_id' => $this->userId,
            'subject_type' => 3,
            'subject_id' => $this->parentBoardId,
            'setting' => 4,
            'value' => 1,
        ]);
    }

    public function test_online_sidebar_prunes_entries_without_existing_users(): void
    {
        DB::table('onlines')->insert([
            'time' => now()->timestamp,
            'ip' => '127.0.0.1',
            'user_id' => 999999999,
            'browser' => 'test',
            'controller' => 'Board',
            'action' => 'filter',
            'location' => null,
            'route' => 'board',
        ]);

        $this->actingAs(User::findOrFail($this->userId));

        $response = $this->get('/board');

        $response->assertOk();
        $response->assertDontSee('Unbekannter Nutzer');
        $this->assertDatabaseMissing('onlines', [
            'user_id' => 999999999,
        ]);
    }

    public function test_board_permission_readout_and_create_form_use_permission_rules(): void
    {
        $showPermitId = (int) DB::table('permits')->where('name', 'show')->value('id');
        $createPostPermitId = (int) DB::table('permits')->where('name', 'createpost')->value('id');
        $createPermissionPermitId = (int) DB::table('permits')->where('name', 'createpermission')->value('id');

        $createPostPermissionId = DB::table('permissions')->insertGetId([
            'recipient_type' => 0,
            'recipient_id' => $this->userId,
            'subject_type' => 3,
            'subject_id' => $this->childBoardId,
            'permit_id' => $createPermissionPermitId,
            'value' => 1,
        ]);

        DB::table('permissions')->insert([
            'recipient_type' => 0,
            'recipient_id' => $this->userId,
            'subject_type' => 3,
            'subject_id' => $this->childBoardId,
            'permit_id' => $createPostPermitId,
            'value' => 0,
        ]);

        $this->actingAs(User::findOrFail($this->userId));

        $readout = $this->get('/board/permissions/'.$this->childBoardId);

        $readout->assertOk();
        $readout->assertSee('Rechte des Forums');
        $readout->assertSee('Neues Recht anlegen');
        $readout->assertSee('Beiträge erstellen');
        $readout->assertSee('createpost: 0');
        $readout->assertSee($this->prefix.'_user');
        $readout->assertSee('/permission/edit/'.$createPostPermissionId, false);
        $readout->assertSee('/permission/delete/'.$createPostPermissionId, false);

        $form = $this->get('/permission/create/board/'.$this->childBoardId);

        $form->assertOk();
        $form->assertSee('Neues Recht');
        $form->assertSee('Art des Rechteempfängers');
        $form->assertSee('createpost');

        $create = $this->post('/permission/create/board/'.$this->childBoardId, [
            'recipient_type' => '0',
            'recipient_id' => (string) $this->userId,
            'permit_id' => (string) $showPermitId,
            'value' => '2',
        ]);

        $create->assertRedirect('/board/permissions/'.$this->childBoardId);
        $this->assertDatabaseHas('permissions', [
            'recipient_type' => 0,
            'recipient_id' => $this->userId,
            'subject_type' => 3,
            'subject_id' => $this->childBoardId,
            'permit_id' => $showPermitId,
            'value' => 2,
        ]);

        $editForm = $this->get('/permission/edit/'.$createPostPermissionId);

        $editForm->assertOk();
        $editForm->assertSee('Recht bearbeiten');
        $editForm->assertSee('editpermission', false);
        $editForm->assertSee('createpost');

        $edit = $this->post('/permission/edit/'.$createPostPermissionId, [
            'recipient_type' => '0',
            'recipient_id' => (string) $this->userId,
            'permit_id' => (string) $createPostPermitId,
            'value' => '1',
        ]);

        $edit->assertRedirect('/board/permissions/'.$this->childBoardId);
        $this->assertDatabaseHas('permissions', [
            'id' => $createPostPermissionId,
            'permit_id' => $createPostPermitId,
            'value' => 1,
        ]);

        $deleteForm = $this->get('/permission/delete/'.$createPostPermissionId);

        $deleteForm->assertOk();
        $deleteForm->assertSee('Recht löschen');
        $deleteForm->assertSee('deletepermission', false);

        $delete = $this->post('/permission/delete/'.$createPostPermissionId, [
            'delete' => '1',
        ]);

        $delete->assertRedirect('/board/permissions/'.$this->childBoardId);
        $this->assertDatabaseMissing('permissions', [
            'id' => $createPostPermissionId,
        ]);
    }

    public function test_post_ip_page_shows_author_ips_and_other_users_with_same_ip(): void
    {
        $otherUserId = DB::table('users')->insertGetId([
            'name' => $this->prefix.'_same_ip_user',
            'password' => 'secret',
            'email' => $this->prefix.'_same_ip@example.test',
            'regemail' => $this->prefix.'_same_ip@example.test',
            'regdate' => $this->postTime,
            'lastvisit' => $this->postTime,
            'lastactivity' => $this->postTime,
            'interests' => '',
            'location' => '',
            'work' => '',
            'usertext' => '',
            'wohnort' => '',
        ]);

        Post::factory()->withMessage($this->prefix.'_other_ip_message')->create([
            'board_id' => $this->childBoardId,
            'thread_id' => $this->threadId,
            'user_id' => $this->userId,
            'character_id' => $this->characterId,
            'time' => $this->postTime + 1,
            'ip' => '192.0.2.44',
        ]);

        Post::factory()->withMessage($this->prefix.'_same_ip_message')->create([
            'board_id' => $this->childBoardId,
            'thread_id' => $this->threadId,
            'user_id' => $otherUserId,
            'character_id' => $this->characterId,
            'time' => $this->postTime + 2,
            'ip' => '127.0.0.1',
        ]);

        $this->actingAs(User::findOrFail($this->userId));

        $threadPage = $this->get('/thread/view/'.$this->threadId);

        $threadPage->assertOk();
        $threadPage->assertSee(route('post.ip', ['post' => $this->postId]), false);

        $ipPage = $this->get('/post/ip/'.$this->postId);

        $ipPage->assertOk();
        $ipPage->assertSee('IP-Adresse dieses Beitrags');
        $ipPage->assertSee('127.0.0.1');
        $ipPage->assertSee('192.0.2.44');
        $ipPage->assertSee($this->prefix.'_same_ip_user');
        $ipPage->assertSee('Autor dieses Beitrags');
    }

    public function test_advanced_board_filters_and_autocomplete_endpoints_match_legacy_keys(): void
    {
        $this->actingAs(User::findOrFail($this->userId));

        $filterPage = $this->get('/board');

        $filterPage->assertOk();
        $filterPage->assertSee('Nutzer hat Thema eröffnet');
        $filterPage->assertSee('Charakter hat im Thema geschrieben');
        $filterPage->assertSee('Erstellt am oder seit');
        $filterPage->assertSee('boardPersonFilter', false);
        $filterPage->assertSee('ajax__getusers', false);
        $filterPage->assertSee('ajax__getchars', false);

        $redirect = $this->post('/board/setfilter', [
            'user_first' => (string) $this->userId,
            'user_contains' => (string) $this->userId,
            'user_last' => (string) $this->userId,
            'char_first' => (string) $this->characterId,
            'char_contains' => (string) $this->characterId,
            'char_last' => (string) $this->characterId,
            'date_first' => '7d',
            'date_last' => '7d',
        ]);

        $redirect->assertRedirect('/board/filter/user_first:'.$this->userId
            .';user_contains:'.$this->userId
            .';user_last:'.$this->userId
            .';char_first:'.$this->characterId
            .';char_contains:'.$this->characterId
            .';char_last:'.$this->characterId
            .';date_first:7d;date_last:7d');

        $filtered = $this->get('/board/filter/user_first:'.$this->userId.';char_contains:'.$this->characterId.';date_last:7d');

        $filtered->assertOk();
        $filtered->assertSee($this->prefix.'_thread');
        $filtered->assertSee($this->prefix.'_user');
        $filtered->assertSee($this->prefix.'_character');
        $filtered->assertSee('value="'.$this->userId.'"', false);
        $filtered->assertSee('value="'.$this->characterId.'"', false);

        $userSearch = $this->getJson('/board/ajax__getusers?q='.$this->prefix);

        $userSearch->assertOk();
        $userSearch->assertJsonFragment([
            'id' => $this->userId,
            'name' => $this->prefix.'_user',
        ]);

        $characterSearch = $this->getJson('/board/ajax__getchars?q='.$this->prefix);

        $characterSearch->assertOk();
        $characterSearch->assertJsonFragment([
            'id' => $this->characterId,
            'name' => $this->prefix.'_character',
        ]);
    }

    public function test_post_can_be_created_edited_and_deleted_with_counter_updates(): void
    {
        $this->actingAs(User::findOrFail($this->userId));

        $createResponse = $this->post('/post/create/'.$this->threadId, [
            'character' => $this->characterId,
            'message' => $this->prefix.'_created_post',
            'smilies' => '1',
        ]);

        $createdPost = Post::whereRelation('messages', 'message', $this->prefix.'_created_post')->firstOrFail();

        $createResponse->assertRedirect('/thread/view/'.$this->threadId.'/last#post'.$createdPost->id);
        $this->assertDatabaseHas('threads', [
            'id' => $this->threadId,
            'post_count' => 2,
            'last_post_id' => $createdPost->id,
        ]);
        $this->assertDatabaseHas('boards', [
            'id' => $this->childBoardId,
            'post_count' => 2,
            'last_post_id' => $createdPost->id,
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $this->userId,
            'post_count' => 2,
        ]);
        $this->assertDatabaseHas('characters', [
            'id' => $this->characterId,
            'post_count' => 2,
        ]);

        $viewResponse = $this->get('/post/view/'.$createdPost->id);

        $viewResponse->assertRedirect('/thread/view/'.$this->threadId.'#post'.$createdPost->id);

        $editPage = $this->get('/post/edit/'.$createdPost->id);

        $editPage->assertOk();
        $editPage->assertSee('Beitrag bearbeiten');
        $editPage->assertSee($this->prefix.'_created_post');

        $editResponse = $this->post('/post/edit/'.$createdPost->id, [
            'character' => $this->secondCharacterId,
            'message' => $this->prefix.'_edited_post',
        ]);

        $editResponse->assertRedirect('/thread/view/'.$this->threadId.'#post'.$createdPost->id);
        $this->assertDatabaseHas('posts', [
            'id' => $createdPost->id,
            'character_id' => $this->secondCharacterId,
        ]);
        $this->assertSame($this->prefix.'_edited_post', Post::findOrFail($createdPost->id)->messageText());
        $this->assertDatabaseHas('characters', [
            'id' => $this->characterId,
            'post_count' => 1,
        ]);
        $this->assertDatabaseHas('characters', [
            'id' => $this->secondCharacterId,
            'post_count' => 1,
        ]);

        $deletePage = $this->get('/post/delete/'.$createdPost->id);

        $deletePage->assertOk();
        $deletePage->assertSee('Beitrag löschen');
        $deletePage->assertSee($this->prefix.'_edited_post');

        $deleteResponse = $this->post('/post/delete/'.$createdPost->id, [
            'delete' => '1',
        ]);

        $deleteResponse->assertRedirect('/thread/view/'.$this->threadId);
        $this->assertDatabaseMissing('posts', [
            'id' => $createdPost->id,
        ]);
        $this->assertDatabaseHas('threads', [
            'id' => $this->threadId,
            'post_count' => 1,
            'last_post_id' => $this->postId,
        ]);
        $this->assertDatabaseHas('boards', [
            'id' => $this->childBoardId,
            'post_count' => 1,
            'last_post_id' => $this->postId,
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $this->userId,
            'post_count' => 1,
        ]);
        $this->assertDatabaseHas('characters', [
            'id' => $this->secondCharacterId,
            'post_count' => 0,
        ]);
    }

    public function test_post_create_can_create_a_new_character_inline(): void
    {
        $this->actingAs(User::findOrFail($this->userId));

        $createResponse = $this->post('/post/create/'.$this->threadId, [
            'character' => 'new',
            'newcharname' => $this->prefix.'_inline_character',
            'message' => $this->prefix.'_inline_character_post',
            'smilies' => '1',
        ]);

        $newCharacterId = DB::table('characters')
            ->where('name', $this->prefix.'_inline_character')
            ->value('id');
        $createdPost = Post::whereRelation('messages', 'message', $this->prefix.'_inline_character_post')->firstOrFail();

        $createResponse->assertRedirect('/thread/view/'.$this->threadId.'/last#post'.$createdPost->id);
        $this->assertDatabaseHas('characters', [
            'id' => $newCharacterId,
            'user_id' => $this->userId,
            'usertext' => '',
            'post_count' => 1,
        ]);
        $this->assertDatabaseHas('posts', [
            'id' => $createdPost->id,
            'character_id' => $newCharacterId,
            'user_id' => $this->userId,
        ]);
        $this->assertSame($this->prefix.'_inline_character_post', Post::findOrFail($createdPost->id)->messageText());
        $this->assertDatabaseHas('threads', [
            'id' => $this->threadId,
            'post_count' => 2,
            'last_post_id' => $createdPost->id,
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $this->userId,
            'post_count' => 2,
        ]);
    }

    public function test_thread_scene_can_be_set_changed_ended_and_is_listed_on_location(): void
    {
        $this->setPermitStandard('setthreadscene', 2);
        $this->setPermitStandard('endthreadscene', 2);
        $this->actingAs(User::findOrFail($this->userId));
        $startedAt = CarbonImmutable::createFromTimestamp($this->postTime + 10, config('app.timezone'))->setSecond(0);
        $firstPost = app(PostWriter::class)->createComposition(
            ForumThread::findOrFail($this->threadId),
            User::findOrFail($this->userId),
            $this->characterId,
            PostCompositionData::fromArray([
                ['type' => 'scene_transition', 'scene_action' => 'start', 'scene_key' => 'first-scene', 'location_id' => $this->locationId, 'story_at' => $startedAt->timestamp],
                ['type' => 'message', 'message' => 'Die Szene beginnt.', 'smilies' => true],
            ]),
            '127.0.0.1',
        );
        $firstSceneId = (int) DB::table('thread_scenes')
            ->where('thread_id', $this->threadId)
            ->where('location_id', $this->locationId)
            ->value('id');

        $this->assertDatabaseHas('thread_scenes', [
            'id' => $firstSceneId,
            'thread_id' => $this->threadId,
            'location_id' => $this->locationId,
            'story_started_at' => $startedAt->timestamp,
            'story_ended_at' => null,
        ]);

        $threadPage = $this->get('/thread/view/'.$this->threadId);
        $threadPage->assertOk();
        $threadPage->assertSee($this->prefix.'_location');
        $threadPage->assertSee('Die Szene beginnt.');

        $secondLocation = Location::factory()->create([
            'parent_type' => PermissionEntityType::LOCATION->value,
            'parent_id' => $this->locationId,
            'name' => $this->prefix.'_second_location',
            'description' => '',
            'priority' => 2,
        ]);

        $changedAt = CarbonImmutable::createFromTimestamp($this->postTime + 20, config('app.timezone'))->setSecond(0);
        $changePost = app(PostWriter::class)->createComposition(
            ForumThread::findOrFail($this->threadId),
            User::findOrFail($this->userId),
            $this->characterId,
            PostCompositionData::fromArray([
                ['type' => 'scene_transition', 'scene_action' => 'start', 'scene_key' => 'second-scene', 'location_id' => $secondLocation->id, 'story_at' => $changedAt->timestamp],
            ]),
            '127.0.0.1',
        );
        $this->assertDatabaseHas('thread_scenes', [
            'id' => $firstSceneId,
            'ends_at_post_id' => $changePost->id,
            'story_ended_at' => $changedAt->timestamp,
        ]);
        $this->assertNotNull(DB::table('thread_scenes')->where('id', $firstSceneId)->value('ended_at'));

        $endedAt = CarbonImmutable::createFromTimestamp($this->postTime + 30, config('app.timezone'))->setSecond(0);
        app(PostWriter::class)->createComposition(
            ForumThread::findOrFail($this->threadId),
            User::findOrFail($this->userId),
            $this->characterId,
            PostCompositionData::fromArray([
                ['type' => 'scene_transition', 'scene_action' => 'end', 'story_at' => $endedAt->timestamp],
            ]),
            '127.0.0.1',
        );
        $this->assertDatabaseHas('thread_scenes', [
            'thread_id' => $this->threadId,
            'location_id' => $secondLocation->id,
            'story_ended_at' => $endedAt->timestamp,
        ]);

        $locationPage = $this->get('/location/view/'.$this->locationId);
        $locationPage->assertOk();
        $locationPage->assertSee($this->prefix.'_thread');
    }

    public function test_thread_can_be_created_with_an_initial_scene_transactionally(): void
    {
        $this->setPermitStandard('setthreadscene', 2);
        $this->actingAs(User::findOrFail($this->userId));
        $storyStartedAt = CarbonImmutable::createFromTimestamp($this->postTime, config('app.timezone'))->setSecond(0);

        $response = $this->post('/thread/create/'.$this->childBoardId, [
            'board' => $this->childBoardId,
            'character' => $this->characterId,
            'name' => $this->prefix.'_scene_thread',
            'message' => $this->prefix.'_scene_thread_post',
            'scene_location' => $this->locationId,
            'scene_story_started_at' => $storyStartedAt->format('Y-m-d\TH:i'),
            'smilies' => '1',
        ]);

        $thread = ForumThread::where('name', $this->prefix.'_scene_thread')->firstOrFail();

        $response->assertRedirect('/thread/view/'.$thread->id);
        $this->assertDatabaseHas('thread_scenes', [
            'thread_id' => $thread->id,
            'location_id' => $this->locationId,
            'story_started_at' => $storyStartedAt->timestamp,
            'created_by_user_id' => $this->userId,
            'ended_at' => null,
        ]);
        $this->assertDatabaseHas('threads', [
            'id' => $thread->id,
            'post_count' => 1,
        ]);
        $this->assertDatabaseHas('boards', [
            'id' => $this->childBoardId,
            'thread_count' => 2,
            'post_count' => 2,
        ]);
    }

    public function test_thread_view_rescues_legacy_inventory_transfer_form(): void
    {
        $this->actingAs(User::findOrFail($this->userId));

        DB::table('thread_scenes')->insert([
            'thread_id' => $this->threadId,
            'location_id' => $this->locationId,
            'starts_at_post_id' => null,
            'ends_at_post_id' => null,
            'story_started_at' => $this->postTime,
            'story_ended_at' => null,
            'ended_at' => null,
            'created_by_user_id' => $this->userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $itemId = DB::table('items')->insertGetId([
            'item' => '',
            'name' => $this->prefix.'_apple',
            'wearable' => 0,
            'stackable' => 1,
            'description' => '',
            'valueplus' => '',
            'value' => 0,
            'scriptid' => '',
            'user__for' => '',
            'unit' => '',
            'weight' => 1,
            'img' => 7,
            'data' => '',
            'user__from' => '0',
        ]);
        $inventoryId = DB::table('inventories')->insertGetId([
            'item_id' => $itemId,
            'stack' => 3,
            'wear' => 0,
            'owner_id' => $this->characterId,
            'owner_type' => 6,
            'timelastvalue' => 0,
            'data' => '',
        ]);
        $secondInventoryId = DB::table('inventories')->insertGetId([
            'item_id' => $itemId,
            'stack' => 2,
            'wear' => 0,
            'owner_id' => $this->secondCharacterId,
            'owner_type' => PermissionEntityType::CHARACTER->value,
            'timelastvalue' => 0,
            'data' => '',
        ]);

        $draftService = app(PostDraftService::class);
        $thread = ForumThread::findOrFail($this->threadId);
        $payload = $draftService->command($draftService->replyState(User::findOrFail($this->userId), $thread)->payload, 'add_transfer');
        $draft = $draftService->saveReply($thread, User::findOrFail($this->userId), [
            'character' => $this->characterId,
            'elements' => $draftService->bindAndValidateScenes($payload, $thread),
        ], 0);
        $threadPage = $this->get(route('thread.view', $thread));

        $threadPage->assertOk();
        $threadPage->assertDontSee('href="#newaction"', false);
        $threadPage->assertDontSee('name="newtransfer"', false);
        $threadPage->assertDontSee('showActionPanel(window.location.hash === \'#newaction\' ? \'newaction\' : \'newpost\');', false);
        $threadPage->assertDontSee('/transfer/transfer/'.$this->threadId, false);
        $threadPage->assertSee(route('draft.reply.update', $thread), false);
        $threadPage->assertSee('name="elements[1][source]"', false);
        $threadPage->assertSee('value="character"', false);
        $threadPage->assertSee('value="location:'.$this->locationId.'"', false);
        $threadPage->assertSee('name="elements[1][inventory]['.$inventoryId.']"', false);
        $threadPage->assertSee('name="elements[1][inventorystack]['.$inventoryId.']"', false);
        $threadPage->assertSee('name="elements[1][recipient_party]"', false);
        $threadPage->assertSee('Charakterauswahl übernehmen');
        $threadPage->assertSee('Quelle übernehmen');
        $this->assertMatchesRegularExpression(
            '/data-source="character" data-owner="'.$this->secondCharacterId.'"\s+hidden\s+disabled/',
            $threadPage->getContent(),
        );
        $threadPage->assertSee('veröffentlichen');

        $selectionResponse = $this->post(route('draft.reply.update', $thread), [
            'version' => $draft->version,
            'character' => $this->secondCharacterId,
            'intent' => 'save',
            'elements' => $draft->payload,
        ]);
        $selectionResponse->assertRedirect(route('thread.view', $thread).'#post-composer');
        $updatedPage = $this->followRedirects($selectionResponse);
        $updatedPage->assertSee('name="elements[1][inventory]['.$secondInventoryId.']"', false);
        $this->assertMatchesRegularExpression(
            '/data-source="character" data-owner="'.$this->characterId.'"\s+hidden\s+disabled/',
            $updatedPage->getContent(),
        );
        $this->assertDoesNotMatchRegularExpression(
            '/data-source="character" data-owner="'.$this->secondCharacterId.'"\s+hidden/',
            $updatedPage->getContent(),
        );

        $draft->refresh();
        $locationPayload = $draftService->withTextSlots($draft->payload);
        $locationPayload[1]['source'] = 'location:'.$this->locationId;
        $sourceResponse = $this->post(route('draft.reply.update', $thread), [
            'version' => $draft->version,
            'character' => $this->secondCharacterId,
            'intent' => 'save',
            'elements' => $locationPayload,
        ]);
        $sourceResponse->assertRedirect(route('thread.view', $thread).'#post-composer');
        $sourcePage = $this->followRedirects($sourceResponse);
        $this->assertMatchesRegularExpression(
            '/data-source="character" data-owner="'.$this->secondCharacterId.'"\s+hidden\s+disabled/',
            $sourcePage->getContent(),
        );
        $this->assertDoesNotMatchRegularExpression(
            '/data-source="location" data-owner="'.$this->locationId.'"\s+hidden/',
            $sourcePage->getContent(),
        );

        $draft->refresh();
        $invalidPayload = $draftService->withTextSlots($draft->payload);
        $invalidPayload[1]['source'] = 'character';
        $invalidPayload[1]['recipient_party'] = 'character:'.$this->secondCharacterId;
        $invalidResponse = $this->from(route('thread.view', $thread))
            ->post(route('draft.reply.update', $thread), [
                'version' => $draft->version,
                'character' => $this->secondCharacterId,
                'intent' => 'publish',
                'elements' => $invalidPayload,
            ]);
        $invalidResponse->assertSessionHasErrors('elements');
        $this->followRedirects($invalidResponse)
            ->assertSee('Bitte überprüfe deine Eingaben:')
            ->assertSee('Eine Übergabe benötigt eine Quelle, einen Empfänger und mindestens einen Gegenstand.');
    }

    public function test_inventory_transfer_backend_moves_items_and_creates_action_post(): void
    {
        $this->actingAs(User::findOrFail($this->userId));

        $sceneId = DB::table('thread_scenes')->insertGetId([
            'thread_id' => $this->threadId,
            'location_id' => $this->locationId,
            'starts_at_post_id' => null,
            'ends_at_post_id' => null,
            'story_started_at' => $this->postTime,
            'story_ended_at' => null,
            'ended_at' => null,
            'created_by_user_id' => $this->userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $itemId = DB::table('items')->insertGetId([
            'item' => '',
            'name' => $this->prefix.'_pear',
            'wearable' => 0,
            'stackable' => 1,
            'description' => '',
            'valueplus' => '',
            'value' => 0,
            'scriptid' => '',
            'user__for' => '',
            'unit' => '',
            'weight' => 1,
            'img' => 7,
            'data' => '',
            'user__from' => '0',
        ]);
        $inventoryId = DB::table('inventories')->insertGetId([
            'item_id' => $itemId,
            'stack' => 3,
            'wear' => 0,
            'owner_id' => $this->characterId,
            'owner_type' => 6,
            'timelastvalue' => 0,
            'data' => '',
        ]);

        $response = $this->post('/post/create/'.$this->threadId, [
            'character' => $this->characterId,
            'message' => $this->prefix.'_transfer_post',
            'transfer_action' => 'give',
            'inventory' => [
                $inventoryId => $inventoryId,
            ],
            'inventorystack' => [
                $inventoryId => '2',
            ],
            'recipient' => $this->secondCharacterId,
        ]);

        $postId = (int) Post::query()
            ->where('thread_id', $this->threadId)
            ->where('character_id', $this->characterId)
            ->whereRelation('messages', 'message', $this->prefix.'_transfer_post')
            ->value('id');
        $transferId = (int) DB::table('transfers')
            ->where('post_id', $postId)
            ->value('id');

        $response->assertRedirect('/thread/view/'.$this->threadId.'/last#post'.$postId);
        $this->assertDatabaseHas('inventories', [
            'id' => $inventoryId,
            'owner_id' => $this->characterId,
            'owner_type' => 6,
            'stack' => 1,
        ]);
        $this->assertDatabaseHas('inventories', [
            'item_id' => $itemId,
            'owner_id' => $this->secondCharacterId,
            'owner_type' => 6,
            'stack' => 2,
        ]);
        $this->assertDatabaseHas('posts', [
            'id' => $postId,
            'thread_id' => $this->threadId,
            'board_id' => $this->childBoardId,
            'user_id' => $this->userId,
            'character_id' => $this->characterId,
        ]);
        $this->assertSame($this->prefix.'_transfer_post', Post::findOrFail($postId)->messageText());
        $this->assertDatabaseHas('transfers', [
            'id' => $transferId,
            'post_id' => $postId,
            'thread_scene_id' => $sceneId,
            'story_at' => $this->postTime,
            'created_by_user_id' => $this->userId,
            'sender_id' => $this->characterId,
            'sender_type' => 6,
            'recipient_id' => $this->secondCharacterId,
            'recipient_type' => 6,
        ]);
        $this->assertDatabaseHas('transfer_items', [
            'transfer_id' => $transferId,
            'item_id' => $itemId,
            'stack' => 2,
        ]);
        $this->assertSame(2, DB::table('inventory_mutations')
            ->where('kind', 'transfer')
            ->where('clock', 'story')
            ->where('effective_at', $this->postTime)
            ->where('source_type', 'transfer')
            ->where('source_id', $transferId)
            ->count());

        $threadPage = $this->get('/thread/view/'.$this->threadId.'/last');

        $threadPage->assertOk();
        $threadPage->assertSee($this->prefix.'_transfer_post');
        $threadPage->assertSee($this->prefix.'_pear');
        $threadPage->assertSee('(2)');
    }

    public function test_post_can_drop_items_at_and_pick_items_up_from_the_scene_location(): void
    {
        $this->actingAs(User::findOrFail($this->userId));

        DB::table('thread_scenes')->insert([
            'thread_id' => $this->threadId,
            'location_id' => $this->locationId,
            'starts_at_post_id' => null,
            'ends_at_post_id' => null,
            'story_started_at' => $this->postTime,
            'story_ended_at' => null,
            'ended_at' => null,
            'created_by_user_id' => $this->userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $itemId = DB::table('items')->insertGetId([
            'item' => '',
            'name' => $this->prefix.'_scene_item',
            'wearable' => 0,
            'stackable' => 1,
            'description' => '',
            'valueplus' => '',
            'value' => 0,
            'scriptid' => '',
            'user__for' => '',
            'unit' => '',
            'weight' => 1,
            'img' => 7,
            'data' => '',
            'user__from' => '0',
        ]);
        $characterInventoryId = DB::table('inventories')->insertGetId([
            'item_id' => $itemId,
            'stack' => 3,
            'wear' => 0,
            'owner_id' => $this->characterId,
            'owner_type' => PermissionEntityType::CHARACTER->value,
            'timelastvalue' => 0,
            'data' => '',
        ]);

        $dropResponse = $this->post('/post/create/'.$this->threadId, [
            'character' => $this->characterId,
            'message' => $this->prefix.'_drop_post',
            'transfer_action' => 'drop',
            'inventory' => [$characterInventoryId => $characterInventoryId],
            'inventorystack' => [$characterInventoryId => '2'],
        ]);

        $dropPost = Post::whereRelation('messages', 'message', $this->prefix.'_drop_post')->firstOrFail();
        $dropTransferId = (int) DB::table('transfers')->where('post_id', $dropPost->id)->value('id');
        $locationInventory = DB::table('inventories')
            ->where('item_id', $itemId)
            ->where('owner_type', PermissionEntityType::LOCATION->value)
            ->where('owner_id', $this->locationId)
            ->first();

        $dropResponse->assertRedirect('/thread/view/'.$this->threadId.'/last#post'.$dropPost->id);
        $this->assertNotNull($locationInventory);
        $this->assertSame(2, (int) $locationInventory->stack);
        $this->assertDatabaseHas('inventories', [
            'id' => $characterInventoryId,
            'stack' => 1,
        ]);
        $this->assertDatabaseHas('transfers', [
            'id' => $dropTransferId,
            'sender_type' => PermissionEntityType::CHARACTER->value,
            'sender_id' => $this->characterId,
            'recipient_type' => PermissionEntityType::LOCATION->value,
            'recipient_id' => $this->locationId,
        ]);

        $pickupResponse = $this->post('/post/create/'.$this->threadId, [
            'character' => $this->characterId,
            'message' => $this->prefix.'_pickup_post',
            'transfer_action' => 'pickup',
            'inventory' => [$locationInventory->id => $locationInventory->id],
            'inventorystack' => [$locationInventory->id => '1'],
        ]);

        $pickupPost = Post::whereRelation('messages', 'message', $this->prefix.'_pickup_post')->firstOrFail();
        $pickupTransferId = (int) DB::table('transfers')->where('post_id', $pickupPost->id)->value('id');

        $pickupResponse->assertRedirect('/thread/view/'.$this->threadId.'/last#post'.$pickupPost->id);
        $this->assertDatabaseHas('inventories', [
            'id' => $characterInventoryId,
            'stack' => 2,
        ]);
        $this->assertDatabaseHas('inventories', [
            'id' => $locationInventory->id,
            'stack' => 1,
        ]);
        $this->assertDatabaseHas('transfers', [
            'id' => $pickupTransferId,
            'sender_type' => PermissionEntityType::LOCATION->value,
            'sender_id' => $this->locationId,
            'recipient_type' => PermissionEntityType::CHARACTER->value,
            'recipient_id' => $this->characterId,
        ]);

        $threadPage = $this->get('/thread/view/'.$this->threadId.'/last');
        $threadPage->assertOk();
        $threadPage->assertSee($this->prefix.'_drop_post');
        $threadPage->assertSee($this->prefix.'_pickup_post');
        $threadPage->assertSee($this->prefix.'_scene_item');
        $threadPage->assertSee($this->prefix.'_location');

        $draftService = app(PostDraftService::class);
        $thread = ForumThread::findOrFail($this->threadId);
        $payload = $draftService->command($draftService->replyState(User::findOrFail($this->userId), $thread)->payload, 'add_transfer');
        $draftService->saveReply($thread, User::findOrFail($this->userId), [
            'character' => $this->characterId,
            'elements' => $draftService->bindAndValidateScenes($payload, $thread),
        ], 0);
        $this->get(route('thread.view', $thread))
            ->assertOk()
            ->assertSee('value="location:'.$this->locationId.'"', false)
            ->assertSee('value="'.$locationInventory->id.'"', false);

        $locationPage = $this->get('/location/view/'.$this->locationId);
        $locationPage->assertOk();
        $locationPage->assertSee('Gegenstände');
        $locationPage->assertSee($this->prefix.'_scene_item');
        $locationPage->assertSee('Transaktionen');
        $locationPage->assertSee('/post/view/'.$dropPost->id, false);
    }

    public function test_last_transfer_post_can_be_reversed_within_five_minutes(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $sceneId = $this->createSceneAt($this->postTime);
        $itemId = $this->createStackableItem($this->prefix.'_reversible_item');
        $inventoryId = $this->createInventory($itemId, 3, PermissionEntityType::CHARACTER, $this->characterId);

        $this->post('/post/create/'.$this->threadId, [
            'character' => $this->characterId,
            'message' => $this->prefix.'_reversible_post',
            'transfer_action' => 'give',
            'inventory' => [$inventoryId => $inventoryId],
            'inventorystack' => [$inventoryId => '2'],
            'recipient' => $this->secondCharacterId,
        ])->assertSessionHasNoErrors();

        $post = Post::whereRelation('messages', 'message', $this->prefix.'_reversible_post')->firstOrFail();
        $transferId = (int) $post->transfers()->value('id');

        $this->get('/thread/view/'.$this->threadId.'/last')
            ->assertOk()
            ->assertSee('/transfer/'.$transferId.'/reverse', false);

        $response = $this->post('/transfer/'.$transferId.'/reverse');
        $response->assertRedirect('/post/view/'.$post->id);

        $reversalId = (int) DB::table('transfers')->where('reversal_of_transfer_id', $transferId)->value('id');
        $this->assertGreaterThan(0, $reversalId);
        $this->assertDatabaseHas('transfers', [
            'id' => $reversalId,
            'reversal_of_transfer_id' => $transferId,
            'post_id' => $post->id,
            'thread_scene_id' => $sceneId,
            'story_at' => $this->postTime,
            'sender_type' => PermissionEntityType::CHARACTER->value,
            'sender_id' => $this->secondCharacterId,
            'recipient_type' => PermissionEntityType::CHARACTER->value,
            'recipient_id' => $this->characterId,
        ]);
        $this->assertDatabaseHas('inventories', [
            'item_id' => $itemId,
            'owner_type' => PermissionEntityType::CHARACTER->value,
            'owner_id' => $this->characterId,
            'stack' => 3,
        ]);
        $this->assertDatabaseMissing('inventories', [
            'item_id' => $itemId,
            'owner_type' => PermissionEntityType::CHARACTER->value,
            'owner_id' => $this->secondCharacterId,
        ]);

        $this->get('/thread/view/'.$this->threadId.'/last')
            ->assertOk()
            ->assertSee('Rückabwicklung')
            ->assertSee('rückgängig gemacht')
            ->assertDontSee('/transfer/'.$transferId.'/reverse', false);
        $this->get('/user/character/'.$this->characterId)
            ->assertOk()
            ->assertSee('Transaktionen')
            ->assertSee($this->prefix.'_reversible_item')
            ->assertSee('/post/view/'.$post->id, false);
        $this->post('/transfer/'.$transferId.'/reverse')->assertForbidden();
    }

    public function test_changed_item_instance_cannot_be_reversed_as_an_unchanged_transfer(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $this->createSceneAt($this->postTime);
        $itemId = $this->createNonStackableItem($this->prefix.'_unique_blade');
        $transferredInventoryId = $this->createInventory($itemId, 0, PermissionEntityType::CHARACTER, $this->characterId);
        $otherInventoryId = $this->createInventory($itemId, 0, PermissionEntityType::CHARACTER, $this->characterId);
        DB::table('inventories')->where('id', $transferredInventoryId)->update(['data' => 'condition:pristine']);
        DB::table('inventories')->where('id', $otherInventoryId)->update(['data' => 'condition:pristine']);

        $this->post('/post/create/'.$this->threadId, [
            'character' => $this->characterId,
            'message' => $this->prefix.'_unique_transfer',
            'transfer_action' => 'give',
            'inventory' => [$transferredInventoryId => $transferredInventoryId],
            'recipient' => $this->secondCharacterId,
        ])->assertSessionHasNoErrors();

        $post = Post::whereRelation('messages', 'message', $this->prefix.'_unique_transfer')->firstOrFail();
        $transferId = (int) $post->transfers()->value('id');
        $this->assertDatabaseHas('transfer_items', [
            'transfer_id' => $transferId,
            'item_id' => $itemId,
            'inventory_id' => $transferredInventoryId,
        ]);
        $this->assertDatabaseHas('inventories', [
            'id' => $transferredInventoryId,
            'owner_id' => $this->secondCharacterId,
            'data' => 'condition:pristine',
        ]);
        $this->assertDatabaseHas('inventories', [
            'id' => $otherInventoryId,
            'owner_id' => $this->characterId,
        ]);

        DB::table('inventories')->where('id', $transferredInventoryId)->update(['data' => 'condition:damaged']);

        $this->get('/thread/view/'.$this->threadId.'/last')
            ->assertOk()
            ->assertDontSee('/transfer/'.$transferId.'/reverse', false);
        $this->post('/transfer/'.$transferId.'/reverse')->assertForbidden();
        $this->assertDatabaseMissing('transfers', ['reversal_of_transfer_id' => $transferId]);
        $this->assertDatabaseHas('inventories', [
            'id' => $transferredInventoryId,
            'owner_id' => $this->secondCharacterId,
            'data' => 'condition:damaged',
        ]);
    }

    public function test_scene_identity_is_immutable_after_transfer_but_scene_can_end(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $sceneId = $this->createSceneAt($this->postTime);
        $itemId = $this->createStackableItem($this->prefix.'_scene_lock_item');
        $inventoryId = $this->createInventory($itemId, 1, PermissionEntityType::CHARACTER, $this->characterId);

        $this->post('/post/create/'.$this->threadId, [
            'character' => $this->characterId,
            'message' => $this->prefix.'_scene_lock_transfer',
            'transfer_action' => 'give',
            'inventory' => [$inventoryId => $inventoryId],
            'recipient' => $this->secondCharacterId,
        ])->assertSessionHasNoErrors();

        $scene = ThreadScene::findOrFail($sceneId);

        try {
            $scene->update(['story_started_at' => $this->postTime + 60]);
            $this->fail('A transfer-bearing scene allowed its story start to change.');
        } catch (\LogicException) {
            $scene = $scene->fresh();
            $this->assertSame($this->postTime, $scene->story_started_at);
        }

        $scene->update([
            'ends_at_post_id' => ForumThread::findOrFail($this->threadId)->last_post_id,
            'story_ended_at' => $this->postTime + 300,
            'ended_at' => now(),
        ]);
        $this->assertFalse($scene->fresh()->isActive());
    }

    public function test_inventory_audit_reports_scene_story_time_drift(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $this->createSceneAt($this->postTime);
        $itemId = $this->createStackableItem($this->prefix.'_audit_item');
        $inventoryId = $this->createInventory($itemId, 1, PermissionEntityType::CHARACTER, $this->characterId);

        $this->post('/post/create/'.$this->threadId, [
            'character' => $this->characterId,
            'message' => $this->prefix.'_audit_transfer',
            'transfer_action' => 'give',
            'inventory' => [$inventoryId => $inventoryId],
            'recipient' => $this->secondCharacterId,
        ])->assertSessionHasNoErrors();
        $post = Post::whereRelation('messages', 'message', $this->prefix.'_audit_transfer')->firstOrFail();
        $transferId = (int) $post->transfers()->value('id');

        $this->artisan('economy:audit-inventory --transfer='.$transferId)
            ->expectsOutputToContain('Issues found: 0')
            ->assertExitCode(0);

        DB::table('transfers')->where('id', $transferId)->update(['story_at' => $this->postTime + 1]);

        $this->artisan('economy:audit-inventory --transfer='.$transferId)
            ->expectsOutputToContain('story time differs')
            ->expectsOutputToContain('Issues found: 1')
            ->assertExitCode(1);
    }

    public function test_inventory_audit_reports_unrecorded_state_changes(): void
    {
        $itemId = $this->createNonStackableItem($this->prefix.'_state_audit_item');
        $inventoryId = $this->createInventory($itemId, 0, PermissionEntityType::CHARACTER, $this->characterId);
        $inventory = Inventory::findOrFail($inventoryId);

        $this->artisan('economy:audit-inventory --inventory='.$inventoryId)
            ->expectsOutputToContain('Issues found: 0')
            ->assertExitCode(0);

        app(InventoryService::class)->updateState(
            $inventory,
            new InventoryStateChange(data: 'condition:pristine'),
        );

        $this->assertDatabaseHas('inventory_mutations', [
            'inventory_id' => $inventoryId,
            'kind' => 'state_change',
            'clock' => 'admin',
        ]);
        $this->artisan('economy:audit-inventory --inventory='.$inventoryId)
            ->expectsOutputToContain('Issues found: 0')
            ->assertExitCode(0);

        DB::table('inventories')->where('id', $inventoryId)->update(['data' => 'condition:damaged']);

        $this->artisan('economy:audit-inventory --inventory='.$inventoryId)
            ->expectsOutputToContain('live state differs')
            ->expectsOutputToContain('Issues found: 1')
            ->assertExitCode(1);

        app(InventoryService::class)->updateState(
            $inventory,
            new InventoryStateChange(data: 'condition:repaired'),
        );

        $this->artisan('economy:audit-inventory --inventory='.$inventoryId)
            ->expectsOutputToContain('changed without a mutation')
            ->expectsOutputToContain('Issues found: 1')
            ->assertExitCode(1);
    }

    public function test_transfer_cannot_be_reversed_after_another_post_was_created(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $this->createSceneAt($this->postTime);
        $itemId = $this->createStackableItem($this->prefix.'_committed_exchange_item');
        $inventoryId = $this->createInventory($itemId, 1, PermissionEntityType::CHARACTER, $this->characterId);

        $this->post('/post/create/'.$this->threadId, [
            'character' => $this->characterId,
            'message' => $this->prefix.'_committed_exchange_transfer',
            'transfer_action' => 'give',
            'inventory' => [$inventoryId => $inventoryId],
            'recipient' => $this->secondCharacterId,
        ])->assertSessionHasNoErrors();
        $transferPost = Post::whereRelation('messages', 'message', $this->prefix.'_committed_exchange_transfer')->firstOrFail();
        $transferId = (int) $transferPost->transfers()->value('id');

        $this->post('/post/create/'.$this->threadId, [
            'character' => $this->secondCharacterId,
            'message' => $this->prefix.'_exchange_response',
        ])->assertSessionHasNoErrors();

        $this->get('/thread/view/'.$this->threadId.'/last')
            ->assertOk()
            ->assertDontSee('/transfer/'.$transferId.'/reverse', false);
        $this->post('/transfer/'.$transferId.'/reverse')->assertForbidden();
        $this->assertDatabaseMissing('transfers', ['reversal_of_transfer_id' => $transferId]);
    }

    public function test_transfer_cannot_be_reversed_after_five_minutes(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $this->createSceneAt($this->postTime);
        $itemId = $this->createStackableItem($this->prefix.'_expired_reversal_item');
        $inventoryId = $this->createInventory($itemId, 1, PermissionEntityType::CHARACTER, $this->characterId);

        $this->post('/post/create/'.$this->threadId, [
            'character' => $this->characterId,
            'message' => $this->prefix.'_expired_reversal_post',
            'transfer_action' => 'give',
            'inventory' => [$inventoryId => $inventoryId],
            'recipient' => $this->secondCharacterId,
        ])->assertSessionHasNoErrors();
        $post = Post::whereRelation('messages', 'message', $this->prefix.'_expired_reversal_post')->firstOrFail();
        $transferId = (int) $post->transfers()->value('id');

        DB::table('transfers')->where('id', $transferId)->update([
            'created_at' => now()->subMinutes(6),
            'updated_at' => now()->subMinutes(6),
        ]);

        $this->get('/thread/view/'.$this->threadId.'/last')
            ->assertOk()
            ->assertDontSee('/transfer/'.$transferId.'/reverse', false);
        $this->post('/transfer/'.$transferId.'/reverse')->assertForbidden();
        $this->assertDatabaseMissing('transfers', ['reversal_of_transfer_id' => $transferId]);
    }

    public function test_transfer_cannot_be_reversed_after_recipient_spent_item_in_another_thread(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $this->createSceneAt($this->postTime);
        $itemId = $this->createStackableItem($this->prefix.'_spent_reversal_item');
        $inventoryId = $this->createInventory($itemId, 1, PermissionEntityType::CHARACTER, $this->characterId);

        $this->post('/post/create/'.$this->threadId, [
            'character' => $this->characterId,
            'message' => $this->prefix.'_spent_reversal_transfer',
            'transfer_action' => 'give',
            'inventory' => [$inventoryId => $inventoryId],
            'recipient' => $this->secondCharacterId,
        ])->assertSessionHasNoErrors();
        $transferPost = Post::whereRelation('messages', 'message', $this->prefix.'_spent_reversal_transfer')->firstOrFail();
        $transferId = (int) $transferPost->transfers()->value('id');

        $otherThread = ForumThread::factory()->create([
            'board_id' => $this->childBoardId,
            'name' => $this->prefix.'_spending_thread',
            'first_post_at' => $this->postTime,
            'last_post_at' => $this->postTime,
        ]);
        $otherPost = Post::factory()->withMessage($this->prefix.'_spending_thread_start')->create([
            'board_id' => $this->childBoardId,
            'thread_id' => $otherThread->id,
            'user_id' => $this->userId,
            'character_id' => $this->secondCharacterId,
            'time' => $this->postTime,
        ]);
        $otherThread->update([
            'first_post_id' => $otherPost->id,
            'last_post_id' => $otherPost->id,
            'post_count' => 1,
        ]);
        DB::table('thread_scenes')->insert([
            'thread_id' => $otherThread->id,
            'location_id' => $this->locationId,
            'starts_at_post_id' => null,
            'ends_at_post_id' => null,
            'story_started_at' => $this->postTime + 100,
            'story_ended_at' => null,
            'ended_at' => null,
            'created_by_user_id' => $this->userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->post('/post/create/'.$otherThread->id, [
            'character' => $this->secondCharacterId,
            'message' => $this->prefix.'_recipient_spent_item',
            'transfer_action' => 'drop',
            'inventory' => [$inventoryId => $inventoryId],
        ])->assertSessionHasNoErrors();

        $response = $this->post('/transfer/'.$transferId.'/reverse');
        $response->assertForbidden();
        $this->assertDatabaseMissing('transfers', ['reversal_of_transfer_id' => $transferId]);
        $this->assertDatabaseHas('inventories', [
            'id' => $inventoryId,
            'owner_type' => PermissionEntityType::LOCATION->value,
            'owner_id' => $this->locationId,
        ]);
    }

    public function test_items_dropped_later_are_not_available_in_an_earlier_scene(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $laterSceneId = $this->createSceneAt($this->postTime + 200);
        $itemId = $this->createStackableItem($this->prefix.'_future_drop');
        $characterInventoryId = $this->createInventory($itemId, 3, PermissionEntityType::CHARACTER, $this->characterId);

        $dropResponse = $this->post('/post/create/'.$this->threadId, [
            'character' => $this->characterId,
            'message' => $this->prefix.'_future_drop_post',
            'transfer_action' => 'drop',
            'inventory' => [$characterInventoryId => $characterInventoryId],
            'inventorystack' => [$characterInventoryId => '2'],
        ]);
        $dropResponse->assertSessionHasNoErrors();

        $locationInventoryId = (int) DB::table('inventories')
            ->where('item_id', $itemId)
            ->where('owner_type', PermissionEntityType::LOCATION->value)
            ->where('owner_id', $this->locationId)
            ->value('id');

        DB::table('thread_scenes')->where('id', $laterSceneId)->update(['ended_at' => now()]);
        $this->createSceneAt($this->postTime + 100);

        $threadPage = $this->get('/thread/view/'.$this->threadId.'/last');
        $threadPage->assertOk();
        $threadPage->assertDontSee('id="inventory-'.$locationInventoryId.'"', false);
        $threadPage->assertDontSee('value="pickup"', false);

        $pickupResponse = $this->post('/post/create/'.$this->threadId, [
            'character' => $this->characterId,
            'message' => $this->prefix.'_impossible_early_pickup',
            'transfer_action' => 'pickup',
            'inventory' => [$locationInventoryId => $locationInventoryId],
            'inventorystack' => [$locationInventoryId => '1'],
        ]);

        $pickupResponse->assertSessionHasErrors('inventory');
        $this->assertDatabaseMissing('post_messages', ['message' => $this->prefix.'_impossible_early_pickup']);
        $this->assertDatabaseHas('inventories', ['id' => $locationInventoryId, 'stack' => 2]);
    }

    public function test_character_cannot_retroactively_spend_an_item_required_by_a_later_scene(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $laterSceneId = $this->createSceneAt($this->postTime + 200);
        $itemId = $this->createStackableItem($this->prefix.'_character_timeline_item');
        $inventoryId = $this->createInventory($itemId, 1, PermissionEntityType::CHARACTER, $this->characterId);

        $this->post('/post/create/'.$this->threadId, [
            'character' => $this->characterId,
            'message' => $this->prefix.'_later_give',
            'transfer_action' => 'give',
            'inventory' => [$inventoryId => $inventoryId],
            'inventorystack' => [$inventoryId => '1'],
            'recipient' => $this->secondCharacterId,
        ])->assertSessionHasNoErrors();

        $this->post('/post/create/'.$this->threadId, [
            'character' => $this->secondCharacterId,
            'message' => $this->prefix.'_later_return',
            'transfer_action' => 'give',
            'inventory' => [$inventoryId => $inventoryId],
            'inventorystack' => [$inventoryId => '1'],
            'recipient' => $this->characterId,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('inventories', [
            'id' => $inventoryId,
            'owner_type' => PermissionEntityType::CHARACTER->value,
            'owner_id' => $this->characterId,
        ]);

        DB::table('thread_scenes')->where('id', $laterSceneId)->update(['ended_at' => now()]);
        $this->createSceneAt($this->postTime + 100);

        $this->get('/thread/view/'.$this->threadId.'/last')
            ->assertOk()
            ->assertDontSee('id="inventory-'.$inventoryId.'"', false);

        $transferCount = DB::table('transfers')->count();
        $response = $this->post('/post/create/'.$this->threadId, [
            'character' => $this->characterId,
            'message' => $this->prefix.'_impossible_earlier_give',
            'transfer_action' => 'give',
            'inventory' => [$inventoryId => $inventoryId],
            'inventorystack' => [$inventoryId => '1'],
            'recipient' => $this->secondCharacterId,
        ]);

        $response->assertSessionHasErrors('inventory');
        $this->assertDatabaseMissing('post_messages', ['message' => $this->prefix.'_impossible_earlier_give']);
        $this->assertSame($transferCount, DB::table('transfers')->count());
        $this->assertDatabaseHas('inventories', [
            'id' => $inventoryId,
            'owner_type' => PermissionEntityType::CHARACTER->value,
            'owner_id' => $this->characterId,
        ]);
    }

    public function test_deleting_a_post_with_a_transfer_only_clears_its_message(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $this->createSceneAt($this->postTime);
        $itemId = $this->createStackableItem($this->prefix.'_protected_transfer');
        $inventoryId = $this->createInventory($itemId, 1, PermissionEntityType::CHARACTER, $this->characterId);

        $this->post('/post/create/'.$this->threadId, [
            'character' => $this->characterId,
            'message' => $this->prefix.'_protected_transfer_post',
            'transfer_action' => 'give',
            'inventory' => [$inventoryId => $inventoryId],
            'inventorystack' => [$inventoryId => '1'],
            'recipient' => $this->secondCharacterId,
        ])->assertSessionHasNoErrors();

        $post = Post::whereRelation('messages', 'message', $this->prefix.'_protected_transfer_post')->firstOrFail();
        $transferId = (int) $post->transfers()->value('id');

        $this->get('/post/delete/'.$post->id)
            ->assertOk()
            ->assertSee('bleibt deshalb erhalten')
            ->assertSee('Inhalt löschen');

        $this->post('/post/delete/'.$post->id, ['delete' => '1'])
            ->assertRedirect('/thread/view/'.$this->threadId);

        $this->assertDatabaseHas('posts', ['id' => $post->id]);
        $this->assertSame('', $post->fresh()->messageText());
        $this->assertDatabaseHas('transfers', ['id' => $transferId, 'post_id' => $post->id]);
        $this->get('/thread/delete/'.$this->threadId)->assertForbidden();
    }

    public function test_deleting_the_last_post_warns_and_deletes_the_thread_too(): void
    {
        $this->actingAs(User::findOrFail($this->userId));

        $deletePage = $this->get('/post/delete/'.$this->postId);

        $deletePage->assertOk();
        $deletePage->assertSee('letzte Beitrag');
        $deletePage->assertSee('wird auch das Thema gelöscht');
        $deletePage->assertSee('class="post forum-post"', false);
        $deletePage->assertSee('href="'.route('post.view', $this->postId).'" class="button">Abbrechen', false);
        $deletePage->assertSee('name="delete" value="1"', false);

        $deleteResponse = $this->post('/post/delete/'.$this->postId, [
            'delete' => '1',
        ]);

        $deleteResponse->assertRedirect('/board');
        $this->assertDatabaseMissing('posts', [
            'id' => $this->postId,
        ]);
        $this->assertDatabaseMissing('threads', [
            'id' => $this->threadId,
        ]);
        $this->assertDatabaseHas('boards', [
            'id' => $this->childBoardId,
            'thread_count' => 0,
            'post_count' => 0,
            'last_post_id' => 0,
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $this->userId,
            'post_count' => 0,
        ]);
        $this->assertDatabaseHas('characters', [
            'id' => $this->characterId,
            'post_count' => 0,
        ]);
    }

    public function test_thread_can_be_created_edited_moved_and_deleted_with_counter_updates(): void
    {
        $this->actingAs(User::findOrFail($this->userId));

        $createPage = $this->get('/thread/create/'.$this->childBoardId);

        $createPage->assertRedirect();
        $composerPage = $this->followRedirects($createPage);
        $composerPage->assertOk();
        $composerPage->assertSee('Neues Thema');
        $composerPage->assertSee($this->prefix.'_child');
        $composerPage->assertSee($this->prefix.'_other_child');
        $composerPage->assertSee('textarea-bbcode', false);

        $createResponse = $this->post('/thread/create/'.$this->childBoardId, [
            'board' => $this->childBoardId,
            'character' => $this->characterId,
            'name' => $this->prefix.'_created_thread',
            'message' => $this->prefix.'_created_thread_message',
            'important' => '1',
            'smilies' => '1',
        ]);

        $createdThread = ForumThread::where('name', $this->prefix.'_created_thread')->firstOrFail();
        $createdPost = Post::where('thread_id', $createdThread->id)->firstOrFail();

        $createResponse->assertRedirect('/thread/view/'.$createdThread->id);
        $this->assertDatabaseHas('threads', [
            'id' => $createdThread->id,
            'board_id' => $this->childBoardId,
            'post_count' => 1,
            'first_post_id' => $createdPost->id,
            'last_post_id' => $createdPost->id,
            'important' => 1,
        ]);
        $this->assertDatabaseHas('posts', [
            'id' => $createdPost->id,
            'board_id' => $this->childBoardId,
            'thread_id' => $createdThread->id,
            'user_id' => $this->userId,
            'character_id' => $this->characterId,
        ]);
        $this->assertSame($this->prefix.'_created_thread_message', Post::findOrFail($createdPost->id)->messageText());
        $this->assertDatabaseHas('boards', [
            'id' => $this->childBoardId,
            'thread_count' => 2,
            'post_count' => 2,
            'last_post_id' => $createdPost->id,
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $this->userId,
            'post_count' => 2,
        ]);
        $this->assertDatabaseHas('characters', [
            'id' => $this->characterId,
            'post_count' => 2,
        ]);

        $editPage = $this->get('/thread/edit/'.$createdThread->id);

        $editPage->assertOk();
        $editPage->assertSee('Thema bearbeiten');
        $editPage->assertSee($this->prefix.'_created_thread');
        $editPage->assertSeeInOrder([
            $this->prefix.'_parent',
            '&mdash;'.$this->prefix.'_child',
            '&mdash;'.$this->prefix.'_other_child',
        ], false);

        $editResponse = $this->post('/thread/edit/'.$createdThread->id, [
            'board' => $this->otherBoardId,
            'name' => $this->prefix.'_moved_thread',
        ]);

        $editResponse->assertRedirect('/thread/view/'.$createdThread->id);
        $this->assertDatabaseHas('threads', [
            'id' => $createdThread->id,
            'board_id' => $this->otherBoardId,
            'name' => $this->prefix.'_moved_thread',
            'important' => 0,
        ]);
        $this->assertDatabaseHas('posts', [
            'id' => $createdPost->id,
            'board_id' => $this->otherBoardId,
            'thread_id' => $createdThread->id,
        ]);
        $this->assertDatabaseHas('boards', [
            'id' => $this->childBoardId,
            'thread_count' => 1,
            'post_count' => 1,
            'last_post_id' => $this->postId,
        ]);
        $this->assertDatabaseHas('boards', [
            'id' => $this->otherBoardId,
            'thread_count' => 1,
            'post_count' => 1,
            'last_post_id' => $createdPost->id,
        ]);

        $deletePage = $this->get('/thread/delete/'.$createdThread->id);

        $deletePage->assertOk();
        $deletePage->assertSee('Thema löschen');
        $deletePage->assertSee('wird 1 Beitrag');
        $deletePage->assertSee($this->prefix.'_created_thread_message');

        $deleteResponse = $this->post('/thread/delete/'.$createdThread->id, [
            'delete' => '1',
        ]);

        $deleteResponse->assertRedirect('/board');
        $this->assertDatabaseMissing('threads', [
            'id' => $createdThread->id,
        ]);
        $this->assertDatabaseMissing('posts', [
            'id' => $createdPost->id,
        ]);
        $this->assertDatabaseHas('boards', [
            'id' => $this->otherBoardId,
            'thread_count' => 0,
            'post_count' => 0,
            'last_post_id' => 0,
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $this->userId,
            'post_count' => 1,
        ]);
        $this->assertDatabaseHas('characters', [
            'id' => $this->characterId,
            'post_count' => 1,
        ]);
    }

    private function createExtraThreads(int $count): void
    {
        for ($i = 1; $i <= $count; $i++) {
            DB::table('threads')->insert([
                'board_id' => $this->childBoardId,
                'name' => $this->prefix.'_extra_thread_'.$i,
                'first_post_at' => $this->postTime - $i,
                'last_post_at' => $this->postTime - $i,
                'post_count' => 0,
            ]);
        }

        DB::table('boards')
            ->where('id', $this->childBoardId)
            ->update([
                'thread_count' => $count + 1,
            ]);
    }

    private function createSceneAt(int $storyAt): int
    {
        return (int) DB::table('thread_scenes')->insertGetId([
            'thread_id' => $this->threadId,
            'location_id' => $this->locationId,
            'starts_at_post_id' => null,
            'ends_at_post_id' => null,
            'story_started_at' => $storyAt,
            'story_ended_at' => null,
            'ended_at' => null,
            'created_by_user_id' => $this->userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createStackableItem(string $name): int
    {
        return (int) DB::table('items')->insertGetId([
            'item' => '',
            'name' => $name,
            'wearable' => 0,
            'stackable' => 1,
            'description' => '',
            'valueplus' => '',
            'value' => 0,
            'scriptid' => '',
            'user__for' => '',
            'unit' => '',
            'weight' => 1,
            'img' => 7,
            'data' => '',
            'user__from' => '0',
        ]);
    }

    private function createNonStackableItem(string $name): int
    {
        return (int) DB::table('items')->insertGetId([
            'item' => '',
            'name' => $name,
            'wearable' => 1,
            'stackable' => 0,
            'description' => '',
            'valueplus' => '',
            'value' => 0,
            'scriptid' => '',
            'user__for' => '',
            'unit' => '',
            'weight' => 1,
            'img' => 7,
            'data' => '',
            'user__from' => '0',
        ]);
    }

    private function createInventory(
        int $itemId,
        int $stack,
        PermissionEntityType $ownerType,
        int $ownerId,
    ): int {
        return (int) DB::table('inventories')->insertGetId([
            'item_id' => $itemId,
            'stack' => $stack,
            'wear' => 0,
            'owner_id' => $ownerId,
            'owner_type' => $ownerType->value,
            'timelastvalue' => 0,
            'data' => '',
        ]);
    }

    private function createExtraPosts(int $count): void
    {
        $lastPostId = $this->postId;

        for ($i = 1; $i <= $count; $i++) {
            $lastPostId = Post::factory()->withMessage($this->prefix.'_extra_message_'.$i)->create([
                'board_id' => $this->childBoardId,
                'thread_id' => $this->threadId,
                'user_id' => $this->userId,
                'character_id' => $this->characterId,
                'time' => $this->postTime + $i,
                'ip' => '127.0.0.1',
            ])->id;
        }

        DB::table('threads')
            ->where('id', $this->threadId)
            ->update([
                'post_count' => $count + 1,
                'last_post_id' => $lastPostId,
                'last_post_at' => $this->postTime + $count,
            ]);
    }

    public function test_draft_scene_rules_keep_actions_bound_and_allow_polls_to_cross_complete_scenes(): void
    {
        $drafts = app(PostDraftService::class);
        $payload = [
            ['type' => 'scene_transition', 'scene_action' => 'start', 'scene_key' => 'scene-a', 'location_id' => $this->locationId, 'story_at' => $this->postTime],
            ['type' => 'transfer', 'scene_key' => null, 'transfer_action' => 'drop', 'inventory' => [1 => 1]],
            ['type' => 'scene_transition', 'scene_action' => 'end', 'story_at' => $this->postTime + 60],
            ['type' => 'poll', 'question' => 'Außerhalb?', 'options' => ['Ja', 'Nein'], 'visibility' => 'anonymous', 'max_choices' => 1],
        ];

        $bound = $drafts->bindAndValidateScenes($payload, null);
        $this->assertSame('scene-a', $bound[1]['scene_key']);

        try {
            $drafts->bindAndValidateScenes($drafts->command($bound, 'move', 1, 3), null);
            $this->fail('The action was allowed to leave its scene.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('elements.3', $exception->errors());
        }

        $movedPoll = $drafts->bindAndValidateScenes($drafts->command($bound, 'move', 3, 0), null);
        $this->assertSame('poll', $movedPoll[0]['type']);
        $this->assertSame('scene_transition', $movedPoll[1]['type']);
    }

    public function test_scene_aware_composer_protects_required_boundaries_and_keeps_blank_times_null(): void
    {
        $drafts = app(PostDraftService::class);
        $payload = [
            ['type' => 'scene_transition', 'scene_action' => 'start', 'scene_key' => 'scene-a', 'location_id' => $this->locationId, 'story_at' => ''],
            ['type' => 'message', 'message' => 'In der Szene', 'smilies' => true],
            ['type' => 'scene_transition', 'scene_action' => 'end', 'story_at' => $this->postTime + 60],
            ['type' => 'poll', 'question' => 'Danach?', 'options' => ['Ja', 'Nein'], 'visibility' => 'anonymous', 'max_choices' => 1],
        ];
        $normalized = $drafts->normalizePayload($payload);

        $this->assertNull($normalized[0]['story_at']);
        $this->assertFalse($drafts->removableElements($normalized, null)[0]);
        $this->assertFalse($drafts->removableElements($normalized, null)[2]);
        $this->assertSame(['end'], $drafts->validSceneActions($normalized, null)[2]);
        $this->assertNotContains('add_message', $drafts->validInsertions($normalized, null)[1]);
        $this->assertNotContains('add_poll', $drafts->validInsertions($normalized, null)[1]);
        $this->assertContains('add_poll', $drafts->validInsertions($normalized, null)[3]);

        $this->setPermitStandard('setthreadscene', 2);
        $this->setPermitStandard('endthreadscene', 2);
        $this->actingAs(User::findOrFail($this->userId));
        $drafts->saveReply(ForumThread::findOrFail($this->threadId), User::findOrFail($this->userId), [
            'character' => $this->characterId,
            'elements' => $normalized,
        ], 0);
        $this->get(route('thread.view', $this->threadId))
            ->assertOk()
            ->assertSee('type="datetime-local" required', false)
            ->assertDontSee('draggable="true"', false);

        $submitted = $normalized;
        $submitted[2]['story_at'] = CarbonImmutable::createFromTimestamp($this->postTime + 60)->format('Y-m-d\TH:i');
        $response = $this->post(route('draft.reply.update', $this->threadId), [
            'version' => 1,
            'character' => $this->characterId,
            'intent' => 'publish',
            'elements' => $submitted,
        ]);
        $response->assertSessionHasErrors('elements.0.story_at');
        $this->assertNull(PostDraft::query()->where('thread_id', $this->threadId)->firstOrFail()->payload[0]['story_at']);
    }

    public function test_new_thread_draft_can_create_its_character_atomically(): void
    {
        $original = (int) DB::table('permits')->where('name', 'createcharacter')->value('standard');
        $this->setPermitStandard('createcharacter', 2);
        $this->actingAs(User::findOrFail($this->userId));

        try {
            $this->get(route('draft.topic', $this->childBoardId))
                ->assertOk()
                ->assertSee('id="char-new"', false);

            $response = $this->post(route('draft.topic.update', $this->childBoardId), [
                'version' => 0,
                'board' => $this->childBoardId,
                'title' => $this->prefix.'_new_character_topic',
                'character' => 'new',
                'newcharname' => $this->prefix.'_new_character',
                'intent' => 'publish',
                'elements' => [['type' => 'message', 'message' => 'Erster Beitrag', 'smilies' => '1']],
            ]);

            $thread = ForumThread::query()->where('name', $this->prefix.'_new_character_topic')->firstOrFail();
            $character = Character::query()->where('name', $this->prefix.'_new_character')->firstOrFail();
            $response->assertRedirect(route('thread.view', $thread));
            $this->assertSame($this->userId, $character->user_id);
            $this->assertSame($character->id, $thread->firstPost()->value('character_id'));
        } finally {
            $this->setPermitStandard('createcharacter', $original);
        }
    }

    public function test_reply_composer_prioritizes_characters_by_thread_then_global_posting_activity(): void
    {
        $user = User::findOrFail($this->userId);
        $thread = ForumThread::findOrFail($this->threadId);
        $globalCharacter = Character::factory()->create([
            'name' => $this->prefix.'_global_character',
            'user_id' => $user->id,
            'regdate' => $this->postTime,
        ]);
        $neverPostedCharacter = Character::factory()->create([
            'name' => $this->prefix.'_never_posted_character',
            'user_id' => $user->id,
            'regdate' => $this->postTime,
        ]);
        $otherThread = ForumThread::factory()->create([
            'board_id' => $this->childBoardId,
            'name' => $this->prefix.'_other_activity_thread',
            'first_post_at' => $this->postTime + 30,
            'last_post_at' => $this->postTime + 30,
        ]);
        Post::factory()->withMessage($this->prefix.'_global_activity')->create([
            'board_id' => $this->childBoardId,
            'thread_id' => $otherThread->id,
            'user_id' => $user->id,
            'character_id' => $globalCharacter->id,
            'time' => $this->postTime + 30,
        ]);
        Post::factory()->withMessage($this->prefix.'_latest_thread_character')->create([
            'board_id' => $this->childBoardId,
            'thread_id' => $thread->id,
            'user_id' => $user->id,
            'character_id' => $this->secondCharacterId,
            'time' => $this->postTime + 20,
        ]);

        $characters = app(ThreadParticipantRepository::class)
            ->postingCharacters($user, $thread);
        $this->assertSame([
            $this->secondCharacterId,
            $this->characterId,
            $globalCharacter->id,
            $neverPostedCharacter->id,
        ], $characters->pluck('id')->all());

        $draft = app(PostDraftService::class)->replyState($user, $thread);
        $this->assertSame($this->secondCharacterId, $draft->character_id);

        $this->actingAs($user);
        $response = $this->get(route('thread.view', $thread));
        $response->assertSeeInOrder([
            'id="char-'.$this->secondCharacterId.'"',
            'id="char-'.$this->characterId.'"',
            'id="char-'.$globalCharacter->id.'"',
            'id="char-'.$neverPostedCharacter->id.'"',
        ], false);

        app(PostDraftService::class)->saveReply($thread, $user, [
            'character' => $this->characterId,
            'elements' => [['type' => 'message', 'message' => 'Gespeicherte Auswahl', 'smilies' => true]],
        ], 0);
        $this->assertSame($this->characterId, app(PostDraftService::class)->replyState($user, $thread)->character_id);
    }

    public function test_htmx_composer_commands_return_fragments_and_reject_stale_versions(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $url = route('draft.reply.update', $this->threadId);
        $headers = ['HX-Request' => 'true'];
        $empty = $this->post($url, [
            'version' => 0, 'thread_page' => 2, 'character' => $this->characterId,
            'intent' => 'insert:add_message:1',
            'elements' => [['type' => 'message', 'message' => '']],
        ], $headers);
        $empty->assertOk()->assertDontSee('name="elements[1][type]"', false)
            ->assertSee('name="thread_page" value="2"', false)->assertDontSee('<html', false);
        $this->assertDatabaseMissing('post_drafts', ['thread_id' => $this->threadId]);

        $data = [
            'version' => 0, 'character' => $this->characterId, 'intent' => 'save',
            'elements' => [['type' => 'message', 'message' => 'Ein erhaltener Text', 'smilies' => '1']],
        ];
        $this->post($url, $data, $headers)->assertOk()->assertSee('Ein erhaltener Text')
            ->assertSee('name="version" value="1"', false)->assertDontSee('<html', false);
        $this->post($url, $data, $headers)->assertStatus(409)
            ->assertHeader('HX-Retarget', '#composer-feedback')
            ->assertSee('nicht überschrieben');
        $draft = PostDraft::where('thread_id', $this->threadId)->firstOrFail();
        $this->assertSame('Ein erhaltener Text', $draft->payload[0]['message']);

        $this->post($url, [
            ...$data, 'version' => 1, 'intent' => 'publish',
            'elements' => [['type' => 'transfer', 'source' => 'character', 'recipient_party' => 'character']],
        ], $headers)->assertStatus(422)->assertHeader('X-Draft-Version', '2')
            ->assertHeader('HX-Retarget', '#composer-feedback')->assertSee('innerhalb einer Szene');
        $published = $this->post($url, [...$data, 'version' => 2, 'intent' => 'publish'], $headers);
        $published->assertOk()->assertHeader('HX-Redirect');
        $this->assertDatabaseMissing('post_drafts', ['thread_id' => $this->threadId]);
    }

    public function test_composer_merges_adjacent_text_without_losing_paragraphs_or_smiley_flags(): void
    {
        $drafts = app(PostDraftService::class);
        $first = ['type' => 'message', 'message' => 'Erster Text', 'smilies' => true];
        $second = ['type' => 'message', 'message' => 'Zweiter Text', 'smilies' => '1'];
        $poll = ['type' => 'poll'];
        $payload = [$first, $poll, $second];

        $this->assertSame([$first], $drafts->command([$first], 'add_message', target: 1));
        $separated = $drafts->command($payload, 'remove', 1);
        $this->assertSame([$first, $second], $separated);
        $merged = $drafts->mergeAdjacentMessages($separated);
        $this->assertCount(1, $merged);
        $this->assertSame("Erster Text\n\nZweiter Text", $merged[0]['message']);
        $moved = $drafts->command($payload, 'move', 2, 0);
        $this->assertSame([$second, $first, $poll], $moved);
        $this->assertCount(3, $drafts->mergeAdjacentMessages($payload));
        $second['smilies'] = false;
        $this->assertSame([$first, $second], $drafts->mergeAdjacentMessages([$first, $second]));
    }

    public function test_adjacent_messages_merge_on_save_without_requiring_matching_dom_indices(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $data = [
            'version' => 0, 'character' => $this->characterId, 'intent' => 'autosave',
            'elements' => [
                ['type' => 'message', 'message' => 'Erster Text', 'smilies' => '0'],
                ['type' => 'message', 'message' => 'Zweiter Text', 'smilies' => '0'],
            ],
        ];
        $this->postJson(route('draft.reply.update', $this->threadId), $data)->assertOk();
        $saved = PostDraft::where('thread_id', $this->threadId)->firstOrFail();
        $this->assertCount(1, $saved->payload);
        $this->assertSame("Erster Text\n\nZweiter Text", $saved->payload[0]['message']);
        $unconverted = $data['elements'];
        $unconverted[1]['message'] .= ' [poll /]';
        $this->postJson(route('draft.reply.update', $this->threadId), [...$data, 'intent' => 'autosave', 'version' => 1, 'elements' => $unconverted])
            ->assertOk();
        $this->assertCount(1, PostDraft::where('thread_id', $this->threadId)->firstOrFail()->payload);
        $this->post(route('draft.reply.update', $this->threadId), [...$data, 'intent' => 'publish', 'version' => 2])
            ->assertSessionHasNoErrors()->assertRedirect();
        $post = Post::where('thread_id', $this->threadId)->reorder()->latest('id')->firstOrFail();
        $this->assertCount(1, $post->elements);
        $this->assertSame("Erster Text\n\nZweiter Text", $post->elements[0]->message->message);
        $this->assertFalse($post->elements[0]->message->smilies);
        $this->get(route('post.edit', $post))->assertOk()
            ->assertDontSee('Smileys anzeigen')
            ->assertSee('name="messages[0][smilies]" value="0"', false);
    }

    public function test_marker_parser_preserves_text_and_ignores_quoted_or_code_examples(): void
    {
        $parser = app(PostMarkerParser::class);
        $before = '[q=Andere Person][action /][poll q="Beispiel" /][/q] [code][scene /][/code] [b]Grüße[/b] ';
        $segments = $parser->segments($before.'[POLL/] Danach [action /]');
        $this->assertSame([
            ['text' => $before], ['marker' => 'poll'], ['text' => ' Danach '], ['marker' => 'action'],
        ], $segments);
        $this->assertSame([['text' => '[q][poll/][/q]']], $parser->segments('[q][poll/][/q]'));
        $this->assertSame([['text' => '[quote][scene/][/quote]']], $parser->segments('[quote][scene/][/quote]'));
        $this->assertStringContainsString('<blockquote>Zitat</blockquote>', app(ForumFormatter::class)->render('[q]Zitat[/q]', false));
        $this->assertSame([['text' => "Vor\n"], ['marker' => 'scene'], ['text' => "\nNach"]], $parser->segments("Vor\r\n[scene /]\r\nNach"));

        foreach (['[b][action/][/b]', '[poll q="Keine Attribute" /]', '[scene', '[/poll]'] as $invalid) {
            try {
                $parser->segments($invalid);
                $this->fail('Unsafe or malformed marker was accepted: '.$invalid);
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_markers_create_incomplete_draft_blocks_in_order_and_bind_actions_to_their_scene(): void
    {
        $this->mock(PermissionService::class)->shouldReceive('allows')->andReturn(true);
        $drafts = app(PostDraftService::class);
        $payload = [['type' => 'message', 'message' => 'Vor [poll/] Zwischen [scene /] Drinnen [action /] Weiter [scene/] Danach', 'smilies' => false]];
        $result = $drafts->convertMarkers($payload, 0, User::findOrFail($this->userId), null, $this->childBoardId);
        $this->assertSame(['message', 'poll', 'message', 'scene_transition', 'message', 'transfer', 'message', 'scene_transition', 'message'], array_column($result, 'type'));
        $this->assertSame(['', ''], $result[1]['options']);
        $this->assertSame(now()->startOfMinute()->timestamp, $result[3]['story_at']);
        $this->assertSame('start', $result[3]['scene_action']);
        $this->assertSame('end', $result[7]['scene_action']);
        $this->assertSame($result[3]['scene_key'], $result[5]['scene_key']);
        $this->assertFalse($result[4]['smilies']);
        $this->assertSame(' Drinnen ', $result[4]['message']);

        $this->mock(PermissionService::class)->shouldReceive('allows')->andReturn(false);
        try {
            app(PostDraftService::class)->convertMarkers($payload, 0, User::findOrFail($this->userId), null, $this->childBoardId);
            $this->fail('Marker conversion ignored permissions.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('elements.0.message', $exception->errors());
        }
    }

    public function test_reply_marker_conversion_is_explicit_and_failure_keeps_the_original_draft(): void
    {
        $this->setPermitStandard('setthreadscene', 2);
        $this->actingAs(User::findOrFail($this->userId));
        $url = route('draft.reply.update', $this->threadId);
        $data = [
            'version' => 0, 'thread_page' => 2, 'character' => $this->characterId, 'intent' => 'autosave',
            'elements' => [['type' => 'message', 'message' => 'Vor [action/] Nach', 'smilies' => '0']],
        ];
        $this->postJson($url, $data)->assertOk();
        $draft = PostDraft::where('thread_id', $this->threadId)->firstOrFail();
        $this->assertSame('Vor [action/] Nach', $draft->payload[0]['message']);
        $this->post($url, [...$data, 'version' => 1, 'intent' => 'convert_markers'], ['HX-Request' => 'true'])
            ->assertStatus(422)->assertHeader('X-Draft-Version', '2')
            ->assertSee('innerhalb einer Szene');
        $this->assertSame($draft->payload, $draft->fresh()->payload);
        $this->post($url, [...$data, 'version' => 2, 'intent' => 'publish'])
            ->assertSessionHasErrors('elements.1');
        $this->assertSame(1, Post::where('thread_id', $this->threadId)->count());

        $converted = $this->post($url, [
            ...$data, 'version' => 3, 'intent' => 'convert_markers',
            'elements' => [['type' => 'message', 'message' => 'Vor [scene /] Nach', 'smilies' => '0']],
        ]);
        $converted->assertSessionHasNoErrors()->assertRedirect(route('thread.view', ['thread' => $this->threadId, 'page' => 2]).'#post-composer');
        $this->assertSame(['message', 'scene_transition', 'message'], array_column($draft->fresh()->payload, 'type'));
        $this->assertFalse((bool) $draft->fresh()->payload[2]['smilies']);
    }

    public function test_new_topic_marker_conversion_resumes_saved_drafts_after_validation_failure(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $this->setPermitStandard('setthreadscene', 2);
        $data = [
            'version' => 0, 'board' => $this->childBoardId, 'title' => $this->prefix.'_markers',
            'character' => $this->characterId, 'intent' => 'convert_markers',
            'elements' => [['type' => 'message', 'message' => 'Vor [scene /] Nach']],
        ];
        $response = $this->post(route('draft.topic.update', $this->childBoardId), $data);
        $draft = PostDraft::where('user_id', $this->userId)->whereNull('thread_id')->firstOrFail();
        $response->assertSessionHasNoErrors()->assertRedirect(route('draft.edit', $draft));
        $this->assertSame(['message', 'scene_transition', 'message'], array_column($draft->payload, 'type'));

        $bad = [['type' => 'message', 'message' => 'Vor [scene /] [poll/] Nach']];
        $this->post(route('draft.update', $draft), [...$data, 'version' => 1, 'elements' => $bad])
            ->assertSessionHasErrors()->assertRedirect(route('draft.edit', $draft));
        $this->assertSame($bad, $draft->fresh()->payload);
        $this->assertSame(2, $draft->fresh()->version);

        $newFailure = $this->post(route('draft.topic.update', $this->childBoardId), [...$data, 'elements' => $bad]);
        $second = PostDraft::where('user_id', $this->userId)->whereNull('thread_id')->latest('id')->firstOrFail();
        $newFailure->assertSessionHasErrors()->assertRedirect(route('draft.edit', $second));
        $this->assertNotSame($draft->id, $second->id);
        $this->assertSame($bad, $second->payload);
    }

    public function test_empty_text_slots_are_display_only_and_new_scenes_default_to_now(): void
    {
        $drafts = app(PostDraftService::class);
        $user = User::findOrFail($this->userId);
        $thread = ForumThread::findOrFail($this->threadId);
        $this->actingAs($user);
        $poll = ['type' => 'poll', 'question' => 'Frage?', 'options' => ['Ja', 'Nein']];
        $secondPoll = [...$poll, 'question' => 'Andere Frage?'];
        $slots = $drafts->withTextSlots([$poll, $secondPoll]);
        $this->assertSame(['message', 'poll', 'message', 'poll', 'message'], array_column($slots, 'type'));
        $this->assertSame($slots, $drafts->withTextSlots($slots));
        $targets = $drafts->validMoveTargets($slots, $thread);
        $this->assertSame([0], $targets[0]);
        $this->assertNotContains(0, $targets[1]);
        $this->assertNotContains(2, $targets[1]);
        $this->assertContains(3, $targets[1]);
        $draft = $drafts->saveReply($thread, $user, ['character' => $this->characterId, 'elements' => $slots], 0);
        $this->assertSame([$poll, $secondPoll], $draft->payload);
        $view = $this->get(route('thread.view', $thread))->assertOk();
        $view->assertSee('name="elements[4][message]"', false)
            ->assertDontSee('<strong>Text</strong>', false)
            ->assertDontSee('value="insert:add_message:', false)
            ->assertDontSee('name="move_targets[0]"', false)
            ->assertDontSee('value="remove:0"', false)
            ->assertDontSee('value="remove:2"', false)
            ->assertDontSee('value="remove:4"', false)
            ->assertSee('name="move_targets[1]"', false);
        $this->assertSame(1, substr_count($view->getContent(), '>speichern</button>'));
        $view->assertDontSee('Bausteine übernehmen')->assertDontSee('>Verschieben</button>', false);
        $this->assertEquals([$poll, $secondPoll], $draft->fresh()->payload);
        $slots[2]['message'] = 'Ein neuer Absatz';
        $saved = $drafts->saveReply($thread, $user, ['character' => $this->characterId, 'elements' => $slots], 1);
        $this->assertSame(['poll', 'message', 'poll'], array_column($saved->payload, 'type'));
        $this->assertSame('Ein neuer Absatz', $saved->payload[1]['message']);

        $this->travelTo(CarbonImmutable::parse('2026-11-08 14:23:45', config('app.timezone')));
        try {
            foreach (['add_scene_start', 'add_scene_end'] as $intent) {
                $this->assertSame(now()->startOfMinute()->timestamp, $drafts->command([], $intent)[0]['story_at']);
            }
            $states = $drafts->sceneStates([['type' => 'scene_transition', 'scene_action' => 'start', 'story_at' => now()->format('Y-m-d\TH:i')]], null);
            $this->assertSame(now()->startOfMinute()->timestamp, $states['positions'][1]['story_at']);
            $this->assertNull($drafts->normalizePayload([['type' => 'scene_transition', 'story_at' => '']])[0]['story_at']);
            $drafts->saveReply($thread, $user, ['character' => $this->characterId, 'elements' => $drafts->command([], 'add_scene_start')], 2);
            $this->get(route('thread.view', $thread))->assertOk()
                ->assertSee('name="elements[1][story_at]" value="2026-11-08T14:23"', false);
        } finally {
            $this->travelBack();
        }
    }

    public function test_global_marker_conversion_uses_scene_context_across_all_text_slots(): void
    {
        $this->mock(PermissionService::class)->shouldReceive('allows')->andReturn(true);
        $drafts = app(PostDraftService::class);
        $payload = [
            ['type' => 'message', 'message' => '[scene/]'],
            ['type' => 'message', 'message' => '[action/][scene/]'],
            ['type' => 'message', 'message' => '[poll/]'],
        ];
        $converted = $drafts->convertMarkers($payload, null, User::findOrFail($this->userId), null, $this->childBoardId);
        $this->assertSame(['scene_transition', 'transfer', 'scene_transition', 'poll'], array_column($converted, 'type'));
        $this->assertSame($converted[0]['scene_key'], $converted[1]['scene_key']);
        $this->assertSame('end', $converted[2]['scene_action']);
    }

    public function test_save_applies_multiple_positions_and_removals_with_stable_ties(): void
    {
        $drafts = app(PostDraftService::class);
        $first = ['type' => 'poll', 'question' => 'Erste Frage?', 'options' => ['Ja', 'Nein']];
        $second = [...$first, 'question' => 'Zweite Frage?'];
        $third = [...$first, 'question' => 'Dritte Frage?'];
        $text = ['type' => 'message', 'message' => 'Bleibt erhalten'];
        $payload = [$first, $second, $third, $text];
        $this->assertSame([$third, $first, $second, $text], $drafts->applyPendingEdits($payload, [0 => 2, 1 => 2, 2 => 0], []));
        $this->assertSame([$second, $first, $text], $drafts->applyPendingEdits($payload, [0 => 1], [2 => true]));
        $this->actingAs($user = User::findOrFail($this->userId));
        $thread = ForumThread::findOrFail($this->threadId);
        $this->post(route('draft.reply.update', $thread), [
            'version' => 0, 'character' => $this->characterId, 'intent' => 'save',
            'elements' => $payload, 'move_targets' => [0 => 2, 1 => 2, 2 => 0], 'remove_elements' => [1 => 1],
        ])->assertSessionHasNoErrors();
        $draft = PostDraft::where('thread_id', $thread->id)->firstOrFail();
        $this->assertEquals([$third, $first, $text], $draft->payload);
        $this->postJson(route('draft.reply.update', $thread), [
            'version' => 1, 'character' => $this->characterId, 'intent' => 'autosave',
            'elements' => $payload, 'move_targets' => [0 => 2], 'remove_elements' => [1 => 1],
        ])->assertOk();
        $this->assertEquals($payload, $draft->fresh()->payload);
        $this->post(route('draft.reply.update', $thread), [
            'version' => 2, 'character' => $this->characterId, 'intent' => 'save',
            'elements' => $payload, 'move_targets' => [0 => 999],
        ])->assertSessionHasErrors('elements.0');
        $this->assertEquals($payload, $draft->fresh()->payload);
    }

    public function test_batch_removal_validates_the_final_scene_and_preserves_invalid_edits(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $url = route('draft.reply.update', $this->threadId);
        $payload = [
            ['type' => 'scene_transition', 'scene_action' => 'start', 'scene_key' => 'example', 'location_id' => $this->locationId],
            ['type' => 'transfer', 'scene_key' => 'example'],
            ['type' => 'scene_transition', 'scene_action' => 'end'],
            ['type' => 'message', 'message' => 'Bleibt erhalten'],
        ];
        $data = ['version' => 0, 'character' => $this->characterId, 'intent' => 'save', 'elements' => $payload];
        $this->post($url, [...$data, 'remove_elements' => [0 => 1]])->assertSessionHasErrors('elements.0');
        $draft = PostDraft::where('thread_id', $this->threadId)->firstOrFail();
        $this->assertEquals($payload, $draft->payload);
        $this->post($url, [...$data, 'version' => 1, 'remove_elements' => [0 => 1, 1 => 1, 2 => 1]])->assertSessionHasNoErrors();
        $this->assertSame([$payload[3]], $draft->fresh()->payload);
    }

    public function test_publish_expands_markers_and_returns_the_completed_composer_before_publication(): void
    {
        $this->setPermitStandard('createpoll', 2);
        $this->actingAs(User::findOrFail($this->userId));
        $url = route('draft.reply.update', $this->threadId);
        $data = ['version' => 0, 'character' => $this->characterId, 'thread_page' => 2, 'intent' => 'publish',
            'elements' => [['type' => 'message', 'message' => 'Eine Frage [poll/]']]];
        $response = $this->post($url, $data, ['HX-Request' => 'true']);
        $response->assertOk()->assertHeaderMissing('HX-Redirect')->assertDontSee('Bausteine wurden eingefügt')->assertSee('data-inserted', false)
            ->assertSee('name="elements[1][question]"', false);
        $draft = PostDraft::where('thread_id', $this->threadId)->firstOrFail();
        $this->assertSame(['message', 'poll'], array_column($draft->payload, 'type'));
        $this->assertSame(1, Post::where('thread_id', $this->threadId)->count());
        $payload = $draft->payload;
        $payload[1]['question'] = 'Alles gut?';
        $payload[1]['options'] = ['Ja', 'Nein'];
        $this->post($url, [...$data, 'version' => 1, 'elements' => $payload])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(2, Post::where('thread_id', $this->threadId)->count());
        $this->assertDatabaseMissing('post_drafts', ['id' => $draft->id]);
    }

    public function test_topic_save_and_publish_expand_markers_without_creating_a_thread(): void
    {
        $this->setPermitStandard('createpoll', 2);
        $this->actingAs(User::findOrFail($this->userId));
        $data = ['version' => 0, 'character' => $this->characterId, 'board' => $this->childBoardId,
            'title' => $this->prefix.'_pending_poll', 'intent' => 'publish',
            'elements' => [['type' => 'message', 'message' => 'Frage [poll/]']]];
        $response = $this->post(route('draft.topic.update', $this->childBoardId), $data);
        $draft = PostDraft::where('user_id', $this->userId)->whereNull('thread_id')->firstOrFail();
        $response->assertSessionHasNoErrors()->assertRedirect(route('draft.edit', $draft))
            ->assertSessionHas('status', '')->assertSessionHas('composer_inserted_keys');
        $this->get(route('draft.edit', $draft))->assertOk()->assertSee('data-inserted', false)->assertDontSee('Bausteine wurden eingefügt');
        $this->get(route('draft.edit', $draft))->assertOk()->assertDontSee('data-inserted', false);
        $this->assertDatabaseMissing('threads', ['name' => $data['title']]);
        $this->post(route('draft.update', $draft), [...$data, 'version' => 1, 'intent' => 'save'])
            ->assertSessionHasNoErrors();
        $this->assertSame(['message', 'poll'], array_column($draft->fresh()->payload, 'type'));
        $this->post(route('draft.update', $draft), [...$data, 'version' => 2])
            ->assertSessionHasNoErrors()->assertSessionHas('status', '');
        $this->assertDatabaseMissing('threads', ['name' => $data['title']]);
    }

    public function test_publish_applies_removals_before_validating_incomplete_blocks(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $this->post(route('draft.reply.update', $this->threadId), [
            'version' => 0, 'character' => $this->characterId, 'intent' => 'publish',
            'elements' => [['type' => 'poll', 'question' => '', 'options' => ['', '']], ['type' => 'message', 'message' => 'Fertiger Beitrag']],
            'remove_elements' => [0 => 1],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $post = Post::where('thread_id', $this->threadId)->reorder()->latest('id')->firstOrFail();
        $this->assertSame('Fertiger Beitrag', $post->messageText());
        $this->assertDatabaseMissing('post_drafts', ['thread_id' => $this->threadId]);
    }

    public function test_no_javascript_position_select_preserves_text_and_validates_destinations(): void
    {
        $drafts = app(PostDraftService::class);
        $user = User::findOrFail($this->userId);
        $thread = ForumThread::findOrFail($this->threadId);
        $this->actingAs($user);
        $first = ['type' => 'poll', 'question' => 'Erste Frage?', 'options' => ['Ja', 'Nein']];
        $second = [...$first, 'question' => 'Zweite Frage?'];
        $draft = $drafts->saveReply($thread, $user, ['character' => $this->characterId, 'elements' => [$first, $second]], 0);
        $payload = $drafts->withTextSlots($draft->payload);
        $payload[4]['message'] = 'Noch ungespeicherter Text';
        $data = ['version' => 1, 'character' => $this->characterId, 'thread_page' => 2, 'elements' => $payload,
            'intent' => 'move_selected:1', 'move_targets' => [1 => 3]];
        $this->post(route('draft.reply.update', $thread), $data)->assertSessionHasNoErrors()
            ->assertRedirect(route('thread.view', ['thread' => $thread, 'page' => 2]).'#post-composer');
        $this->assertEquals([$second, $first, $payload[4]], $draft->fresh()->payload);
        $this->post(route('draft.reply.update', $thread), [...$data, 'version' => 2, 'move_targets' => [1 => 999]])
            ->assertSessionHasErrors('elements.1');
        $this->assertSame(2, $draft->fresh()->version);
        $this->assertEquals([$second, $first, $payload[4]], $draft->fresh()->payload);
    }

    public function test_removing_a_non_message_merges_text_and_clearing_text_removes_it_from_storage(): void
    {
        $this->actingAs($user = User::findOrFail($this->userId));
        $thread = ForumThread::findOrFail($this->threadId);
        $drafts = app(PostDraftService::class);
        $elements = [
            ['type' => 'message', 'message' => 'Davor', 'smilies' => true],
            ['type' => 'poll', 'question' => 'Frage?', 'options' => ['Ja', 'Nein']],
            ['type' => 'message', 'message' => 'Danach', 'smilies' => true],
        ];
        $draft = $drafts->saveReply($thread, $user, ['character' => $this->characterId, 'elements' => $elements], 0);
        $this->post(route('draft.reply.update', $thread), [
            'version' => 1, 'character' => $this->characterId, 'elements' => $elements, 'intent' => 'remove:1',
        ])->assertSessionHasNoErrors();
        $this->assertSame([['type' => 'message', 'message' => "Davor\n\nDanach", 'smilies' => true]], $draft->fresh()->payload);
        $this->postJson(route('draft.reply.update', $thread), [
            'version' => 2, 'character' => $this->characterId, 'intent' => 'autosave',
            'elements' => [['type' => 'message', 'message' => '   ']],
        ])->assertOk();
        $this->assertDatabaseMissing('post_drafts', ['id' => $draft->id]);
    }

    public function test_composer_hides_smiley_controls_and_offers_one_shared_toolbar(): void
    {
        $this->setPermitStandard('setthreadscene', 2);
        $this->setPermitStandard('endthreadscene', 2);
        $user = User::findOrFail($this->userId);
        $this->actingAs($user);
        $payload = [
            ['type' => 'scene_transition', 'scene_action' => 'start', 'scene_key' => 'first', 'location_id' => $this->locationId, 'story_at' => $this->postTime],
            ['type' => 'message', 'message' => 'Ohne Smileys :)', 'smilies' => false],
        ];
        app(PostDraftService::class)->saveReply(ForumThread::findOrFail($this->threadId), $user, [
            'character' => $this->characterId, 'elements' => $payload,
        ], 0);
        $response = $this->get(route('thread.view', $this->threadId));
        $response->assertOk()->assertDontSee('Smileys anzeigen')
            ->assertSee('name="elements[2][smilies]" value="0"', false)
            ->assertSee('aria-label="Szene einfügen"', false)
            ->assertDontSee('class="composer-insert"', false);
        $this->assertSame(1, substr_count($response->getContent(), 'aria-label="Text und Bausteine"'));

        $payload[1] = ['type' => 'poll', 'question' => 'Danach?', 'options' => ['Ja', 'Nein']];
        // Before the poll, only ending the newly inserted scene is valid.
        $this->assertSame(['add_scene_end'], app(PostDraftService::class)->validInsertions($payload, null)[1]);
    }

    public function test_composer_previews_only_complete_blocks_without_creating_poll_votes(): void
    {
        $this->actingAs($user = User::findOrFail($this->userId));
        $thread = ForumThread::findOrFail($this->threadId);
        $draft = app(PostDraftService::class)->saveReply($thread, $user, [
            'character' => $this->characterId,
            'elements' => [
                ['type' => 'poll', 'question' => 'Wohin?', 'options' => ['Norden', 'Süden'], 'visibility' => 'anonymous', 'max_choices' => 1],
                ['type' => 'poll', 'question' => '', 'options' => ['', '']],
                ['type' => 'scene_transition', 'scene_action' => 'start', 'scene_key' => 'preview-scene', 'location_id' => $this->locationId, 'story_at' => 0],
                ['type' => 'transfer'],
            ],
        ], 0);
        $data = app(PostComposerViewData::class)->make($draft, $user, $thread);
        $this->assertSame(['Norden', 'Süden'], $data['elementPreviews'][1]['options']);
        $this->assertNull($data['elementPreviews'][3]);
        $this->assertSame(0, $data['elementPreviews'][5]['time']);
        $this->assertNull($data['elementPreviews'][7]);
        $html = view('draft.edit', [...$data, 'errors' => new ViewErrorBag])->render();
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new \DOMXPath($dom);
        $this->assertSame(2, $xpath->query('//details[@class="composer-element-editor" and not(@open)]')->length);
        $this->assertSame(2, $xpath->query('//details[@class="composer-element-editor" and @open]')->length);
        $this->assertSame(0, $xpath->query('//div[@class="composer-block-preview"]//input | //div[@class="composer-block-preview"]//form')->length);
        $this->assertEquals($draft->payload, $draft->fresh()->payload);
    }

    public function test_composer_transfer_preview_uses_only_visible_stock_and_valid_quantities(): void
    {
        $previews = app(PostComposerPreview::class);
        $stock = new Inventory(['stack' => 5]);
        $stock->id = 42;
        $item = new Item;
        $item->forceFill(['name' => 'Holz', 'stackable' => 1, 'unit' => '']);
        $stock->setRelation('item', $item);
        $context = ['characterInventories' => collect([$this->characterId => collect([$stock])])];
        $picker = ['sourceValue' => 'character', 'recipientValue' => 'location:1',
            'sourceOptions' => [['value' => 'character', 'label' => 'Absender']],
            'recipientOptions' => [['value' => 'location:1', 'label' => 'Ort']]];
        $element = ['type' => 'transfer', 'source' => 'character', 'inventory' => [42 => 42], 'inventorystack' => [42 => '2']];
        $state = ['active' => true, 'story_at' => $this->postTime];
        $preview = $previews->make($element, $state, $context, $picker, $this->characterId, collect());
        $this->assertSame([['name' => 'Holz', 'quantity' => 2]], $preview['items']);
        $this->assertNull($previews->make([...$element, 'inventory' => [99 => 99]], $state, $context, $picker, $this->characterId, collect()));
        $this->assertNull($previews->make([...$element, 'inventorystack' => [42 => '6']], $state, $context, $picker, $this->characterId, collect()));
        $picker['sourceOptions'][0]['disabled'] = true;
        $this->assertNull($previews->make($element, $state, $context, $picker, $this->characterId, collect()));
        $this->assertSame(5, $stock->stack);
    }

    public function test_composer_previews_leave_invalid_or_missing_dates_open(): void
    {
        $previews = app(PostComposerPreview::class);
        $poll = ['type' => 'poll', 'question' => 'Frage?', 'options' => ['Ja', 'Nein']];
        $this->assertNotNull($previews->make($poll, [], [], [], null, collect()));
        foreach (['kein Datum', now()->subMinute()->format('Y-m-d\TH:i')] as $deadline) {
            $this->assertNull($previews->make([...$poll, 'closes_at' => $deadline], [], [], [], null, collect()));
        }
        $scene = ['type' => 'scene_transition', 'scene_action' => 'start', 'location_id' => $this->locationId];
        $locations = collect([Location::findOrFail($this->locationId)]);
        foreach ([null, '', 'kein Datum'] as $time) {
            $this->assertNull($previews->make([...$scene, 'story_at' => $time], [], [], [], null, $locations));
        }
    }

    public function test_composer_reuses_inventory_context_for_actions_at_the_same_place_and_time(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $this->mock(InventoryTimeline::class)
            ->shouldReceive('transferableInventory')->times(3)->andReturn(collect());
        $draft = new PostDraft([
            'user_id' => $this->userId, 'thread_id' => $this->threadId, 'character_id' => $this->characterId,
            'payload' => [
                ['type' => 'scene_transition', 'scene_action' => 'start', 'scene_key' => 'first', 'location_id' => $this->locationId, 'story_at' => $this->postTime],
                ['type' => 'transfer'], ['type' => 'transfer'],
            ],
        ]);
        $viewData = app(PostComposerViewData::class)->make(
            $draft, User::findOrFail($this->userId), ForumThread::findOrFail($this->threadId),
        );
        $this->assertTrue($viewData['boards']->isEmpty());
        $this->assertSame($viewData['transferContexts'][3], $viewData['transferContexts'][5]);
        $this->assertTrue(collect($viewData['transferPickers'][3]['sourceOptions'])->firstWhere('value', 'character')['disabled']);
        $this->assertSame('', $viewData['transferPickers'][3]['sourceValue']);
    }

    public function test_composer_entity_pickers_use_native_radios_and_limit_location_pickup_to_the_actor(): void
    {
        $this->actingAs($user = User::findOrFail($this->userId));
        $draft = app(PostDraftService::class)->saveReply(ForumThread::findOrFail($this->threadId), $user, [
            'character' => $this->characterId,
            'elements' => [
                ['type' => 'scene_transition', 'scene_action' => 'start', 'scene_key' => 'first', 'location_id' => $this->locationId, 'story_at' => $this->postTime],
                ['type' => 'transfer', 'scene_key' => 'first', 'source' => 'location:'.$this->locationId],
            ],
        ], 0);
        $response = $this->get(route('thread.view', $this->threadId))->assertOk()
            ->assertSee('class="composer-author-name"', false)
            ->assertSee('class="button composer-save"', false)->assertSee('class="button button--primary composer-publish"', false)
            ->assertSee('<legend>Von</legend>', false)->assertSee('<legend>An</legend>', false);
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $sources = $xpath->query('//input[@class="composer-transfer-source"]');
        $this->assertSame(2, $sources->length);
        foreach ($sources as $source) {
            $this->assertSame('radio', $source->getAttribute('type'));
        }
        $recipients = $xpath->query('//label[contains(@class,"entity-picker-option")][not(@hidden)]/input[@class="composer-transfer-recipient"]');
        $this->assertSame(1, $recipients->length);
        $this->assertSame('character', $recipients->item(0)->getAttribute('value'));
        $this->assertTrue($recipients->item(0)->hasAttribute('checked'));
        $this->assertSame(1, $draft->fresh()->version);
    }

    public function test_composer_character_header_follows_saved_selection_and_keeps_the_message(): void
    {
        $this->actingAs($user = User::findOrFail($this->userId));
        $draft = app(PostDraftService::class)->saveReply(ForumThread::findOrFail($this->threadId), $user, [
            'character' => $this->characterId, 'elements' => [['type' => 'message', 'message' => 'Bleibt beim Charakterwechsel erhalten']],
        ], 0);
        $this->post(route('draft.reply.update', $this->threadId), [
            'version' => 1, 'character' => $this->secondCharacterId, 'intent' => 'save',
            'elements' => $draft->payload,
        ], ['HX-Request' => 'true'])->assertOk()
            ->assertSee('<h4 class="composer-author-name" data-composer-author>'.e(Character::findOrFail($this->secondCharacterId)->name).'</h4>', false)
            ->assertSee('Bleibt beim Charakterwechsel erhalten');
        $this->assertSame($this->secondCharacterId, $draft->fresh()->character_id);
        $this->assertSame('Bleibt beim Charakterwechsel erhalten', $draft->fresh()->payload[0]['message']);
    }

    public function test_publication_rejects_a_draft_changed_after_its_save(): void
    {
        $service = app(PostDraftService::class);
        $user = User::findOrFail($this->userId);
        $thread = ForumThread::findOrFail($this->threadId);
        $data = ['character' => $this->characterId, 'elements' => [['type' => 'message', 'message' => 'Erste Fassung']]];
        $old = $service->saveReply($thread, $user, $data, 0);
        $new = $service->saveReply($thread, $user, [...$data, 'elements' => [['type' => 'message', 'message' => 'Neuere Fassung']]], 1);

        try {
            $service->publish($old, fn () => $this->fail('A stale draft was published.'));
            $this->fail('Publication should reject a stale version.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('draft', $exception->errors());
        }
        $this->assertSame('Neuere Fassung', $new->fresh()->payload[0]['message']);
    }

    public function test_htmx_topic_failure_keeps_the_saved_draft_url_and_can_be_retried(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $headers = ['HX-Request' => 'true'];
        $data = [
            'version' => 0, 'board' => $this->childBoardId, 'character' => $this->characterId,
            'title' => $this->prefix.'_recoverable_topic', 'intent' => 'publish',
            'elements' => [['type' => 'message', 'message' => '']],
        ];
        $failed = $this->post(route('draft.topic.update', $this->childBoardId), $data, $headers);
        $draft = PostDraft::where('user_id', $this->userId)->whereNull('thread_id')->firstOrFail();
        $failed->assertStatus(422)->assertHeader('X-Draft-Version', '1')
            ->assertHeader('X-Draft-Action', route('draft.update', $draft))
            ->assertHeader('X-Draft-Resume', route('draft.edit', $draft));
        $this->assertDatabaseMissing('threads', ['name' => $data['title']]);
        $this->post(route('draft.update', $draft), [
            ...$data, 'version' => 1,
            'elements' => [['type' => 'message', 'message' => 'Wiederhergestellter Text']],
        ], $headers)->assertOk()->assertHeader('HX-Redirect');
        $this->assertDatabaseMissing('post_drafts', ['id' => $draft->id]);
        $this->assertDatabaseHas('threads', ['name' => $data['title']]);
    }

    public function test_autosave_scene_errors_return_the_saved_version_for_correction(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $url = route('draft.reply.update', $this->threadId);
        $data = [
            'version' => 0, 'character' => $this->characterId, 'intent' => 'autosave',
            'elements' => [['type' => 'transfer', 'source' => 'character', 'recipient_party' => 'character']],
        ];
        $this->postJson($url, $data)->assertStatus(422)->assertJsonPath('version', 1)
            ->assertJsonValidationErrors('elements.0');
        $this->postJson($url, [
            ...$data, 'version' => 1,
            'elements' => [['type' => 'message', 'message' => 'Korrigierter Entwurf']],
        ])->assertOk()->assertJsonPath('version', 2);
    }

    public function test_migration_audit_reports_a_missing_message_subtype_after_cleanup(): void
    {
        $elementId = DB::table('post_elements')->where('post_id', $this->postId)->where('type', 'message')->value('id');
        DB::table('post_messages')->where('post_element_id', $elementId)->delete();
        $report = app(PostElementMigrationAuditor::class)->audit();
        $this->assertFalse($report['passed']);
        $this->assertFalse($report['legacy_message_checks']);
        $this->assertContains($elementId, $report['issues']['elements_missing_subtype']['sample_ids']);
    }

    public function test_cleanup_removed_only_obsolete_content_and_signature_columns(): void
    {
        foreach ([
            'posts' => ['message', 'smilies', 'signature'],
            'characters' => ['signature'],
            'users' => ['hide_signature'],
            'bb3_config' => ['ch_signature'],
        ] as $table => $columns) {
            foreach ($columns as $column) {
                $this->assertFalse(Schema::hasColumn($table, $column));
            }
        }
        $this->assertTrue(Schema::hasTable('thread_scenes'));
        $this->assertTrue(Schema::hasColumn('post_messages', 'smilies'));
        $this->assertSame($this->prefix.'_message', Post::findOrFail($this->postId)->messageText());
    }

    public function test_cleanup_refuses_missing_elements_before_altering_the_schema(): void
    {
        DB::table('post_elements')->where('post_id', $this->postId)->delete();
        $migration = require database_path('migrations/2026_11_11_090000_drop_legacy_post_content_and_signatures.php');

        try {
            $migration->up();
            $this->fail('Cleanup must not proceed with missing post content.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('posts_without_elements', $exception->getMessage());
        }
        $this->assertDatabaseHas('posts', ['id' => $this->postId]);
    }

    public function test_cleanup_preserves_signatures_and_refuses_to_drop_an_unmerged_one(): void
    {
        $schema = Schema::getFacadeRoot();
        $schema->table('characters', fn ($table) => $table->text('signature')->nullable());
        $signature = $this->prefix.'_preserved_signature';
        DB::table('characters')->where('id', $this->characterId)->update(['signature' => $signature]);
        $migration = require database_path('migrations/2026_11_11_090000_drop_legacy_post_content_and_signatures.php');

        try {
            try {
                $migration->up();
                $this->fail('Cleanup discarded an unmerged signature.');
            } catch (\RuntimeException $exception) {
                $this->assertStringContainsString('legacy_signature_loss', $exception->getMessage());
                $this->assertTrue($schema->hasColumn('characters', 'signature'));
            }
            $text = '[B]Ehemalige Signatur[/B]'."\n".$signature;
            DB::table('characters')->where('id', $this->characterId)->update(['usertext' => $text]);
            $migration->up();
            $this->assertFalse($schema->hasColumn('characters', 'signature'));
            $this->assertSame($text, Character::findOrFail($this->characterId)->usertext);
        } finally {
            if ($schema->hasColumn('characters', 'signature')) {
                $schema->table('characters', fn ($table) => $table->dropColumn('signature'));
            }
        }
    }

    public function test_message_text_and_exports_use_only_element_content(): void
    {
        $post = Post::findOrFail($this->postId);
        $post->messages()->update(['message' => '']);
        $post->setRawAttributes([...$post->getAttributes(), 'message' => 'Obsolete fallback text']);
        $this->assertSame('', $post->messageText());
        $this->assertSame('', app(PostMarkdownRenderer::class)->render($post));

        $post->messages()->update(['message' => '0']);
        $post = $post->fresh();
        $this->assertSame('0', $post->messageText());
        $this->assertSame('0', app(PostMarkdownRenderer::class)->render($post));
    }

    public function test_generalized_action_can_pick_up_from_scene_location_only_for_posting_character(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $sceneId = $this->createSceneAt($this->postTime);
        $itemId = $this->createStackableItem($this->prefix.'_generalized_pickup');
        $inventoryId = $this->createInventory($itemId, 2, PermissionEntityType::LOCATION, $this->locationId);
        $elements = [[
            'type' => 'transfer',
            'scene_key' => 'scene:'.$sceneId,
            'source' => 'location:'.$this->locationId,
            'recipient_party' => 'character',
            'inventory' => [$inventoryId => $inventoryId],
            'inventorystack' => [$inventoryId => '1'],
        ]];

        $response = $this->post(route('draft.reply.update', $this->threadId), [
            'version' => 0,
            'character' => $this->characterId,
            'intent' => 'publish',
            'elements' => $elements,
        ]);
        $transfer = DB::table('transfers')->where('thread_scene_id', $sceneId)->latest('id')->first();
        $response->assertRedirect();
        $this->assertSame(PermissionEntityType::LOCATION->value, (int) $transfer->sender_type);
        $this->assertSame($this->characterId, (int) $transfer->recipient_id);

        $secondInventoryId = $this->createInventory($itemId, 1, PermissionEntityType::LOCATION, $this->locationId);
        $invalid = $this->post(route('draft.reply.update', $this->threadId), [
            'version' => 0,
            'character' => $this->characterId,
            'intent' => 'publish',
            'elements' => [[
                ...$elements[0],
                'recipient_party' => 'character:'.$this->secondCharacterId,
                'inventory' => [$secondInventoryId => $secondInventoryId],
                'inventorystack' => [$secondInventoryId => '1'],
            ]],
        ]);
        $invalid->assertSessionHasErrors('recipient_party');
    }

    public function test_reply_and_topic_drafts_enforce_cardinality_and_optimistic_versions(): void
    {
        $drafts = app(PostDraftService::class);
        $user = User::findOrFail($this->userId);
        $thread = ForumThread::findOrFail($this->threadId);
        $replyState = $drafts->replyState($user, $thread);
        $this->assertFalse($replyState->exists);
        $this->assertDatabaseMissing('post_drafts', ['user_id' => $user->id, 'thread_id' => $thread->id]);
        $reply = $drafts->saveReply($thread, $user, [
            'character' => $this->characterId,
            'elements' => [['type' => 'message', 'message' => 'Gespeichert', 'smilies' => true]],
        ], 0);
        $this->assertSame($reply->id, $drafts->replyState($user, $thread)->id);

        $topicA = $drafts->saveTopic($user, [
            'board' => $this->childBoardId,
            'title' => 'Thema A',
            'character' => $this->characterId,
            'elements' => [['type' => 'message', 'message' => '', 'smilies' => true]],
        ], 0);
        $topicB = $drafts->saveTopic($user, [
            'board' => $this->childBoardId,
            'title' => 'Thema B',
            'character' => $this->characterId,
            'elements' => [['type' => 'message', 'message' => '', 'smilies' => true]],
        ], 0);
        $this->assertNotSame($topicA->id, $topicB->id);

        try {
            $saved = $drafts->save($reply, $user, [
                'board' => $this->childBoardId,
                'character' => $this->characterId,
                'elements' => [['type' => 'message', 'message' => 'Neu', 'smilies' => true]],
            ], $reply->version);
            $this->assertSame($reply->version + 1, $saved->version);

            try {
                $drafts->save($reply, $user, [
                    'character' => $this->characterId,
                    'elements' => [['type' => 'message', 'message' => 'Veraltet', 'smilies' => true]],
                ], $reply->version);
                $this->fail('A stale draft overwrote the newer version.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('draft', $exception->errors());
            }
        } finally {
            $topicA->delete();
            $topicB->delete();
        }
    }

    public function test_empty_composers_are_not_saved_and_reply_drafts_resume_in_their_thread(): void
    {
        $user = User::findOrFail($this->userId);
        $thread = ForumThread::findOrFail($this->threadId);
        $this->actingAs($user);

        $this->get(route('draft.topic', $this->childBoardId))
            ->assertOk()
            ->assertSee('action="'.route('draft.topic.update', $this->childBoardId).'"', false)
            ->assertSee('value="0" id="draft-version"', false);
        $this->assertDatabaseMissing('post_drafts', ['user_id' => $user->id]);

        $empty = $this->postJson(route('draft.topic.update', $this->childBoardId), [
            'version' => 0,
            'board' => $this->childBoardId,
            'title' => '',
            'character' => $this->characterId,
            'intent' => 'autosave',
            'elements' => [['type' => 'message', 'message' => '', 'smilies' => true]],
        ]);
        $empty->assertOk()->assertJsonPath('version', 0)->assertJsonPath('saved_at', null);
        $this->assertDatabaseMissing('post_drafts', ['user_id' => $user->id]);

        $saved = $this->postJson(route('draft.topic.update', $this->childBoardId), [
            'version' => 0,
            'board' => $this->childBoardId,
            'title' => '',
            'character' => $this->characterId,
            'intent' => 'autosave',
            'elements' => [['type' => 'message', 'message' => 'Ein Anfang', 'smilies' => true]],
        ]);
        $topicDraft = PostDraft::query()->where('user_id', $user->id)->whereNull('thread_id')->firstOrFail();
        $saved->assertOk()->assertJsonPath('version', 1)->assertJsonPath('action', route('draft.update', $topicDraft));

        $this->postJson(route('draft.update', $topicDraft), [
            'version' => 1,
            'board' => $this->childBoardId,
            'title' => '',
            'character' => $this->characterId,
            'intent' => 'autosave',
            'elements' => [['type' => 'message', 'message' => '', 'smilies' => true]],
        ])->assertOk()->assertJsonPath('version', 0);
        $this->assertDatabaseMissing('post_drafts', ['id' => $topicDraft->id]);

        app(PostDraftService::class)->saveReply($thread, $user, [
            'character' => $this->characterId,
            'elements' => [['type' => 'message', 'message' => 'Antwortentwurf', 'smilies' => true]],
        ], 0);
        $this->get(route('draft.index'))
            ->assertOk()
            ->assertSee(route('thread.view', $thread).'#post-composer', false)
            ->assertDontSee('/draft/'.$topicDraft->id, false);
    }

    public function test_mixed_composition_is_published_in_order_with_two_polls_and_a_scene(): void
    {
        $originalCreatePoll = (int) DB::table('permits')->where('name', 'createpoll')->value('standard');
        $this->setPermitStandard('createpoll', 2);
        $this->setPermitStandard('setthreadscene', 2);
        $this->setPermitStandard('endthreadscene', 2);

        try {
            $composition = PostCompositionData::fromArray([
                ['type' => 'poll', 'question' => 'Vorher?', 'options' => ['Ja', 'Nein'], 'visibility' => 'anonymous', 'max_choices' => 1],
                ['type' => 'scene_transition', 'scene_action' => 'start', 'scene_key' => 'scene-a', 'location_id' => $this->locationId, 'story_at' => $this->postTime],
                ['type' => 'message', 'message' => 'In der Szene', 'smilies' => true],
                ['type' => 'scene_transition', 'scene_action' => 'end', 'story_at' => $this->postTime + 60],
                ['type' => 'poll', 'question' => 'Nachher?', 'options' => ['Ja', 'Nein'], 'visibility' => 'open', 'max_choices' => 1],
            ]);

            $post = app(PostWriter::class)->createComposition(
                ForumThread::findOrFail($this->threadId),
                User::findOrFail($this->userId),
                $this->characterId,
                $composition,
                '127.0.0.1',
            );

            $this->assertSame(
                ['poll', 'scene_transition', 'message', 'scene_transition', 'poll'],
                $post->elements()->orderBy('position')->get()->map(fn ($element) => $element->type->value)->all(),
            );
            $this->assertSame(2, $post->elements()->where('type', 'poll')->count());
            $this->assertSame(1, DB::table('thread_scenes')->where('thread_id', $this->threadId)->whereNotNull('ended_at')->count());
        } finally {
            $this->setPermitStandard('createpoll', $originalCreatePoll);
        }
    }

    public function test_open_and_anonymous_poll_votes_are_final_and_store_only_the_intended_attribution(): void
    {
        $originalCreatePoll = (int) DB::table('permits')->where('name', 'createpoll')->value('standard');
        $originalVotePoll = (int) DB::table('permits')->where('name', 'votepoll')->value('standard');
        $this->setPermitStandard('createpoll', 2);
        $this->setPermitStandard('votepoll', 2);
        $this->actingAs(User::findOrFail($this->userId));

        try {
            $post = app(PostWriter::class)->createComposition(
                ForumThread::findOrFail($this->threadId),
                User::findOrFail($this->userId),
                $this->characterId,
                PostCompositionData::fromArray([
                    ['type' => 'poll', 'question' => 'Offen?', 'options' => ['Ja', 'Nein'], 'visibility' => 'open', 'max_choices' => 1],
                    ['type' => 'poll', 'question' => 'Anonym?', 'options' => ['Links', 'Rechts'], 'visibility' => 'anonymous', 'max_choices' => 1],
                ]),
                '127.0.0.1',
            );
            $polls = $post->elements()->with('poll.options')->orderBy('position')->get()->pluck('poll');
            $openPoll = $polls[0];
            $anonymousPoll = $polls[1];
            $openOption = $openPoll->options->first();
            $anonymousOption = $anonymousPoll->options->first();

            $this->post(route('poll.vote', $openPoll), ['options' => $openPoll->options->pluck('id')->all()])
                ->assertSessionHasErrors('options');
            $this->post(route('poll.vote', $openPoll), ['options' => [$openOption->id]])
                ->assertSessionHasNoErrors();
            $this->post(route('poll.vote', $openPoll), ['options' => [$openPoll->options->last()->id]])
                ->assertSessionHasErrors('poll');

            $openParticipationId = (int) DB::table('poll_participations')
                ->where('poll_id', $openPoll->id)->where('user_id', $this->userId)->value('id');
            $this->assertDatabaseHas('poll_choices', [
                'poll_participation_id' => $openParticipationId,
                'poll_option_id' => $openOption->id,
            ]);

            $this->post(route('poll.vote', $anonymousPoll), ['options' => [$anonymousOption->id]])
                ->assertSessionHasNoErrors();
            $anonymousParticipationId = (int) DB::table('poll_participations')
                ->where('poll_id', $anonymousPoll->id)->where('user_id', $this->userId)->value('id');
            $this->assertDatabaseMissing('poll_choices', ['poll_participation_id' => $anonymousParticipationId]);
            $this->assertDatabaseHas('poll_options', ['id' => $anonymousOption->id, 'unattributed_votes' => 1]);

            $this->get(route('thread.view', $this->threadId))
                ->assertOk()
                ->assertSee('/user/view/'.$this->userId, false);
        } finally {
            $this->setPermitStandard('createpoll', $originalCreatePoll);
            $this->setPermitStandard('votepoll', $originalVotePoll);
        }
    }

    public function test_draft_publication_deletes_only_successful_drafts_and_retains_failed_compositions(): void
    {
        $user = User::findOrFail($this->userId);
        $thread = ForumThread::findOrFail($this->threadId);
        $this->actingAs($user);
        $published = $this->post(route('draft.reply.update', $thread), [
            'version' => 0,
            'character' => $this->characterId,
            'intent' => 'publish',
            'elements' => [['type' => 'message', 'message' => $this->prefix.'_draft_publication', 'smilies' => '1']],
        ]);
        $post = Post::query()->whereRelation('messages', 'message', $this->prefix.'_draft_publication')->firstOrFail();
        $published->assertRedirect(route('post.view', $post));
        $this->assertDatabaseMissing('post_drafts', ['user_id' => $user->id, 'thread_id' => $thread->id]);

        $this->createSceneAt($this->postTime);
        $failed = $this->post(route('draft.reply.update', $thread), [
            'version' => 0,
            'character' => $this->characterId,
            'intent' => 'publish',
            'elements' => [[
                'type' => 'poll',
                'question' => 'Innerhalb der Szene?',
                'options' => ['Ja', 'Nein'],
                'visibility' => 'anonymous',
                'max_choices' => 1,
            ]],
        ]);

        $failed->assertSessionHasErrors('elements.0');
        $this->assertDatabaseHas('post_drafts', ['user_id' => $user->id, 'thread_id' => $thread->id]);
        $this->assertDatabaseMissing('polls', ['question' => 'Innerhalb der Szene?']);
    }

    public function test_composer_query_indexes_cover_character_ordering_and_thread_cursors(): void
    {
        $indexes = collect(Schema::getIndexes('posts'))->keyBy('name');
        $this->assertSame(['character_id', 'thread_id', 'time'], $indexes['posts_character_thread_time_index']['columns']);
        $this->assertSame(['thread_id', 'id'], $indexes['posts_thread_cursor_index']['columns']);
    }

    public function test_scene_markers_offer_only_valid_contexts_and_allow_a_change_before_transfers(): void
    {
        $this->setPermitStandard('setthreadscene', 2);
        $this->setPermitStandard('endthreadscene', 2);
        $user = User::findOrFail($this->userId);
        $drafts = app(PostDraftService::class);
        $thread = ForumThread::findOrFail($this->threadId);
        $poll = ['type' => 'poll', 'question' => 'Frage?', 'options' => ['Ja', 'Nein']];
        $this->assertNotContains('scene_start', $drafts->markerOptions([['type' => 'message', 'message' => ''], $poll], $thread)[0]);
        $this->createSceneAt($this->postTime);
        $thread = $thread->fresh();
        $payload = $drafts->bindAndValidateScenes([['type' => 'message', 'message' => ''], ['type' => 'transfer']], $thread);
        $this->assertContains('scene_start', $drafts->markerOptions($payload, $thread)[0]);
        $payload[0]['message'] = '[scene /]';
        $converted = $drafts->convertMarkers($payload, null, $user, $thread);
        $this->assertSame('start', $converted[0]['scene_action']);
        $this->assertSame($converted[0]['scene_key'], $converted[1]['scene_key']);
        $this->assertNotSame('scene:'.$thread->currentScene->id, $converted[1]['scene_key']);
        $this->assertNotContains(0, $drafts->validMoveTargets($converted, $thread)[1]);
        $this->setPermitStandard('endthreadscene', 0);
        $converted = app(PostDraftService::class)->convertMarkers($payload, null, $user, $thread);
        $this->assertSame('start', $converted[0]['scene_action']);
        $this->setPermitStandard('setthreadscene', 0);
        try {
            app(PostDraftService::class)->convertMarkers($payload, null, $user, $thread);
            $this->fail('Changing scene must retain its own permission check.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
    }

    public function test_multiple_scene_markers_can_change_context_then_end_before_a_poll(): void
    {
        $this->setPermitStandard('setthreadscene', 2);
        $this->setPermitStandard('endthreadscene', 2);
        $this->mock(PermissionService::class)->shouldReceive('allows')->andReturn(true);
        $this->createSceneAt($this->postTime);
        $converted = app(PostDraftService::class)->convertMarkers([
            ['type' => 'message', 'message' => '[scene /][transfer /][scene /][poll /]'],
        ], null, User::findOrFail($this->userId), ForumThread::findOrFail($this->threadId));
        $this->assertSame(['scene_transition', 'transfer', 'scene_transition', 'poll'], array_column($converted, 'type'));
        $this->assertSame('start', $converted[0]['scene_action']);
        $this->assertSame('end', $converted[2]['scene_action']);
        $this->assertSame($converted[0]['scene_key'], $converted[1]['scene_key']);
    }

    public function test_scene_location_search_is_paged_and_preserves_a_selection_outside_the_results(): void
    {
        $this->get(route('draft.locations', ['index' => 0]))->assertRedirect();
        $this->actingAs(User::findOrFail($this->userId));
        $ids = [];
        try {
            for ($i = 0; $i < 25; $i++) {
                $ids[] = Location::factory()->create(['name' => $this->prefix.'_search_'.$i,
                    'parent_type' => PermissionEntityType::TERRITORY, 'parent_id' => Territory::whereDoesntHave('children')->value('id')])->id;
            }
            $choices = app(LocationRepository::class)->composerChoices($this->prefix.'_search_', 1, $this->locationId);
            $this->assertCount(21, $choices['options']);
            $this->assertSame(25, $choices['matches']->total());
            $this->assertSame((string) $this->locationId, $choices['options'][0]['value']);
            $page = $this->get(route('draft.locations', ['index' => 2, 'q' => $this->prefix.'_search_', 'page' => 2]))->assertOk();
            $this->assertSame(5, substr_count($page->getContent(), 'name="elements[2][location_id]"'));
            $this->getJson(route('draft.locations', ['index' => -1]))->assertUnprocessable();
            $this->post(route('draft.reply.update', $this->threadId), [
                'version' => 0, 'character' => $this->characterId, 'intent' => 'location_search:1:2',
                'elements' => [
                    ['type' => 'message', 'message' => 'Ungespeicherter Text bleibt erhalten.'],
                    ['type' => 'scene_transition', 'scene_action' => 'start', 'location_id' => $this->locationId,
                        'location_query' => $this->prefix.'_search_', 'story_at' => now()->format('Y-m-d\TH:i')],
                ],
            ])->assertSessionHasNoErrors()->assertRedirect();
            $draft = PostDraft::where('user_id', $this->userId)->where('thread_id', $this->threadId)->firstOrFail();
            $this->assertSame('Ungespeicherter Text bleibt erhalten.', $draft->payload[0]['message']);
            $this->assertSame(2, $draft->payload[1]['location_page']);
            $this->assertSame($this->prefix.'_search_', $draft->payload[1]['location_query']);
            $this->get(route('thread.view', $this->threadId))->assertOk()
                ->assertSee('value="'.$this->locationId.'" class="composer-scene-place" checked', false);
        } finally {
            Location::whereKey($ids)->delete();
        }
    }

    public function test_scene_inputs_and_display_use_the_same_timezone_in_winter_and_summer(): void
    {
        foreach (['2026-01-15T18:30', '2026-07-15T18:30'] as $local) {
            $element = app(PostDraftService::class)->normalizePayload([['type' => 'scene_transition', 'story_at' => $local]])[0];
            $display = new Datetime(Carbon::createFromTimestamp($element['story_at']));
            $this->assertSame('18:30', $display->timeString);
            $this->assertSame(config('app.timezone'), $display->time->timezoneName);
        }
    }

    public function test_subscribed_thread_keeps_reply_permissions_on_a_cold_permission_cache(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        ThreadSubscription::create([
            'user_id' => $this->userId, 'thread_id' => $this->threadId,
            'email_frequency' => ThreadEmailFrequency::NONE,
            'last_emailed_post_id' => $this->postId,
        ]);
        Cache::forget('user_permissions:'.$this->userId);
        Cache::forget('user_permits:'.$this->userId);
        app()->forgetInstance(PermissionService::class);
        $this->get(route('thread.view', $this->threadId))->assertOk()
            ->assertSee('id="post-composer"', false);
    }

    public function test_permission_middleware_uses_its_cache_and_rebuilds_both_halves_when_invalidated(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $middleware = app(FetchPermissions::class);
        $request = Request::create('/');
        $next = fn () => response('ok');
        $middleware->handle($request, $next);
        $permissions = $request->attributes->get('userPermissions');
        $permits = $request->attributes->get('userPermits');
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $middleware->handle($request, $next);
            $this->assertSame([], DB::getQueryLog());
            $this->assertSame($permissions, $request->attributes->get('userPermissions'));
            $this->assertSame($permits, $request->attributes->get('userPermits'));
            Cache::forget('user_permits:'.$this->userId);
            $middleware->handle($request, $next);
            $this->assertNotEmpty(DB::getQueryLog());
            $this->assertSame($permissions, $request->attributes->get('userPermissions'));
            $this->assertSame($permits, $request->attributes->get('userPermits'));
        } finally {
            DB::disableQueryLog();
        }
    }

    private function setPermitStandard(string $name, int $standard): void
    {
        DB::table('permits')->where('name', $name)->update(['standard' => $standard]);
        Cache::forget('user_permits:'.$this->userId);
        Cache::forget('user_permissions:'.$this->userId);
        app()->forgetInstance(PermissionService::class);
    }

    private function rememberAndGrantMarkdownExportPermit(): void
    {
        $permit = DB::table('permits')->where('name', 'exportmarkdown')->first();
        $this->originalExportMarkdownPermitStandard = $permit ? (int) $permit->standard : null;

        DB::table('permits')->updateOrInsert(
            ['name' => 'exportmarkdown'],
            ['standard' => 0],
        );

        $this->exportMarkdownPermitId = (int) DB::table('permits')->where('name', 'exportmarkdown')->value('id');

        $permission = DB::table('permissions')
            ->where('recipient_type', PermissionEntityType::GROUP->value)
            ->where('recipient_id', 2)
            ->where('subject_type', 0)
            ->where('subject_id', 0)
            ->where('permit_id', $this->exportMarkdownPermitId)
            ->first();
        $this->originalExportMarkdownAdminPermissionValue = $permission ? (int) $permission->value : null;

        DB::table('permissions')->updateOrInsert(
            [
                'recipient_type' => PermissionEntityType::GROUP->value,
                'recipient_id' => 2,
                'subject_type' => 0,
                'subject_id' => 0,
                'permit_id' => $this->exportMarkdownPermitId,
            ],
            ['value' => 2],
        );

        Cache::flush();
    }

    private function restoreMarkdownExportPermit(): void
    {
        if ($this->originalExportMarkdownAdminPermissionValue === null) {
            DB::table('permissions')
                ->where('recipient_type', PermissionEntityType::GROUP->value)
                ->where('recipient_id', 2)
                ->where('subject_type', 0)
                ->where('subject_id', 0)
                ->where('permit_id', $this->exportMarkdownPermitId)
                ->delete();
        } else {
            DB::table('permissions')
                ->where('recipient_type', PermissionEntityType::GROUP->value)
                ->where('recipient_id', 2)
                ->where('subject_type', 0)
                ->where('subject_id', 0)
                ->where('permit_id', $this->exportMarkdownPermitId)
                ->update(['value' => $this->originalExportMarkdownAdminPermissionValue]);
        }

        if ($this->originalExportMarkdownPermitStandard === null) {
            DB::table('permits')->where('id', $this->exportMarkdownPermitId)->delete();
        } else {
            DB::table('permits')
                ->where('id', $this->exportMarkdownPermitId)
                ->update(['standard' => $this->originalExportMarkdownPermitStandard]);
        }

        Cache::flush();
    }
}
