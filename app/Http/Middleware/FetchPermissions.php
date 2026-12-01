<?php

namespace App\Http\Middleware;

use App\Services\PermissionService;
use Closure;
use Illuminate\Http\Request;

class FetchPermissions
{
    public function __construct(private PermissionService $permissions) {}

    public function handle(Request $request, Closure $next)
    {
        [$permissions, $permits] = $this->permissions->loadForUser(auth()->id());

        $request->attributes->set('userPermissions', $permissions);
        $request->attributes->set('userPermits', $permits);

        return $next($request);
    }
}
