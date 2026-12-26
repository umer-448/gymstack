<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePlatform
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->is_platform, 403, 'Platform admin only.');

        return $next($request);
    }
}
