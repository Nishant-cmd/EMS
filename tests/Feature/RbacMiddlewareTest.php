<?php

use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\User;
use Tymon\JWTAuth\Facades\JWTAuth;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withToken;

it('assigns EMPLOYEE role by default on registration and includes role in JWT claims', function () {
    $response = postJson(route('api.v1.register'), [
        'name' => 'Regular Employee',
        'email' => 'employee.reg@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertCreated();
    $response->assertJsonPath('user.role', UserRole::Employee->value);

    $payload = JWTAuth::setToken($response->json('token'))->getPayload();
    expect($payload->get('role'))->toBe(UserRole::Employee->value);
});

it('rejects requests with missing or invalid JWT in authenticateToken middleware', function () {
    getJson(route('api.v1.me'))->assertUnauthorized();

    withToken('invalid.jwt.token')
        ->getJson(route('api.v1.me'))
        ->assertUnauthorized();
});

it('restricts EMPLOYEE role from mutating, deactivating, reactivating, or deleting employees', function () {
    $employeeUser = User::factory()->employee()->create();
    $token = JWTAuth::fromUser($employeeUser);
    $employee = Employee::factory()->create();

    withToken($token)->getJson(route('api.v1.me'))->assertOk();
    withToken($token)->getJson(route('api.v1.employees.index'))->assertOk();
    withToken($token)->getJson(route('api.v1.employees.show', $employee))->assertOk();

    withToken($token)->postJson(route('api.v1.employees.store'), [
        'employee_code' => 'EMP-9001',
        'first_name' => 'Blocked',
        'last_name' => 'User',
        'email' => 'blocked@example.com',
        'department' => 'Engineering',
        'designation' => 'Engineer',
    ])->assertForbidden();

    withToken($token)->patchJson(route('api.v1.employees.update', $employee), [
        'department' => 'Sales',
    ])->assertForbidden();

    withToken($token)->patchJson(route('api.v1.employees.deactivate', $employee))->assertForbidden();
    withToken($token)->patchJson(route('api.v1.employees.reactivate', $employee))->assertForbidden();
    withToken($token)->deleteJson(route('api.v1.employees.destroy', $employee))->assertForbidden();
});

it('allows HR role to create, update, deactivate, and reactivate employees, but forbids permanent delete', function () {
    $hrUser = User::factory()->hr()->create();
    $token = JWTAuth::fromUser($hrUser);

    $createResponse = withToken($token)->postJson(route('api.v1.employees.store'), [
        'employee_code' => 'EMP-9002',
        'first_name' => 'HR',
        'last_name' => 'Managed',
        'email' => 'hrmanaged@example.com',
        'department' => 'HR',
        'designation' => 'Specialist',
    ]);
    $createResponse->assertCreated();
    $employeeId = $createResponse->json('data.id');

    withToken($token)->patchJson(route('api.v1.employees.update', $employeeId), [
        'designation' => 'Senior Specialist',
    ])->assertOk();

    withToken($token)->patchJson(route('api.v1.employees.deactivate', $employeeId))->assertOk();
    withToken($token)->patchJson(route('api.v1.employees.reactivate', $employeeId))->assertOk();
    withToken($token)->deleteJson(route('api.v1.employees.destroy', $employeeId))->assertForbidden();
});

it('allows ADMIN role full access including permanent employee deletion', function () {
    $adminUser = User::factory()->admin()->create();
    $token = JWTAuth::fromUser($adminUser);
    $employee = Employee::factory()->create();

    withToken($token)->patchJson(route('api.v1.employees.deactivate', $employee))->assertOk();
    withToken($token)->patchJson(route('api.v1.employees.reactivate', $employee->id))->assertOk();
    withToken($token)->deleteJson(route('api.v1.employees.destroy', $employee->id))->assertOk();
});
