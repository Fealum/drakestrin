<?php

namespace App\Http\Controllers;

use App\Services\Notifications\PushLinks;
use App\Services\Notifications\PushTargets;
use App\Services\Notifications\UnreadStatus;
use App\Support\PushKind;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationController
{
    public function status(Request $request, UnreadStatus $unread): JsonResponse
    {
        return response()->json($unread->forUser($request->user()), headers: ['Cache-Control' => 'private, no-store']);
    }

    public function open(Request $request, string $token, PushLinks $links, PushTargets $targets): RedirectResponse
    {
        $link = $links->decode($token);
        $kind = $link ? PushKind::tryFrom($link['kind']) : null;

        if (! $kind) {
            $response = to_route('notifications.settings');
        } elseif (! $request->user()) {
            if ($link['expires'] >= now()->timestamp) {
                $request->session()->put(PushLinks::LOGIN_TOKEN, $token);
            }

            $response = to_route('index');
        } elseif ($link['recipient'] !== $request->user()->id) {
            $response = to_route('notifications.settings');
        } else {
            $target = $link['expires'] >= now()->timestamp
                ? $targets->resolve($kind, $link['content'], $request->user())
                : null;
            $response = $target ? to_route($target->route, $target->routeId) : to_route($kind->fallbackRoute());
        }

        return $response->withHeaders(['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer']);
    }
}
