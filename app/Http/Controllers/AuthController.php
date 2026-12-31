<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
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
        $email = strtolower($request->string('email')->toString());

        $validator = Validator::make(array_merge($request->all(), ['email' => $email]), [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8|confirmed',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $user = User::create([
            'name' => $request->string('name')->toString(),
            'email' => $email,
            'password' => Hash::make($request->string('password')->toString()),
            'role' => UserRole::Employee,
        ]);

        $token = JWTAuth::fromUser($user);

        return response()->json([
            'user' => $this->serializeUser($user),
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

        $credentials = [
            'email' => strtolower($request->string('email')->toString()),
            'password' => $request->string('password')->toString(),
        ];
        $accessTtl = (int) config('jwt.ttl', 15);
        $refreshTtl = (int) config('jwt.refresh_ttl', 10080);

        JWTAuth::factory()->setTTL($accessTtl);

        if (! $accessToken = JWTAuth::attempt($credentials)) {
            return response()->json(['error' => 'Invalid credentials.'], 401);
        }

        $user = JWTAuth::user();

        if (! $user instanceof User) {
            return response()->json(['error' => 'Invalid credentials.'], 401);
        }

        try {
            JWTAuth::factory()->setTTL($refreshTtl);
            $refreshToken = JWTAuth::fromUser($user);
        } finally {
            JWTAuth::factory()->setTTL($accessTtl);
        }

        return response()->json([
            'user' => $this->serializeUser($user),
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
        ]);
    }

    /**
     * Get the authenticated user profile.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return response()->json(['error' => 'Unauthenticated.'], 401);
        }

        return response()->json([
            'user' => $this->serializeUser($user),
        ]);
    }

    /**
     * Refresh the access token.
     */
    public function refresh(Request $request): JsonResponse
    {
        $accessTtl = (int) config('jwt.ttl', 15);

        try {
            JWTAuth::factory()->setTTL($accessTtl);

            $refreshToken = $request->input('refresh_token');
            if (is_string($refreshToken) && $refreshToken !== '') {
                $token = JWTAuth::setToken($refreshToken)->refresh();
            } else {
                $token = JWTAuth::parseToken()->refresh();
            }
        } catch (JWTException) {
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
            auth('api')->logout();
        } catch (JWTException) {
            return response()->json(['error' => 'Failed to log out.'], 401);
        }

        return response()->json(['message' => 'Successfully logged out.']);
    }

    /**
     * Format user profile data without exposing sensitive fields.
     *
     * @return array{id: int, name: string, email: string, role: string}
     */
    private function serializeUser(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->value,
        ];
    }
}
