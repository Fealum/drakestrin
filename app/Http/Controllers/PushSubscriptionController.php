<?php

namespace App\Http\Controllers;

use App\Http\Requests\Notifications\RegisterPushSubscriptionRequest;
use App\Http\Requests\Notifications\UpdatePushPreferencesRequest;
use App\Repositories\Notifications\PushSubscriptionRepository;
use App\Services\Notifications\CurrentPushDevice;
use App\Services\Notifications\WebPushConfiguration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PushSubscriptionController
{
    public function __construct(
        private PushSubscriptionRepository $subscriptions,
        private CurrentPushDevice $current,
    ) {}

    public function index(Request $request): Response
    {
        return response()->view('notification-settings.index', [
            'enabled' => WebPushConfiguration::enabled() && WebPushConfiguration::allowsUser($request->user()->id),
            'devices' => $this->subscriptions->ownedBy($request->user())->latest()->get(),
            'currentId' => $this->current->id($request),
        ], headers: ['Cache-Control' => 'private, no-store']);
    }

    public function store(RegisterPushSubscriptionRequest $request): JsonResponse
    {
        abort_unless(WebPushConfiguration::enabled(), 503);
        abort_unless(WebPushConfiguration::allowsUser($request->user()->id), 403);

        $device = $this->subscriptions->register($request->user(), $this->current->id($request), $request->toData());
        $this->current->remember($device);

        return response()->json(['id' => $device->id], headers: ['Cache-Control' => 'private, no-store']);
    }

    public function update(UpdatePushPreferencesRequest $request, string $device): RedirectResponse
    {
        $this->subscriptions->ownedBy($request->user())->findOrFail($device)->update($request->toData()->attributes());

        return to_route('notifications.settings')->with('status', 'Die Einstellungen wurden gespeichert.');
    }

    public function destroy(Request $request, string $device): Response|RedirectResponse
    {
        $this->subscriptions->ownedBy($request->user())->whereKey($device)->delete();
        if ($this->current->id($request) === $device) {
            $this->current->forget();
        }

        return $request->expectsJson()
            ? response()->noContent()
            : to_route('notifications.settings')->with('status', 'Das Gerät wurde entfernt.');
    }
}
