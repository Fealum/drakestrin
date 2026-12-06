<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyCsrfToken;
use App\Mail\EmailValidation;
use App\Models\User;
use App\Models\User\Character;
use App\Models\User\ValidEmail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

class VisitorEntryTest extends TestCase
{
    public function test_registration_starts_with_an_indexable_introduction_and_leads_to_character_creation(): void
    {
        $this->app->instance('env', 'production');
        $this->withoutMiddleware(VerifyCsrfToken::class);
        Mail::fake();
        $name = 'onboarding-'.bin2hex(random_bytes(5));
        $email = $name.'@iana.org';
        $failedUserId = null;

        try {
            $this->get('/')->assertOk()->assertSee('Teil dieser Welt werden')->assertDontSee('Staatsbürgerschaft');
            $this->get('/register')
                ->assertOk()
                ->assertHeaderMissing('X-Robots-Tag')
                ->assertSeeInOrder(['Mitspielen in Drachenstein', 'Du bist schon erfahren in Forenrollenspielen?', 'Dann spring hier zur Registrierung.', 'Die Reisende', 'Der Wirt', 'Wie antwortet die Reisende?', 'Bestätigungslink anfordern'])
                ->assertSee('character-avatars/thumb/i/r.jpg', false)
                ->assertSee('character-avatars/thumb/i/w.jpg', false)
                ->assertDontSee('class="datetime"', false)
                ->assertDontSee('aria-label="melden"', false)
                ->assertDontSee('autofocus')
                ->assertDontSee('Staatsbürgerschaft');
            $this->post('/register/validation', ['email' => 'keine-mailadresse'])
                ->assertRedirect('/register#registrierung')->assertSessionHasErrors('email');
            $this->get('/register')->assertOk()
                ->assertSee('for="registration-email"', false)
                ->assertSee('aria-describedby="registration-email-error"', false);

            $this->post('/register/validation', ['email' => $email])
                ->assertRedirect('/register/validation')->assertHeader('X-Robots-Tag', 'noindex');
            Mail::assertSent(EmailValidation::class, 1);
            $this->get('/register/validation')->assertOk()->assertHeader('X-Robots-Tag', 'noindex')
                ->assertSee($email)->assertSee('Adresse ändern')->assertSee('Link erneut senden');
            $this->post('/register/resend', ['email' => 'irrelevant@example.test'])
                ->assertRedirect('/register/validation')->assertSessionHas('status');
            Mail::assertSent(EmailValidation::class, 2);
            $mail = Mail::sent(EmailValidation::class)->first();
            $this->assertSame([$email, $email], Mail::sent(EmailValidation::class)->pluck('email')->all());
            $this->assertCount(1, Mail::sent(EmailValidation::class)->pluck('key')->unique());
            $this->assertStringContainsString('E-Mail-Adresse bestätigen', $mail->render());
            $confirmation = route('register.registration', ['email' => $email, 'key' => $mail->key], absolute: false);

            $this->get($confirmation)->assertOk()->assertHeader('X-Robots-Tag', 'noindex')
                ->assertSee('for="terms"', false)
                ->assertSee('Ich erkläre mich mit den')
                ->assertSee('href="'.route('static.terms').'"', false);
            $account = [
                'name' => $name,
                'password' => 'local-test-password',
                'password_confirmation' => 'local-test-password',
                'terms' => 'yes',
            ];
            ValidEmail::deleting(function (ValidEmail $pending) use ($email, &$failedUserId) {
                if ($pending->email === $email && $failedUserId === null) {
                    $failedUserId = User::where('email', $email)->firstOrFail()->id;

                    throw new RuntimeException('Simulierter Fehler beim Abschluss der Registrierung');
                }
            });
            $this->post($confirmation, $account)->assertInternalServerError();
            $this->assertGuest();
            $this->assertNotNull($failedUserId);
            $this->assertDatabaseMissing('users', ['id' => $failedUserId]);
            $this->assertDatabaseMissing('user_preferences', ['user_id' => $failedUserId]);
            $this->assertDatabaseMissing('group_user', ['user_id' => $failedUserId]);
            $this->assertDatabaseHas('valid_emails', ['email' => $email]);

            $this->post($confirmation, $account)->assertRedirect('/register/welcome');
            $user = User::where('name', $name)->firstOrFail();
            $this->assertAuthenticatedAs($user);
            $this->assertDatabaseHas('user_preferences', ['user_id' => $user->id]);
            $this->assertDatabaseHas('group_user', ['user_id' => $user->id, 'group_id' => 1]);
            $this->assertDatabaseMissing('valid_emails', ['email' => $email]);
            $this->post($confirmation, [...$account, 'name' => $name.'-replay'])->assertRedirect('/register');
            $this->assertDatabaseMissing('users', ['name' => $name.'-replay']);

            $this->get('/register/welcome')->assertOk()->assertHeader('X-Robots-Tag', 'noindex')
                ->assertSee('/user/createcharacter/'.$user->id, false);
            $this->get('/')->assertOk()->assertSee('Ersten Charakter erstellen')->assertDontSee('Mitspielen')
                ->assertSee('id="index-article"', false);
            $created = $this->post('/user/createcharacter/'.$user->id, ['name' => $name.'-figur']);
            $character = $user->characters()->where('name', $name.'-figur')->firstOrFail();
            $ready = '/user/character/'.$character->id.'/ready';
            $created->assertRedirect($ready);
            $this->get($ready)->assertOk()->assertHeader('X-Robots-Tag', 'noindex')
                ->assertSee($character->name.' ist bereit fürs Spiel.')
                ->assertSee('Ein eigenes Thema beginnen')
                ->assertSeeInOrder([
                    'Vorgeschlagene Spielorte fürs erste Thema',
                    'Grifftens Taverne',
                    config('onboarding.board_descriptions.89'),
                    'Marktschreier',
                    config('onboarding.board_descriptions.2'),
                ])
                ->assertDontSee('Herkunftsprovinz')->assertDontSee('Ausland')
                ->assertSee('Im Forum stöbern')
                ->assertDontSee('Offene Spiele')
                ->assertDontSee('In ein offenes Spiel einsteigen')
                ->assertDontSee('Derzeit ist kein offenes Spiel ausgeschrieben');
            config(['onboarding.open_thread_ids' => [2453, PHP_INT_MAX]]);
            $this->get($ready)->assertOk()->assertSee('In ein offenes Spiel einsteigen')
                ->assertSee('Offene Spiele')
                ->assertSee('/thread/view/2453', false)->assertDontSee('/thread/view/'.PHP_INT_MAX, false);
            Character::factory()->create(['name' => 'Aeltere Figur', 'user_id' => $user->id]);
            $topic = '/draft/topic/89?character='.$character->id;
            $ordinaryBoards = $this->get('/draft/topic')->assertOk()->viewData('boards')->pluck('id')->all();
            $this->get($topic)->assertOk()->assertDontSee('Vorgeschlagene Spielorte')->assertDontSee('Weitere Foren anzeigen')
                ->assertSeeInOrder(['htmx.min.js?v=', 'post-composer.js?v=', 'alpine.min.js?v='], false)
                ->assertSee('<option value="89" selected>Grifftens Taverne</option>', false)
                ->assertSee('>Marktschreier</option>', false)
                ->assertSee('>Arldroy</option>', false)
                ->assertViewHas('draft', fn ($draft) => $draft->character_id === $character->id && $draft->board_id === 89)
                ->assertViewHas('boards', fn ($boards) => $boards->pluck('id')->all() === $ordinaryBoards);
            $this->get('/')->assertOk()->assertSeeInOrder(['Abonnierte Themen', 'Alle Abonnements', 'Alle Entwürfe', 'Alle Konversationen'])
                ->assertDontSee('Ersten Charakter erstellen');
        } finally {
            if ($failedUserId !== null) {
                DB::table('group_user')->where('user_id', $failedUserId)->delete();
            }
            $user = User::where('email', $email)->first();
            if ($user) {
                DB::table('onlines')->where('user_id', $user->id)->delete();
                DB::table('group_user')->where('user_id', $user->id)->delete();
                DB::table('characters')->where('user_id', $user->id)->delete();
                $user->delete();
            }
            ValidEmail::where('email', $email)->delete();
        }
    }

    public function test_preview_headers_keep_public_pages_out_of_search(): void
    {
        $this->get('/register')->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
        $this->get('/robots.txt')->assertOk()->assertDontSee('Sitemap:');
    }
}
