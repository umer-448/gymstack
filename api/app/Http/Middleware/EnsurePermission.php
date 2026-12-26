<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();
        $user?->loadMissing('role.permissions');
        abort_unless($user && $user->allows($permission), 403, 'You do not have permission for this.');

        return $next($request);
    }
}
