<?php

namespace App\Models;

use App\Enums\EmployeeStatus;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $employee_code
 * @property string $first_name
 * @property string $last_name
 * @property string $email
 * @property string|null $phone
 * @property string $department
 * @property string $designation
 * @property EmployeeStatus $status
 * @property Carbon|null $hire_date
 * @property string|null $salary
 * @property Carbon|null $deleted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'employee_code',
    'first_name',
    'last_name',
    'email',
    'phone',
    'department',
    'designation',
    'status',
    'hire_date',
    'salary',
])]
class Employee extends Model
{
    /** @use HasFactory<EmployeeFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'hire_date' => 'date',
            'salary' => 'decimal:2',
            'status' => EmployeeStatus::class,
        ];
    }

    /**
     * Get the attendance records for the employee.
     *
     * @return HasMany<Attendance, $this>
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /**
     * Scope a query to filter employees by search term and attributes.
     *
     * @param  Builder<Employee>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Employee>
     */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        $search = $filters['search'] ?? null;
        if (is_string($search) && trim($search) !== '') {
            $pattern = '%'.strtolower(trim($search)).'%';

            $query->where(function (Builder $subQuery) use ($pattern): void {
                $subQuery
                    ->whereRaw('LOWER(employee_code) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(first_name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(last_name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(department) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(designation) LIKE ?', [$pattern]);
            });
        }

        $department = $filters['department'] ?? null;
        if (is_string($department) && trim($department) !== '') {
            $query->where('department', trim($department));
        }

        $designation = $filters['designation'] ?? null;
        if (is_string($designation) && trim($designation) !== '') {
            $query->where('designation', trim($designation));
        }

        $status = $filters['status'] ?? null;
        if (is_string($status) && trim($status) !== '') {
            $query->where('status', trim($status));
        }

        return $query;
    }
}
