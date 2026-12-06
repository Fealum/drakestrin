<?php

namespace App\Http\Middleware;

use App\Services\Board\ThreadNotificationMailer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class ProcessThreadNotifications
{
    public function __construct(private ThreadNotificationMailer $mailer) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Catch-up runs on ordinary page visits.
        if ($request->isMethod('post') && $request->routeIs('draft.*')) {
            return $next($request);
        }

        try {
            if (Cache::add('forum:notification-request-processing', true, 60)) {
                $this->mailer->processPending();
            }
        } catch (Throwable $exception) {
            report($exception);
        }

        return $next($request);
    }
}
