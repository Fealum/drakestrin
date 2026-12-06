<?php

namespace App\Services\Notifications;

use App\Models\User;
use App\Models\User\WebPushSubscription;
use App\Repositories\Notifications\PushSubscriptionRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

class CurrentPushDevice
{
    private const COOKIE = 'drachenstein_push_device';

    public function __construct(private PushSubscriptionRepository $subscriptions) {}

    public function id(Request $request): ?string
    {
        $id = $request->cookie(self::COOKIE);

        return is_string($id) && Str::isUuid($id) ? $id : null;
    }

    public function remember(WebPushSubscription $device): void
    {
        Cookie::queue(Cookie::forever(self::COOKIE, $device->id, '/', null, true, true, false, 'lax')->withDomain(null));
    }

    public function endpointHash(User $user, string $id): ?string
    {
        return $this->subscriptions->ownedBy($user)->whereKey($id)->value('endpoint_hash');
    }

    public function revoke(Request $request, User $user): void
    {
        if ($id = $this->id($request)) {
            $this->subscriptions->ownedBy($user)->whereKey($id)->delete();
            $this->forget();
        }
    }

    public function revokeForAccountSwitch(Request $request, User $user): void
    {
        if ($id = $this->id($request)) {
            WebPushSubscription::query()->whereKey($id)->where('user_id', '<>', $user->id)->delete();
        }
    }

    public function forget(): void
    {
        // Match the host-only cookie even when the session uses a domain.
        Cookie::queue(Cookie::forget(self::COOKIE, '/')->withDomain(null)->withSecure());
    }
}
