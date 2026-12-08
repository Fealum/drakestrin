<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\User\Character;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UserReadTest extends TestCase
{
    private const TEST_PROTOCOL_ID = 120;

    private string $prefix;
    private int $viewerId;
    private int $userId;
    private int $characterId;
    private int $protocolId;
    private int $contactId;
    private int $timestamp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prefix = '000_ct_user_' . substr(str_replace('.', '_', uniqid('', true)), 0, 8);
        $this->timestamp = now()->timestamp - 10 * 86400;

        $this->viewerId = DB::table('users')->insertGetId([
            'name' => $this->prefix . '_viewer',
            'password' => 'secret',
            'email' => $this->prefix . '_viewer@example.test',
            'regemail' => $this->prefix . '_viewer@example.test',
            'regdate' => $this->timestamp,
            'lastvisit' => $this->timestamp,
            'lastactivity' => $this->timestamp,
            'interests' => '',
            'location' => '',
            'work' => '',
            'usertext' => '',
            'wohnort' => '',
        ]);

        $this->userId = DB::table('users')->insertGetId([
            'name' => $this->prefix . '_member',
            'password' => 'secret',
            'email' => $this->prefix . '_member@example.test',
            'regemail' => $this->prefix . '_member@example.test',
            'regdate' => $this->timestamp,
            'lastvisit' => $this->timestamp,
            'lastactivity' => $this->timestamp,
            'birthday' => 1024,
            'interests' => $this->prefix . '_interests',
            'location' => $this->prefix . '_location',
            'work' => $this->prefix . '_work',
            'usertext' => $this->prefix . "_profile\ntext",
            'gender' => 1,
            'post_count' => 12,
            'wohnort' => '',
        ]);

        $this->characterId = DB::table('characters')->insertGetId([
            'name' => $this->prefix . '_character',
            'post_count' => 7,
            'regdate' => $this->timestamp,
            'birthday' => 2048,
            'interests' => $this->prefix . '_char_interests',
            'location' => $this->prefix . '_char_location',
            'work' => $this->prefix . '_char_work',
            'gender' => 2,
            'usertext' => $this->prefix . '_char_text',
            'user_id' => $this->userId,
        ]);

        DB::table('group_user')->insert([
            'user_id' => $this->userId,
            'group_id' => 2,
        ]);

        $this->protocolId = self::TEST_PROTOCOL_ID;
        DB::table('protocols')->updateOrInsert(['id' => $this->protocolId], [
            'name' => 'Proto',
            'format' => '',
            'link' => 'https://example.test/\1',
        ]);

        $this->contactId = DB::table('user_contacts')->insertGetId([
            'user_id' => $this->userId,
            'protocol_id' => $this->protocolId,
            'contact' => $this->prefix . '_contact',
        ]);
    }

    protected function tearDown(): void
    {
        DB::table('user_contacts')
            ->where('id', $this->contactId)
            ->orWhere('user_id', $this->userId)
            ->delete();
        DB::table('protocols')->where('id', $this->protocolId)->delete();
        DB::table('permissions')->whereIn('recipient_id', [$this->viewerId, $this->userId])->delete();
        DB::table('group_user')->where('user_id', $this->userId)->delete();
        DB::table('characters')->where('name', 'like', $this->prefix . '%')->delete();
        DB::table('onlines')->whereIn('user_id', [$this->viewerId, $this->userId])->delete();
        DB::table('users')->where('name', 'like', $this->prefix . '%')->delete();

        parent::tearDown();
    }

    public function test_user_list_renders_legacy_member_overview_shape(): void
    {
        $response = $this->get('/user/viewall/name,a');

        $response->assertOk();
        $response->assertSee('Mitglieder');
        $response->assertSee('Sortieren');
        $response->assertSee('/user/viewall/postsperday,d;name,d', false);
        $response->assertSee($this->prefix . '_member');
        $response->assertSee('(1,20 / Tag)');
        $response->assertSee('/user/view/' . $this->userId, false);
        $response->assertSee('/user/character/' . $this->characterId, false);
        $response->assertSee('/board/filter/user_contains:' . $this->userId, false);
        $response->assertSee('/board/filter/char_contains:' . $this->characterId, false);
        $response->assertDontSee('?page=', false);
    }

    public function test_user_profile_renders_read_only_legacy_links_and_contact_data(): void
    {
        $this->actingAs(User::findOrFail($this->viewerId));

        $response = $this->get('/user/view/' . $this->userId);

        $response->assertOk();
        $response->assertSee($this->prefix . '_profile');
        $response->assertSee('Aktivität');
        $response->assertSee('<em>Beiträge pro Tag:</em> 1,20', false);
        $response->assertSee('Gruppen');
        $response->assertSee('/group/view/2', false);
        $response->assertSee('/board/filter/user_contains:' . $this->userId, false);
        $response->assertSee('/user/character/' . $this->characterId, false);
        $response->assertSee('Proto');
        $response->assertSee('https://example.test/' . $this->prefix . '_contact', false);
        $response->assertSee('/conversation/view/' . $this->userId, false);
    }

    public function test_group_profile_renders_legacy_member_list_shape(): void
    {
        $response = $this->get('/group/view/2');

        $response->assertOk();
        $response->assertSee('Gruppe');
        $response->assertSee('Mitglieder');
        $response->assertSee($this->prefix . '_member');
        $response->assertSee('(1,20 / Tag)');
        $response->assertSee('/user/view/' . $this->userId, false);
        $response->assertSee('/user/character/' . $this->characterId, false);
        $response->assertDontSee('?page=', false);
    }

    public function test_character_profile_renders_parent_user_and_profile_information(): void
    {
        $response = $this->get('/user/character/' . $this->characterId);

        $response->assertOk();
        $response->assertSee($this->prefix . '_character');
        $response->assertSee('Übergeordneter Nutzer');
        $response->assertSee('/user/view/' . $this->userId, false);
        $response->assertSee('/board/filter/char_contains:' . $this->characterId, false);
        $response->assertSee('<em>Beiträge pro Tag:</em> 0,70', false);
        $response->assertSee($this->prefix . '_char_interests');
        $response->assertSee($this->prefix . '_char_work');
    }

    public function test_character_owner_sees_edit_link_without_explicit_permission(): void
    {
        $this->actingAs(User::findOrFail($this->userId));

        $response = $this->get('/user/character/' . $this->characterId);

        $response->assertOk();
        $response->assertSee('/user/editcharacter/' . $this->characterId, false);

        $edit = $this->get('/user/editcharacter/' . $this->characterId);

        $edit->assertOk();
        $edit->assertSee('Avatar nicht ändern');
    }

    public function test_character_can_be_created_from_legacy_user_route(): void
    {
        $this->grantPermit($this->userId, 'createcharacter');
        $this->actingAs(User::findOrFail($this->userId));

        $form = $this->get('/user/createcharacter/' . $this->userId);
        $form->assertOk();
        $form->assertSee('Neuen Charakter erstellen');
        $form->assertSeeInOrder([
            '<label for="name"',
            'Wie heißt Dein Charakter?',
            '<legend>Volk <small>(freiwillig)</small></legend>',
            'Kaum ein Winkel des Kaiserreiches',
            'id="people_key-andere"',
            '<legend>Herkunft <small>(freiwillig)</small></legend>',
            'Maguschakademie zu Riom',
            'Jenseits des Reichs',
            '<label for="work"',
            'Amt oder Beruf',
        ], false);
        $form->assertDontSee('Mehr über Deine Figur festlegen');
        $form->assertSee('aria-describedby="work-hint"', false);
        $form->assertViewHas('people', fn($people) => $people->keys()->all() === [
            'menschen',
            'halblinge',
            'vampire',
            'elfen',
            'elben',
            'zwerge',
            'drachen',
            'andere',
        ]);
        $form->assertSee('type="radio" id="people_key-menschen"', false);
        $form->assertSee('type="radio" id="origin_territory_id-5"', false);
        $form->assertDontSee('value="thisz"', false);
        $form->assertSee('/menschen"', false);
        $form->assertSee('/elfen"', false);
        $form->assertDontSee('/elben"', false);
        $form->assertDontSee('/zwerge"', false);
        $form->assertSee('Bevölkerung und Völker in der Bibliothek');
        $form->assertSee('Pisar in der Bibliothek');

        $this->from('/user/createcharacter/'.$this->userId)
            ->post('/user/createcharacter/'.$this->userId, ['name' => $this->prefix.'_new_character', 'people_key' => 'orks'])
            ->assertSessionHasErrors('people_key');
        $this->get('/user/createcharacter/'.$this->userId)
            ->assertOk()
            ->assertSee('id="validation-errors"', false)
            ->assertSee('value="'.$this->prefix.'_new_character"', false);

        $response = $this->post('/user/createcharacter/' . $this->userId, [
            'name' => $this->prefix . '_new_character',
        ]);

        $characterId = DB::table('characters')
            ->where('name', $this->prefix . '_new_character')
            ->value('id');

        $this->assertNotNull($characterId);
        $response->assertRedirect('/user/character/' . $characterId . '/ready');
        $this->get('/user/character/' . $characterId . '/ready')->assertOk()->assertSee('ist bereit fürs Spiel');
        $this->get('/user/editcharacter/' . $characterId)->assertOk()->assertSee('type="radio" id="people_key-orks"', false);
        $this->actingAs(User::findOrFail($this->viewerId))
            ->get('/user/character/' . $characterId . '/ready')->assertForbidden();
        $this->assertDatabaseHas('characters', [
            'id' => $characterId,
            'user_id' => $this->userId,
            'usertext' => '',
            'people_key' => null,
            'origin_territory_id' => null,
        ]);
    }

    public function test_character_owner_can_add_background_choices_and_keep_legacy_location_text(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $editUrl = '/user/editcharacter/' . $this->characterId;

        $this->get($editUrl)->assertOk()->assertSee($this->prefix . '_char_location');
        $this->from($editUrl)->post($editUrl, ['people_key' => 'halblinge', 'origin_territory_id' => 1])
            ->assertSessionHasErrors('origin_territory_id');
        $this->post($editUrl, ['people_key' => 'halblinge', 'origin_territory_id' => 5, 'work' => 'Schmiedin'])
            ->assertRedirect('/user/character/' . $this->characterId);

        $this->assertDatabaseHas('characters', [
            'id' => $this->characterId,
            'people_key' => 'halblinge',
            'origin_territory_id' => 5,
            'location' => $this->prefix . '_char_location',
            'work' => 'Schmiedin',
        ]);
        $this->get('/user/character/' . $this->characterId)->assertOk()->assertSee('Halblinge')->assertSee('Pisar');
    }

    public function test_character_owner_can_switch_between_outside_origin_and_a_province(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $editUrl = '/user/editcharacter/' . $this->characterId;
        $profileUrl = '/user/character/' . $this->characterId;

        $this->from($editUrl)->post($editUrl, ['people_key' => 'thisz'])
            ->assertSessionHasErrors('people_key');
        DB::table('characters')->where('id', $this->characterId)->update(['people_key' => 'thisz']);
        $this->post($editUrl, ['origin_territory_id' => Character::ORIGIN_OUTSIDE_REALM, 'location' => ''])
            ->assertRedirect($profileUrl);
        $this->assertDatabaseHas('characters', [
            'id' => $this->characterId,
            'people_key' => 'thisz',
            'origin_territory_id' => null,
            'origin_outside_realm' => true,
        ]);
        $this->get($profileUrl)->assertOk()->assertSee('Jenseits des Reichs');

        $this->post($editUrl, ['origin_territory_id' => 5])->assertRedirect($profileUrl);
        $this->assertDatabaseHas('characters', [
            'id' => $this->characterId,
            'origin_territory_id' => 5,
            'origin_outside_realm' => false,
        ]);
    }

    public function test_character_ready_suggests_the_matching_origin_board_before_the_fixed_play_locations(): void
    {
        $this->grantPermit($this->userId, 'createthread');
        $this->actingAs(User::findOrFail($this->userId));
        $editUrl = '/user/editcharacter/'.$this->characterId;
        $readyUrl = '/user/character/'.$this->characterId.'/ready';

        $this->post($editUrl, ['origin_territory_id' => 4])->assertRedirect();
        $this->get($readyUrl)->assertOk()->assertSeeInOrder([
            '/draft/topic/32?character='.$this->characterId,
            'Dies ist das Unterforum Deiner Herkunftsprovinz.',
            'Grifftens Taverne',
            'Marktschreier',
        ], false)->assertDontSee('/draft/topic/142?character=', false);

        $this->post($editUrl, ['origin_territory_id' => Character::ORIGIN_OUTSIDE_REALM])->assertRedirect();
        $this->get($readyUrl)->assertOk()->assertSeeInOrder([
            '/draft/topic/142?character='.$this->characterId,
            'Ausland',
            'Hier spielt, was jenseits des Reichs geschieht.',
            'Grifftens Taverne',
            'Marktschreier',
        ], false)->assertDontSee('/draft/topic/32?character=', false);
    }

    public function test_user_owner_can_edit_profile_and_select_avatarCharacter(): void
    {
        $this->actingAs(User::findOrFail($this->userId));

        $form = $this->get('/user/edit/' . $this->userId);
        $form->assertOk();
        $form->assertSee('Avatar des folgenden Charakters als Nutzeravatar benutzen');

        $response = $this->post('/user/edit/' . $this->userId, [
            'avatar_character_id' => $this->characterId,
            'usertext' => $this->prefix . '_updated_usertext',
            'gender' => 3,
            'birthday' => 2999,
            'location' => $this->prefix . '_updated_user_location',
            'interests' => $this->prefix . '_updated_user_interests',
            'work' => $this->prefix . '_updated_user_work',
            'edit' => 1,
        ]);

        $response->assertRedirect('/user/view/' . $this->userId);
        $this->assertDatabaseHas('users', [
            'id' => $this->userId,
            'avatar_character_id' => $this->characterId,
            'usertext' => $this->prefix . '_updated_usertext',
            'gender' => 3,
            'birthday' => 2999,
            'location' => $this->prefix . '_updated_user_location',
            'interests' => $this->prefix . '_updated_user_interests',
            'work' => $this->prefix . '_updated_user_work',
        ]);
    }

    public function test_user_owner_can_create_edit_and_delete_contact(): void
    {
        $this->actingAs(User::findOrFail($this->userId));

        $createForm = $this->get('/user/createcontact/' . $this->userId);
        $createForm->assertOk();
        $createForm->assertSee('Neue Kontaktmöglichkeit erstellen');

        $create = $this->post('/user/createcontact/' . $this->userId, [
            'protocol_id' => $this->protocolId,
            'contact' => $this->prefix . '_new_contact',
        ]);
        $create->assertRedirect('/user/view/' . $this->userId);

        $contactId = DB::table('user_contacts')
            ->where('user_id', $this->userId)
            ->where('contact', $this->prefix . '_new_contact')
            ->value('id');

        $this->assertNotNull($contactId);

        $editForm = $this->get('/user/editcontact/' . $contactId);
        $editForm->assertOk();
        $editForm->assertSee('Kontaktmöglichkeit bearbeiten');

        $edit = $this->post('/user/editcontact/' . $contactId, [
            'protocol_id' => $this->protocolId,
            'contact' => $this->prefix . '_changed_contact',
        ]);
        $edit->assertRedirect('/user/view/' . $this->userId);
        $this->assertDatabaseHas('user_contacts', [
            'id' => $contactId,
            'contact' => $this->prefix . '_changed_contact',
        ]);

        $deleteForm = $this->get('/user/deletecontact/' . $contactId);
        $deleteForm->assertOk();
        $deleteForm->assertSee('Kontaktmöglichkeit löschen');

        $delete = $this->post('/user/deletecontact/' . $contactId, [
            'delete' => 1,
        ]);
        $delete->assertRedirect('/user/view/' . $this->userId);
        $this->assertDatabaseMissing('user_contacts', [
            'id' => $contactId,
        ]);
    }

    public function test_character_can_be_edited_and_avatar_is_stored_on_public_disk(): void
    {
        Storage::fake('public');
        $this->grantPermit($this->userId, 'editcharacter');
        $this->actingAs(User::findOrFail($this->userId));

        $form = $this->get('/user/editcharacter/' . $this->characterId);
        $form->assertOk();
        $form->assertSee('Avatar nicht ändern');
        $form->assertSee('Nutzerkonto');

        $response = $this->post('/user/editcharacter/' . $this->characterId, [
            'usertext' => $this->prefix . '_updated_text',
            'gender' => 1,
            'birthday' => 3001,
            'location' => $this->prefix . '_updated_location',
            'interests' => $this->prefix . '_updated_interests',
            'work' => $this->prefix . '_updated_work',
            'changeavatar' => 1,
            'avatar' => UploadedFile::fake()->create('avatar.jpg', 10, 'image/jpeg'),
        ]);

        $response->assertRedirect('/user/character/' . $this->characterId);
        $this->assertDatabaseHas('characters', [
            'id' => $this->characterId,
            'usertext' => $this->prefix . '_updated_text',
            'gender' => 1,
            'birthday' => 3001,
            'location' => $this->prefix . '_updated_location',
            'interests' => $this->prefix . '_updated_interests',
            'work' => $this->prefix . '_updated_work',
            'avatar' => 1,
        ]);
        Storage::disk('public')->assertExists('character-avatars/' . $this->characterId . '.jpg');
        Storage::disk('public')->assertExists('character-avatars/thumb/' . $this->characterId . '.jpg');
    }

    private function grantPermit(int $userId, string $permitName, int $value = 1): void
    {
        DB::table('permissions')->insert([
            'recipient_type' => 0,
            'recipient_id' => $userId,
            'subject_type' => 0,
            'subject_id' => 0,
            'permit_id' => DB::table('permits')->where('name', $permitName)->value('id'),
            'value' => $value,
        ]);

        Cache::forget('user_permissions:' . $userId);
        Cache::forget('user_permits:' . $userId);
    }
}
