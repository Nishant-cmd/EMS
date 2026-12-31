<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tymon\JWTAuth\Facades\JWTAuth;

use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\withToken;

beforeEach(function () {
    $this->user = User::factory()->create([
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => Hash::make('password'),
    ]);
});

it('registers a new user, hashes the password with bcrypt, and returns user without password', function () {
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

    $createdUser = User::where('email', 'new@example.com')->first();
    expect($createdUser)->not->toBeNull();
    expect($createdUser->password)->not->toBe('password123');
    expect(Hash::check('password123', $createdUser->password))->toBeTrue();
    expect(password_get_info($createdUser->password)['algoName'])->toBe('bcrypt');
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

it('logs in a user and issues 15-minute access token and 7-day refresh token', function () {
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

    $accessPayload = JWTAuth::setToken($response->json('access_token'))->getPayload();
    $refreshPayload = JWTAuth::setToken($response->json('refresh_token'))->getPayload();

    expect($accessPayload->get('exp') - $accessPayload->get('iat'))->toBe(15 * 60);
    expect($refreshPayload->get('exp') - $refreshPayload->get('iat'))->toBe(7 * 24 * 60 * 60);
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

    $response = withToken($token)->get(route('api.v1.me'));

    $response->assertOk();
    $response->assertJson([
        'user' => [
            'id' => $this->user->id,
            'name' => $this->user->name,
            'email' => $this->user->email,
        ],
    ]);
    expect($response->json('user.password'))->toBeNull();
});

it('rejects unauthenticated access to the user profile', function () {
    get(route('api.v1.me'))->assertUnauthorized();
});

it('refreshes an access token with a valid bearer token', function () {
    $token = JWTAuth::fromUser($this->user);

    $response = withToken($token)->post(route('api.v1.refresh'));

    $response->assertOk();
    $response->assertJsonStructure(['access_token']);
});

it('refreshes an access token using refresh_token in request body', function () {
    $loginResponse = post(route('api.v1.login'), [
        'email' => 'test@example.com',
        'password' => 'password',
    ]);

    $refreshToken = $loginResponse->json('refresh_token');

    $response = post(route('api.v1.refresh'), [
        'refresh_token' => $refreshToken,
    ]);

    $response->assertOk();
    $response->assertJsonStructure(['access_token']);

    $newPayload = JWTAuth::setToken($response->json('access_token'))->getPayload();
    expect($newPayload->get('exp') - $newPayload->get('iat'))->toBe(15 * 60);
});

it('rejects refreshing without a valid token', function () {
    post(route('api.v1.refresh'))->assertUnauthorized();
});

it('logs out and invalidates the current token', function () {
    $token = JWTAuth::fromUser($this->user);

    withToken($token)->post(route('api.v1.logout'))->assertOk();

    withToken($token)->get(route('api.v1.me'))->assertUnauthorized();
});

it('rejects logout without a valid token', function () {
    post(route('api.v1.logout'))->assertUnauthorized();
});

it('rejects expired JWT access tokens with 401', function () {
    $loginResponse = post(route('api.v1.login'), [
        'email' => 'test@example.com',
        'password' => 'password',
    ])->assertOk();

    $accessToken = $loginResponse->json('access_token');

    $this->travel(16)->minutes();

    withToken($accessToken)
        ->get(route('api.v1.me'))
        ->assertUnauthorized()
        ->assertJson(['error' => 'Token has expired.']);
});

it('refreshes using refresh_token body even when an expired bearer token is present', function () {
    $loginResponse = post(route('api.v1.login'), [
        'email' => 'test@example.com',
        'password' => 'password',
    ])->assertOk();

    $expiredAccessToken = $loginResponse->json('access_token');
    $refreshToken = $loginResponse->json('refresh_token');

    $this->travel(16)->minutes();

    withToken($expiredAccessToken)
        ->postJson(route('api.v1.refresh'), [
            'refresh_token' => $refreshToken,
        ])
        ->assertOk()
        ->assertJsonStructure(['access_token']);
});

it('normalizes email case during registration and login', function () {
    post(route('api.v1.register'), [
        'name' => 'Case User',
        'email' => 'Case.User@Example.COM',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertCreated();

    post(route('api.v1.login'), [
        'email' => 'case.user@example.com',
        'password' => 'password123',
    ])->assertOk();
});
