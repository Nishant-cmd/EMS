<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Tymon\JWTAuth\Exceptions\JWTException;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * Authentication scaffolding for the Employee Management System API.
 *
 * Implements the stateless JWT authentication contract:
 * - register: hash password, create user record, return user without password
 * - login: validate credentials, issue JWT access token + refresh token
 * - refresh: issue a new access token from a valid token
 * - logout: revoke the current token
 * - me: return the current authenticated user profile
 *
 * Token lifetimes are configured in config/jwt.php (access: 15 minutes,
 * refresh: 7 days) per the project's authentication requirements.
 */
class AuthController extends Controller
{
    /**
     * Register a new user.
     */
    public function register(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8|confirmed',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
        ]);

        $token = JWTAuth::fromUser($user);

        return response()->json([
            'user' => $user->only(['id', 'name', 'email']),
            'token' => $token,
        ], 201);
    }

    /**
     * Authenticate a user and issue an access token and a refresh token.
     */
    public function login(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|string|email',
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $credentials = $request->only('email', 'password');

        if (! $token = JWTAuth::attempt($credentials)) {
            return response()->json(['error' => 'Invalid credentials.'], 401);
        }

        $user = JWTAuth::user();

        // The access token uses the configured `ttl` (config/jwt.php).
        $accessToken = $token;

        // The refresh token lives longer, per `refresh_ttl`.
        JWTAuth::factory()->setTTL((int) config('jwt.refresh_ttl'));
        $refreshToken = JWTAuth::fromUser($user);
        JWTAuth::factory()->setTTL((int) config('jwt.ttl'));

        return response()->json([
            'user' => $user->only(['id', 'name', 'email']),
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
        ]);
    }

    /**
     * Get the authenticated user profile.
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => JWTAuth::user()->only(['id', 'name', 'email']),
        ]);
    }

    /**
     * Refresh the access token.
     */
    public function refresh(Request $request): JsonResponse
    {
        try {
            $token = JWTAuth::parseToken()->refresh();
        } catch (JWTException $e) {
            return response()->json(['error' => 'Token could not be refreshed.'], 401);
        }

        return response()->json([
            'access_token' => $token,
        ]);
    }

    /**
     * Log the user out (invalidate the token).
     */
    public function logout(Request $request): JsonResponse
    {
        try {
            JWTAuth::parseToken()->invalidate();
        } catch (JWTException $e) {
            return response()->json(['error' => 'Failed to log out.'], 401);
        }

        return response()->json(['message' => 'Successfully logged out.']);
    }
}
