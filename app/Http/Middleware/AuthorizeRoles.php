<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthorizeRoles
{
    /**
     * Restrict route access to users holding one of the permitted roles.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return response()->json(['error' => 'Unauthenticated.'], Response::HTTP_UNAUTHORIZED);
        }

        if ($roles === [] || ! $user->hasRole(...$roles)) {
            return response()->json([
                'error' => 'Forbidden. Insufficient role permissions.',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
