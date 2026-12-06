<?php

namespace App\Jobs;

use App\Models\Board\ThreadSubscription;
use App\Models\User\WebPushSubscription;
use App\Services\Notifications\PushLinks;
use App\Services\Notifications\PushTargets;
use App\Services\Notifications\WebPushConfiguration;
use App\Services\Notifications\WebPushTransport;
use App\Support\PushKind;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

class SendWebPush implements ShouldQueue
{
    use Queueable;

    public const QUEUE = 'web-push';

    private const RETRY_DELAYS = [30, 120, 600, 1800];

    public int $tries = 5;

    public int $timeout = 20;

    public function __construct(
        public readonly PushKind $kind,
        public readonly int $contentId,
        public readonly string $deviceId,
        public readonly int $expiresAt,
        public readonly ?int $threadSubscriptionId = null,
    ) {
        $this->beforeCommit();
    }

    public function handle(WebPushTransport $transport, PushTargets $targets, PushLinks $links): void
    {
        if (! WebPushConfiguration::enabled() || $this->expiresAt <= now()->timestamp) {
            return;
        }

        $device = WebPushSubscription::query()->with('user')->find($this->deviceId);
        if (! $device?->user || ! WebPushConfiguration::allowsUser($device->user_id) || ! $this->enabledOn($device)) {
            return;
        }

        $target = $targets->resolve($this->kind, $this->contentId, $device->user);
        if (! $target?->unread) {
            return;
        }

        if ($this->kind === PushKind::ThreadReply && ! ThreadSubscription::query()
            ->whereKey($this->threadSubscriptionId)
            ->where('user_id', $device->user_id)->where('thread_id', $target->groupId)->exists()) {
            return;
        }

        $ttl = $this->expiresAt - now()->timestamp;
        if ($ttl <= 0) {
            return;
        }

        $tag = substr(hash_hmac('sha256', "$device->user_id:{$this->kind->value}:$target->groupId", config('app.key')), 0, 32);
        try {
            $response = $transport->send($device, [
                'title' => 'Drachenstein',
                'body' => $this->kind->body(),
                'path' => $links->url($this->kind, $this->contentId, $device->user_id),
                'tag' => $tag,
            ], $tag, $ttl);
        } catch (RuntimeException) {
            $this->fail(new RuntimeException('Web Push transport could not prepare the notification.'));

            return;
        }

        $status = $response?->getStatusCode();
        if ($status >= 200 && $status < 300) {
            return;
        }

        if (in_array($status, [404, 410], true)) {
            WebPushSubscription::query()->whereKey($device->id)
                ->where('auth_token', $device->getRawOriginal('auth_token'))->delete();

            return;
        }

        $delay = self::RETRY_DELAYS[$this->attempts() - 1] ?? null;
        if ($delay !== null && ($status === null || $status === 429 || $status >= 500)) {
            $delay = max($delay, $this->retryAfter($response?->getHeaderLine('Retry-After') ?? ''));
            if (now()->timestamp + $delay < $this->expiresAt) {
                $this->release($delay);

                return;
            }
        }

        $this->fail(new RuntimeException('Web Push delivery failed ('.($status ?? 'network').').'));
    }

    private function enabledOn(WebPushSubscription $device): bool
    {
        return match ($this->kind) {
            PushKind::ThreadReply => $device->thread_replies,
            PushKind::PrivateMessage => $device->private_messages,
        };
    }

    private function retryAfter(string $value): int
    {
        if ($value === '') {
            return 0;
        }

        return ctype_digit($value) ? (int) $value : max(0, strtotime($value) - now()->timestamp);
    }
}
