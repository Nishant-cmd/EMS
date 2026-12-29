<?php

use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tymon\JWTAuth\Facades\JWTAuth;

use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\assertSoftDeleted;
use function Pest\Laravel\get;
use function Pest\Laravel\withToken;

beforeEach(function () {
    $this->user = User::factory()->admin()->create([
        'password' => Hash::make('password'),
    ]);
    $this->token = JWTAuth::fromUser($this->user);
});

it('requires authentication for employee endpoints', function () {
    get(route('api.v1.employees.index'))->assertUnauthorized();
});

it('creates an employee with valid data and trims whitespace via input middleware', function () {
    $response = withToken($this->token)->postJson(route('api.v1.employees.store'), [
        'employee_code' => '  EMP-1001  ',
        'first_name' => '  Alice  ',
        'last_name' => '  Smith  ',
        'email' => 'alice.smith@example.com',
        'phone' => '+1-555-0100',
        'department' => 'Engineering',
        'designation' => 'Senior Engineer',
        'hire_date' => '2025-01-15',
        'salary' => 95000.50,
    ]);

    $response->assertCreated();
    $response->assertJsonPath('data.employee_code', 'EMP-1001');
    $response->assertJsonPath('data.first_name', 'Alice');
    $response->assertJsonPath('data.last_name', 'Smith');
    $response->assertJsonPath('data.status', EmployeeStatus::Active->value);

    expect(Employee::where('employee_code', 'EMP-1001')->exists())->toBeTrue();
});

it('validates required and unique fields when creating an employee', function () {
    Employee::factory()->create([
        'employee_code' => 'EMP-DUP',
        'email' => 'dup@example.com',
    ]);

    $response = withToken($this->token)->postJson(route('api.v1.employees.store'), [
        'employee_code' => 'EMP-DUP',
        'email' => 'dup@example.com',
    ]);

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors([
        'employee_code',
        'first_name',
        'last_name',
        'email',
        'department',
        'designation',
    ]);
});

it('lists employees with pagination, search, and filters by department, designation, and status', function () {
    Employee::factory()->count(4)->create([
        'department' => 'Engineering',
        'designation' => 'Software Engineer',
        'status' => EmployeeStatus::Active,
    ]);

    Employee::factory()->create([
        'employee_code' => 'EMP-SEARCH',
        'first_name' => 'Zelda',
        'last_name' => 'Hyrule',
        'email' => 'zelda@example.com',
        'department' => 'Engineering',
        'designation' => 'Staff Engineer',
        'status' => EmployeeStatus::OnLeave,
    ]);

    Employee::factory()->create([
        'department' => 'HR',
        'designation' => 'HR Manager',
        'status' => EmployeeStatus::Active,
    ]);

    $paginated = withToken($this->token)->getJson(route('api.v1.employees.index', ['per_page' => 2]));
    $paginated->assertOk();
    $paginated->assertJsonCount(2, 'data');
    $paginated->assertJsonPath('meta.per_page', 2);
    $paginated->assertJsonPath('meta.total', 6);

    $searched = withToken($this->token)->getJson(route('api.v1.employees.index', ['search' => 'zelda']));
    $searched->assertOk();
    $searched->assertJsonCount(1, 'data');
    $searched->assertJsonPath('data.0.employee_code', 'EMP-SEARCH');

    $filtered = withToken($this->token)->getJson(route('api.v1.employees.index', [
        'department' => 'Engineering',
        'designation' => 'Staff Engineer',
        'status' => EmployeeStatus::OnLeave->value,
    ]));
    $filtered->assertOk();
    $filtered->assertJsonCount(1, 'data');
    $filtered->assertJsonPath('data.0.employee_code', 'EMP-SEARCH');
});

it('retrieves a single employee and returns 404 for missing employee', function () {
    $employee = Employee::factory()->create();

    withToken($this->token)
        ->getJson(route('api.v1.employees.show', $employee))
        ->assertOk()
        ->assertJsonPath('data.id', $employee->id)
        ->assertJsonPath('data.email', $employee->email);

    withToken($this->token)
        ->getJson(route('api.v1.employees.show', 999999))
        ->assertNotFound();
});

it('updates employee fields with validation', function () {
    $employee = Employee::factory()->create([
        'department' => 'Engineering',
        'designation' => 'Software Engineer',
    ]);

    $response = withToken($this->token)->patchJson(route('api.v1.employees.update', $employee), [
        'department' => 'Platform',
        'designation' => 'Principal Engineer',
        'salary' => 140000,
    ]);

    $response->assertOk();
    $response->assertJsonPath('data.department', 'Platform');
    $response->assertJsonPath('data.designation', 'Principal Engineer');
    $response->assertJsonPath('data.salary', '140000.00');
});

it('deactivates and reactivates an employee via soft delete', function () {
    $employee = Employee::factory()->create([
        'status' => EmployeeStatus::Active,
    ]);

    $deactivateResponse = withToken($this->token)
        ->patchJson(route('api.v1.employees.deactivate', $employee));

    $deactivateResponse->assertOk();
    $deactivateResponse->assertJsonPath('data.status', EmployeeStatus::Inactive->value);
    assertSoftDeleted('employees', ['id' => $employee->id]);

    withToken($this->token)
        ->getJson(route('api.v1.employees.show', $employee->id))
        ->assertNotFound();

    withToken($this->token)
        ->getJson(route('api.v1.employees.index', ['status' => EmployeeStatus::Inactive->value]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $employee->id);

    $reactivateResponse = withToken($this->token)
        ->patchJson(route('api.v1.employees.reactivate', $employee->id));

    $reactivateResponse->assertOk();
    $reactivateResponse->assertJsonPath('data.status', EmployeeStatus::Active->value);
    $reactivateResponse->assertJsonPath('data.deleted_at', null);

    withToken($this->token)
        ->getJson(route('api.v1.employees.show', $employee->id))
        ->assertOk();
});

it('permanently deletes an employee', function () {
    $employee = Employee::factory()->create();

    withToken($this->token)
        ->deleteJson(route('api.v1.employees.destroy', $employee))
        ->assertOk()
        ->assertJson(['message' => 'Employee deleted.']);

    assertDatabaseMissing('employees', ['id' => $employee->id]);
});

it('rejects malformed json, null bytes, and invalid pagination in input validation middleware', function () {
    withToken($this->token)
        ->call('POST', route('api.v1.employees.store'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->token,
        ], '{"first_name": "Broken"')
        ->assertBadRequest()
        ->assertJson(['message' => 'Malformed JSON payload.']);

    withToken($this->token)
        ->postJson(route('api.v1.employees.store'), [
            'first_name' => "Bad\0Name",
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['input']);

    withToken($this->token)
        ->getJson(route('api.v1.employees.index', ['per_page' => 500]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['per_page']);
});
