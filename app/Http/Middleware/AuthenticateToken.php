<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Tymon\JWTAuth\Exceptions\JWTException;
use Tymon\JWTAuth\Exceptions\TokenExpiredException;
use Tymon\JWTAuth\Exceptions\TokenInvalidException;
use Tymon\JWTAuth\Facades\JWTAuth;

class AuthenticateToken
{
    /**
     * Verify the incoming JWT access token and attach the authenticated user to the request.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        try {
            $user = JWTAuth::parseToken()->authenticate();
        } catch (TokenExpiredException) {
            return response()->json(['error' => 'Token has expired.'], Response::HTTP_UNAUTHORIZED);
        } catch (TokenInvalidException) {
            return response()->json(['error' => 'Token is invalid.'], Response::HTTP_UNAUTHORIZED);
        } catch (JWTException) {
            return response()->json(['error' => 'Unauthenticated.'], Response::HTTP_UNAUTHORIZED);
        }

        if (! $user instanceof User) {
            return response()->json(['error' => 'Unauthenticated.'], Response::HTTP_UNAUTHORIZED);
        }

        $request->setUserResolver(static fn (): User => $user);
        auth('api')->setUser($user);

        return $next($request);
    }
}
