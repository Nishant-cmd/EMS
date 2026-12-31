<?php

use Illuminate\Support\Facades\Route;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

it('returns consistent 404 and 405 JSON responses from global error handling', function () {
    getJson('/api/v1/non-existent-endpoint')->assertNotFound();

    postJson(route('api.v1.health'))
        ->assertStatus(405);
});

it('catches unhandled exceptions in GlobalErrorHandlingMiddleware and masks details when debug is off', function () {
    Route::prefix('api/v1')->middleware(['global.error'])->get('/test-boom', function (): never {
        throw new RuntimeException('Sensitive database detail');
    });

    config()->set('app.debug', false);

    getJson('/api/v1/test-boom')
        ->assertStatus(500)
        ->assertExactJson(['error' => 'Internal server error.']);

    config()->set('app.debug', true);

    getJson('/api/v1/test-boom')
        ->assertStatus(500)
        ->assertExactJson(['error' => 'Sensitive database detail']);
});
