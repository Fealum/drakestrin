<?php

namespace App\Http\Controllers;

use App\Http\Requests\User\RequestRegistrationEmail;
use App\Mail\EmailValidation;
use App\Models\Access\Group;
use App\Models\Board\Post;
use App\Models\User;
use App\Models\User\ValidEmail;
use App\Support\ThreadEmailFrequency;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class RegisterController extends Controller
{
    private const PENDING_EMAIL = 'registration.pending_email';

    public function start(Request $request): View
    {
        return view('register.start', ['pendingEmail' => $request->session()->get(self::PENDING_EMAIL)]);
    }

    public function validation(RequestRegistrationEmail $request): RedirectResponse
    {
        $email = $request->validated('email');
        $request->session()->put(self::PENDING_EMAIL, $email);

        return $this->requestConfirmation($email);
    }

    public function checkEmail(Request $request): RedirectResponse|View
    {
        $email = $request->session()->get(self::PENDING_EMAIL);

        return $email ? view('register.validation', ['email' => $email]) : to_route('register');
    }

    public function resend(Request $request): RedirectResponse
    {
        $email = $request->session()->get(self::PENDING_EMAIL);

        return $email ? $this->requestConfirmation($email, resend: true) : to_route('register');
    }

    public function registration(Request $request, string $email, string $key): RedirectResponse|View
    {
        $validEmail = ValidEmail::query()->unexpired()->where('email', $email)->first();

        if (! $validEmail) {
            $this->flashMessage('error', 'register.email_not_in_system');

            return redirect()->route('register');
        }

        if (! hash_equals($this->makeKey($validEmail), $key)) {
            $this->flashMessage('error', 'register.invalid_key', ['email' => $email]);

            return redirect()->route('register');
        }

        if ($request->isMethod('post')) {
            $validated = $request->validate(
                [
                    'name' => ['bail', 'required', 'string', 'max:85', 'unique:'.User::class],
                    'password' => ['bail', 'required', 'string', 'confirmed'],
                    'terms' => 'accepted',
                ],
                [
                    'name.required' => 'Bitte gib einen Nutzernamen ein.',
                    'name.max' => 'Der Nutzername darf höchstens 85 Zeichen lang sein.',
                    'name.unique' => 'Dieser Nutzername wird bereits für ein Nutzerkonto verwendet.',
                    'password.required' => 'Bitte gib ein Passwort ein.',
                    'password.confirmed' => 'Die beiden eingegebenen Passwörter stimmen nicht überein.',
                    'terms.accepted' => 'Um die Registrierung abzuschließen, musst Du den Nutzungsbedingungen zustimmen.',
                ],
            );

            $newUser = $this->createAccount($validEmail, $key, $validated['name'], Hash::make($validated['password']));
            if (! $newUser) {
                $this->flashMessage('error', 'register.email_not_in_system');

                return to_route('register');
            }

            Auth::login($newUser, true);

            $request->session()->forget(self::PENDING_EMAIL);

            return redirect()->route('register.welcome');
        }

        return view('register.registration', [
            'email' => $validEmail->email,
            'key' => $key,
        ]);
    }

    public function welcome(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if (! $user) {
            return to_route('register');
        }

        return view('register.welcome', [
            'canCreateCharacter' => $this->permissionService->allowsOwn('createcharacter', $user, $user->id, $user),
        ]);
    }

    private function createAccount(ValidEmail $validEmail, string $key, string $name, string $passwordHash): ?User
    {
        return DB::transaction(function () use ($validEmail, $key, $name, $passwordHash): ?User {
            $pending = ValidEmail::query()->unexpired()->lockForUpdate()->find($validEmail->id);
            if (! $pending || ! hash_equals($this->makeKey($pending), $key) || User::query()->where('email', $pending->email)->exists()) {
                return null;
            }

            $now = now();
            $user = User::create([
                'name' => $name,
                'email' => $pending->email,
                'password' => $passwordHash,
                'usertext' => '',
                'regdate' => $now,
                'lastvisit' => $now,
                'lastactivity' => $now,
            ]);

            $user->preference()->create([
                'auto_subscribe' => true,
                'default_email_frequency' => $user->receiveemails
                    ? ThreadEmailFrequency::ONCE_UNTIL_READ
                    : ThreadEmailFrequency::NONE,
                'read_tracking_started_at' => $now->timestamp,
                'read_tracking_started_post_id' => Post::query()->max('id') ?: 0,
                'last_daily_digest_at' => $now->timestamp,
                'last_weekly_digest_at' => $now->timestamp,
            ]);

            $user->groups()->attach(Group::findOrFail(1));
            $pending->delete();

            return $user;
        }, 3);
    }

    private function makeKey(ValidEmail $email): string
    {
        $appKey = config('app.key');

        return md5($appKey.$email->email.$appKey.$email->valid_until->timestamp.$appKey);
    }

    private function requestConfirmation(string $email, bool $resend = false): RedirectResponse
    {
        $key = 'registration-email:'.hash('sha256', mb_strtolower($email));
        $redirect = to_route('register.check_email');
        $lock = Cache::lock($key.':sending', 30);
        if (! $lock->get()) {
            return $redirect->with('status', 'Die Anfrage wird bereits bearbeitet.');
        }

        try {
            $accepted = RateLimiter::attempt($key, 3, function () use ($email): void {
                if (User::query()->where('email', $email)->exists()) {
                    return;
                }

                ValidEmail::query()->where('valid_until', '<=', now()->timestamp)->delete();
                $pending = ValidEmail::query()->unexpired()->firstOrCreate(
                    ['email' => $email],
                    ['valid_until' => now()->addMinutes(config('auth.valid_email_timeout'))],
                );

                Mail::to($pending->email)->send(new EmailValidation($pending->email, $this->makeKey($pending)));
            }, 600);

            if (! $accepted) {
                return $redirect->with('status', 'Bitte warte ein paar Minuten, bevor Du einen weiteren Link anforderst.');
            }

            return $resend
                ? $redirect->with('status', 'Wenn für diese Adresse eine Registrierung möglich ist, haben wir den Link erneut gesendet.')
                : $redirect;
        } catch (TransportExceptionInterface $exception) {
            report($exception);

            return $redirect->withErrors(['email' => 'Die E-Mail konnte gerade nicht versendet werden. Bitte versuche es erneut.']);
        } finally {
            $lock->release();
        }
    }
}
