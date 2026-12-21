<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tymon\JWTAuth\Facades\JWTAuth;

use function Pest\Laravel\post;
use function Pest\Laravel\get;
use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->user = User::factory()->create([
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => Hash::make('password'),
    ]);
});

it('registers a new user and returns the user without a password', function () {
    $response = post(route('api.v1.register'), [
        'name' => 'New User',
        'email' => 'new@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertCreated();
    $response->assertJsonStructure([
        'user' => ['id', 'name', 'email'],
        'token',
    ]);

    expect($response->json('user.password'))->toBeNull();
    expect(User::where('email', 'new@example.com')->exists())->toBeTrue();
});

it('rejects registration with validation errors', function () {
    $response = post(route('api.v1.register'), []);

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors(['name', 'email', 'password']);
});

it('rejects registration with a duplicate email', function () {
    $response = post(route('api.v1.register'), [
        'name' => 'Duplicate',
        'email' => 'test@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors(['email']);
});

it('logs in a user and issues an access token and a refresh token', function () {
    $response = post(route('api.v1.login'), [
        'email' => 'test@example.com',
        'password' => 'password',
    ]);

    $response->assertOk();
    $response->assertJsonStructure([
        'user' => ['id', 'name', 'email'],
        'access_token',
        'refresh_token',
    ]);

    expect($response->json('user.password'))->toBeNull();
});

it('rejects login with invalid credentials', function () {
    $response = post(route('api.v1.login'), [
        'email' => 'test@example.com',
        'password' => 'wrong-password',
    ]);

    $response->assertUnauthorized();
});

it('rejects login with validation errors', function () {
    $response = post(route('api.v1.login'), []);

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors(['email', 'password']);
});

it('returns the authenticated user profile', function () {
    $token = JWTAuth::fromUser($this->user);

    $response = get(route('api.v1.me'))->withToken($token);

    $response->assertOk();
    $response->assertJson([
        'user' => [
            'id' => $this->user->id,
            'name' => $this->user->name,
            'email' => $this->user->email,
        ],
    ]);
});

it('rejects unauthenticated access to the user profile', function () {
    get(route('api.v1.me'))->assertUnauthorized();
});

it('refreshes an access token with a valid token', function () {
    $token = JWTAuth::fromUser($this->user);

    $response = post(route('api.v1.refresh'))->withToken($token);

    $response->assertOk();
    $response->assertJsonStructure(['access_token']);
});

it('rejects refreshing without a valid token', function () {
    post(route('api.v1.refresh'))->assertUnauthorized();
});

it('logs out and invalidates the current token', function () {
    $token = JWTAuth::fromUser($this->user);

    post(route('api.v1.logout'))->withToken($token)->assertOk();

    get(route('api.v1.me'))->withToken($token)->assertUnauthorized();
});

it('rejects logout without a valid token', function () {
    post(route('api.v1.logout'))->assertUnauthorized();
});
