<?php

namespace App\Http\Middleware;

use App\Support\Seo;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SearchIndexing
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $filter = (string) $request->route('filter');

        if (! Seo::indexingEnabled()
            || $request->routeIs('register.*', 'log.*', 'conversation*', 'draft.*', 'notifications.*', 'subscriptions.*', 'forum.settings',
                'subscription.*', 'user', 'user.view', 'user.viewall', 'user.edit', 'user.create_*', 'user.edit_*', 'user.delete_*')
            || ($request->routeIs('board.filter') && $filter !== '' && ! ctype_digit($filter))
            || $request->routeIs('board.permissions', 'thread.subscribers', 'post.ip',
                'library.book.create', 'library.create', 'library.edit', 'library.delete')) {
            $response->headers->set('X-Robots-Tag', 'noindex');
        }

        return $response;
    }
}
