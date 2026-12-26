<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureGymLicense
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && ! $user->is_platform) {
            $user->loadMissing('gym');
            if (! $user->gym || $user->gym->licenseExpired()) {
                return response()->json([
                    'message' => 'This gym license is expired or the gym is inactive.',
                ], 403);
            }
        }

        return $next($request);
    }
}
