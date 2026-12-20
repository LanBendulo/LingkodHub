<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks a few actions until the user confirmed their email (booking, sending messages, applying as a provider).
 * Everything else, like looking around or editing the profile, works before that.
 */
class EnsureEmailIsConfirmed
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && ! $user->hasVerifiedEmail()) {
            return response()->json([
                'message' => "Please confirm your email first. We sent a link to {$user->email}. "
                    .'You can send a new one from the yellow bar at the top of the page.',
                'code' => 'email-unverified',
            ], 403);
        }

        return $next($request);
    }
}
