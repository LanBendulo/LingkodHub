<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Allows the request only if the logged-in user has one of the given roles.
 * Usage: ->middleware('role:admin') or ->middleware('role:provider,admin').
 * Must run after auth:sanctum.
 */
class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ! in_array($user->role, $roles, true)) {
            return response()->json(['message' => 'You do not have access to this page.'], 403);
        }

        return $next($request);
    }
}
