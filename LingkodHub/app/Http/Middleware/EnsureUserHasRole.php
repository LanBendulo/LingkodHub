<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Allows the request only if the logged-in user has one of the given sides (User::hasSide): 'resident', 'provider'
 * or 'admin'. An account with both a resident and a provider side passes 'role:resident' and 'role:provider'.
 * Usage: ->middleware('role:admin') or ->middleware('role:resident,provider').
 * Must run after auth:sanctum.
 */
class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ! collect($roles)->contains(fn (string $side) => $user->hasSide($side))) {
            return response()->json(['message' => 'You do not have access to this page.'], 403);
        }

        return $next($request);
    }
}
