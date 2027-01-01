<?php

namespace App\Http\Controllers;

use App\Enums\AttendanceStatus;
use App\Http\Requests\ClockInRequest;
use App\Http\Requests\ClockOutRequest;
use App\Http\Requests\ManualAttendanceRequest;
use App\Http\Resources\AttendanceResource;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

class AttendanceController extends Controller
{
    private const string LATE_CUTOFF_TIME = '09:15:00';

    /**
     * List attendance records with pagination and employee/date/status filters.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = (int) $request->query('per_page', 15);

        $attendances = Attendance::query()
            ->with('employee')
            ->filter($request->only(['employee_id', 'date', 'from_date', 'to_date', 'status']))
            ->latest('date')
            ->latest('id')
            ->paginate($perPage);

        return AttendanceResource::collection($attendances);
    }

    /**
     * Record an employee clock-in for the current day, preventing duplicate clock-ins.
     */
    public function clockIn(ClockInRequest $request): JsonResponse
    {
        $employeeId = (int) $request->validated('employee_id');
        $now = now();
        $today = $now->toDateString();

        $alreadyClockedIn = Attendance::query()
            ->where('employee_id', $employeeId)
            ->whereDate('date', $today)
            ->exists();

        if ($alreadyClockedIn) {
            return response()->json([
                'error' => 'Employee has already clocked in today.',
            ], Response::HTTP_CONFLICT);
        }

        $status = $now->format('H:i:s') > self::LATE_CUTOFF_TIME
            ? AttendanceStatus::Late
            : AttendanceStatus::Present;

        $deviceInfo = $request->validated('device_info') ?? $request->userAgent();

        $attendance = Attendance::create([
            'employee_id' => $employeeId,
            'date' => $today,
            'clock_in' => $now,
            'status' => $status,
            'ip_address' => $request->ip(),
            'device_info' => is_string($deviceInfo) ? substr($deviceInfo, 0, 500) : null,
            'notes' => $request->validated('notes'),
            'is_manual' => false,
        ]);

        return AttendanceResource::make($attendance->load('employee'))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Record an employee clock-out for the current day and compute total hours.
     */
    public function clockOut(ClockOutRequest $request): JsonResponse
    {
        $employeeId = (int) $request->validated('employee_id');
        $now = Carbon::now();
        $today = $now->toDateString();

        $attendance = Attendance::query()
            ->where('employee_id', $employeeId)
            ->whereDate('date', $today)
            ->first();

        if (! $attendance instanceof Attendance || $attendance->clock_in === null) {
            return response()->json([
                'error' => 'No clock-in record found for today.',
            ], Response::HTTP_NOT_FOUND);
        }

        if ($attendance->clock_out !== null) {
            return response()->json([
                'error' => 'Employee has already clocked out today.',
            ], Response::HTTP_CONFLICT);
        }

        $totalHours = round($attendance->clock_in->diffInMinutes($now) / 60, 2);

        $attendance->clock_out = $now;
        $attendance->total_hours = number_format($totalHours, 2, '.', '');

        if ($request->filled('notes')) {
            $attendance->notes = $request->validated('notes');
        }

        $attendance->save();

        return AttendanceResource::make($attendance->load('employee'))
            ->response()
            ->setStatusCode(Response::HTTP_OK);
    }

    /**
     * Display a single attendance record.
     */
    public function show(Attendance $attendance): AttendanceResource
    {
        return AttendanceResource::make($attendance->load('employee'));
    }

    /**
     * Create or update a manual attendance record by ADMIN or HR.
     */
    public function manualEntry(ManualAttendanceRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $employeeId = (int) $validated['employee_id'];
        $date = (string) $validated['date'];

        $clockIn = isset($validated['clock_in']) ? Carbon::parse((string) $validated['clock_in']) : null;
        $clockOut = isset($validated['clock_out']) ? Carbon::parse((string) $validated['clock_out']) : null;
        $totalHours = ($clockIn !== null && $clockOut !== null)
            ? number_format(round($clockIn->diffInMinutes($clockOut) / 60, 2), 2, '.', '')
            : null;

        $actor = $request->user();
        $createdBy = $actor instanceof User ? $actor->id : null;

        $existing = Attendance::query()
            ->where('employee_id', $employeeId)
            ->whereDate('date', $date)
            ->first();

        $attributes = [
            'clock_in' => $clockIn,
            'clock_out' => $clockOut,
            'total_hours' => $totalHours,
            'status' => $validated['status'],
            'notes' => $validated['notes'] ?? null,
            'is_manual' => true,
            'created_by' => $createdBy,
        ];

        if ($existing instanceof Attendance) {
            $existing->update($attributes);

            return AttendanceResource::make($existing->load('employee'))
                ->response()
                ->setStatusCode(Response::HTTP_OK);
        }

        $attendance = Attendance::create(array_merge($attributes, [
            'employee_id' => $employeeId,
            'date' => $date,
        ]));

        return AttendanceResource::make($attendance->load('employee'))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Return daily attendance summary counts for a given date.
     */
    public function dailySummary(Request $request): JsonResponse
    {
        $dateInput = $request->query('date');
        $date = is_string($dateInput) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateInput) === 1
            ? $dateInput
            : now()->toDateString();

        $totalEmployees = Employee::query()->count();

        $records = Attendance::query()
            ->whereDate('date', $date)
            ->get(['status']);

        $present = $records->where('status', AttendanceStatus::Present)->count();
        $late = $records->where('status', AttendanceStatus::Late)->count();
        $halfDay = $records->where('status', AttendanceStatus::HalfDay)->count();
        $explicitAbsent = $records->where('status', AttendanceStatus::Absent)->count();
        $unmarkedAbsent = max(0, $totalEmployees - $records->count());

        return response()->json([
            'date' => $date,
            'total_employees' => $totalEmployees,
            'present' => $present,
            'late' => $late,
            'half_day' => $halfDay,
            'absent' => $explicitAbsent + $unmarkedAbsent,
        ]);
    }

    /**
     * Return monthly attendance summary (present/absent/late/half_day counts and total hours) per employee.
     */
    public function monthlySummary(Request $request): JsonResponse
    {
        $monthInput = $request->query('month');
        $month = is_string($monthInput) && preg_match('/^\d{4}-\d{2}$/', $monthInput) === 1
            ? $monthInput
            : now()->format('Y-m');

        $startOfMonth = Carbon::createFromFormat('Y-m', $month)?->startOfMonth()->toDateString()
            ?? now()->startOfMonth()->toDateString();
        $endOfMonth = Carbon::createFromFormat('Y-m', $month)?->endOfMonth()->toDateString()
            ?? now()->endOfMonth()->toDateString();

        $employeeQuery = Employee::query()->orderBy('id');
        if (is_numeric($request->query('employee_id'))) {
            $employeeQuery->where('id', (int) $request->query('employee_id'));
        }

        $employees = $employeeQuery->with([
            'attendances' => static function ($query) use ($startOfMonth, $endOfMonth): void {
                $query->whereDate('date', '>=', $startOfMonth)
                    ->whereDate('date', '<=', $endOfMonth);
            },
        ])->get();

        $summary = $employees->map(static function (Employee $employee): array {
            $records = $employee->attendances;

            return [
                'employee_id' => $employee->id,
                'employee_code' => $employee->employee_code,
                'first_name' => $employee->first_name,
                'last_name' => $employee->last_name,
                'department' => $employee->department,
                'present_count' => $records->where('status', AttendanceStatus::Present)->count(),
                'late_count' => $records->where('status', AttendanceStatus::Late)->count(),
                'absent_count' => $records->where('status', AttendanceStatus::Absent)->count(),
                'half_day_count' => $records->where('status', AttendanceStatus::HalfDay)->count(),
                'total_hours' => round((float) $records->sum(static fn (Attendance $a): float => (float) ($a->total_hours ?? 0)), 2),
            ];
        })->values();

        return response()->json([
            'month' => $month,
            'data' => $summary,
        ]);
    }
}
