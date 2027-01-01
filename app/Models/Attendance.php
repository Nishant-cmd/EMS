<?php

namespace App\Models;

use App\Enums\AttendanceStatus;
use Database\Factories\AttendanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $employee_id
 * @property Carbon $date
 * @property Carbon|null $clock_in
 * @property Carbon|null $clock_out
 * @property string|null $total_hours
 * @property AttendanceStatus $status
 * @property string|null $ip_address
 * @property string|null $device_info
 * @property string|null $notes
 * @property bool $is_manual
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'employee_id',
    'date',
    'clock_in',
    'clock_out',
    'total_hours',
    'status',
    'ip_address',
    'device_info',
    'notes',
    'is_manual',
    'created_by',
])]
class Attendance extends Model
{
    /** @use HasFactory<AttendanceFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'clock_in' => 'datetime',
            'clock_out' => 'datetime',
            'total_hours' => 'decimal:2',
            'status' => AttendanceStatus::class,
            'is_manual' => 'boolean',
        ];
    }

    /**
     * Get the employee associated with this attendance record.
     *
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * Get the user who manually created or updated this record.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Scope a query to filter attendance records by employee, date, and status.
     *
     * @param  Builder<Attendance>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Attendance>
     */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        $employeeId = $filters['employee_id'] ?? null;
        if (is_numeric($employeeId)) {
            $query->where('employee_id', (int) $employeeId);
        }

        $date = $filters['date'] ?? null;
        if (is_string($date) && trim($date) !== '') {
            $query->whereDate('date', trim($date));
        }

        $fromDate = $filters['from_date'] ?? null;
        if (is_string($fromDate) && trim($fromDate) !== '') {
            $query->whereDate('date', '>=', trim($fromDate));
        }

        $toDate = $filters['to_date'] ?? null;
        if (is_string($toDate) && trim($toDate) !== '') {
            $query->whereDate('date', '<=', trim($toDate));
        }

        $status = $filters['status'] ?? null;
        if (is_string($status) && trim($status) !== '') {
            $query->where('status', trim($status));
        }

        return $query;
    }
}
