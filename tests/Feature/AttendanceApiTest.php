<?php

use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Carbon;
use Tymon\JWTAuth\Facades\JWTAuth;

use function Pest\Laravel\getJson;
use function Pest\Laravel\withToken;

beforeEach(function () {
    $this->adminUser = User::factory()->admin()->create();
    $this->adminToken = JWTAuth::fromUser($this->adminUser);

    $this->employeeUser = User::factory()->employee()->create();
    $this->employeeToken = JWTAuth::fromUser($this->employeeUser);

    $this->employee = Employee::factory()->create();
});

it('requires authentication for attendance endpoints', function () {
    getJson(route('api.v1.attendances.index'))->assertUnauthorized();
});

it('clocks in an employee, records IP and device info, and prevents duplicate clock-in on the same day', function () {
    Carbon::setTestNow(Carbon::parse('2027-01-05 09:00:00'));
    $token = JWTAuth::fromUser($this->employeeUser);

    $response = withToken($token)
        ->postJson(route('api.v1.attendances.clock-in'), [
            'employee_id' => $this->employee->id,
            'device_info' => 'MacBook Pro / Chrome 130',
        ]);

    $response->assertCreated();
    $response->assertJsonPath('data.employee_id', $this->employee->id);
    $response->assertJsonPath('data.date', '2027-01-05');
    $response->assertJsonPath('data.status', AttendanceStatus::Present->value);
    $response->assertJsonPath('data.device_info', 'MacBook Pro / Chrome 130');
    expect($response->json('data.ip_address'))->not->toBeNull();

    withToken($token)
        ->postJson(route('api.v1.attendances.clock-in'), [
            'employee_id' => $this->employee->id,
        ])
        ->assertStatus(409)
        ->assertJson(['error' => 'Employee has already clocked in today.']);

    Carbon::setTestNow();
});

it('marks clock-in after 09:15 as late', function () {
    Carbon::setTestNow(Carbon::parse('2027-01-06 09:30:00'));
    $token = JWTAuth::fromUser($this->employeeUser);

    $response = withToken($token)
        ->postJson(route('api.v1.attendances.clock-in'), [
            'employee_id' => $this->employee->id,
        ]);

    $response->assertCreated();
    $response->assertJsonPath('data.status', AttendanceStatus::Late->value);

    Carbon::setTestNow();
});

it('clocks out an employee and computes total hours', function () {
    Carbon::setTestNow(Carbon::parse('2027-01-07 09:00:00'));
    $token = JWTAuth::fromUser($this->employeeUser);

    withToken($token)
        ->postJson(route('api.v1.attendances.clock-in'), [
            'employee_id' => $this->employee->id,
        ])
        ->assertCreated();

    Carbon::setTestNow(Carbon::parse('2027-01-07 17:30:00'));
    $clockOutToken = JWTAuth::fromUser($this->employeeUser);

    $clockOutResponse = withToken($clockOutToken)
        ->postJson(route('api.v1.attendances.clock-out'), [
            'employee_id' => $this->employee->id,
        ]);

    $clockOutResponse->assertOk();
    $clockOutResponse->assertJsonPath('data.total_hours', '8.50');

    withToken($clockOutToken)
        ->postJson(route('api.v1.attendances.clock-out'), [
            'employee_id' => $this->employee->id,
        ])
        ->assertStatus(409);

    Carbon::setTestNow();
});

it('returns 404 when clocking out without a clock-in record today', function () {
    withToken($this->employeeToken)
        ->postJson(route('api.v1.attendances.clock-out'), [
            'employee_id' => $this->employee->id,
        ])
        ->assertNotFound();
});

it('lists attendance records with employee, date, and status filters and gets a single record', function () {
    $otherEmployee = Employee::factory()->create();

    $target = Attendance::factory()->create([
        'employee_id' => $this->employee->id,
        'date' => '2027-01-10',
        'status' => AttendanceStatus::Late,
    ]);

    Attendance::factory()->create([
        'employee_id' => $otherEmployee->id,
        'date' => '2027-01-11',
        'status' => AttendanceStatus::Present,
    ]);

    $filtered = withToken($this->employeeToken)
        ->getJson(route('api.v1.attendances.index', [
            'employee_id' => $this->employee->id,
            'date' => '2027-01-10',
            'status' => AttendanceStatus::Late->value,
        ]));

    $filtered->assertOk();
    $filtered->assertJsonCount(1, 'data');
    $filtered->assertJsonPath('data.0.id', $target->id);

    withToken($this->employeeToken)
        ->getJson(route('api.v1.attendances.show', $target))
        ->assertOk()
        ->assertJsonPath('data.id', $target->id);

    withToken($this->employeeToken)
        ->getJson(route('api.v1.attendances.show', 999999))
        ->assertNotFound();
});

it('allows ADMIN and HR to create manual attendance entries and forbids EMPLOYEE', function () {
    withToken($this->employeeToken)
        ->postJson(route('api.v1.attendances.manual'), [
            'employee_id' => $this->employee->id,
            'date' => '2027-01-12',
            'status' => AttendanceStatus::Present->value,
        ])
        ->assertForbidden();

    $response = withToken($this->adminToken)
        ->postJson(route('api.v1.attendances.manual'), [
            'employee_id' => $this->employee->id,
            'date' => '2027-01-12',
            'clock_in' => '2027-01-12 09:00:00',
            'clock_out' => '2027-01-12 18:00:00',
            'status' => AttendanceStatus::Present->value,
            'notes' => 'Manual admin entry',
        ]);

    $response->assertCreated();
    $response->assertJsonPath('data.is_manual', true);
    $response->assertJsonPath('data.total_hours', '9.00');
    $response->assertJsonPath('data.created_by', $this->adminUser->id);
});

it('returns daily and monthly attendance summaries', function () {
    $emp2 = Employee::factory()->create();

    Attendance::factory()->create([
        'employee_id' => $this->employee->id,
        'date' => '2027-01-15',
        'total_hours' => 8.00,
        'status' => AttendanceStatus::Present,
    ]);

    Attendance::factory()->create([
        'employee_id' => $this->employee->id,
        'date' => '2027-01-16',
        'total_hours' => 7.50,
        'status' => AttendanceStatus::Late,
    ]);

    Attendance::factory()->create([
        'employee_id' => $emp2->id,
        'date' => '2027-01-15',
        'total_hours' => 0,
        'status' => AttendanceStatus::Absent,
    ]);

    $daily = withToken($this->adminToken)
        ->getJson(route('api.v1.attendances.summary.daily', ['date' => '2027-01-15']));

    $daily->assertOk();
    $daily->assertJson([
        'date' => '2027-01-15',
        'total_employees' => 2,
        'present' => 1,
        'late' => 0,
        'half_day' => 0,
        'absent' => 1,
    ]);

    $monthly = withToken($this->adminToken)
        ->getJson(route('api.v1.attendances.summary.monthly', [
            'month' => '2027-01',
            'employee_id' => $this->employee->id,
        ]));

    $monthly->assertOk();
    $monthly->assertJsonPath('month', '2027-01');
    $monthly->assertJsonCount(1, 'data');
    $monthly->assertJsonPath('data.0.employee_id', $this->employee->id);
    $monthly->assertJsonPath('data.0.present_count', 1);
    $monthly->assertJsonPath('data.0.late_count', 1);
    $monthly->assertJsonPath('data.0.absent_count', 0);
    $monthly->assertJsonPath('data.0.total_hours', 15.5);
});
