<?php

namespace Database\Factories;

use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Attendance>
 */
class AttendanceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $date = fake()->unique()->dateTimeBetween('-30 days', 'now')->format('Y-m-d');
        $clockIn = "{$date} 09:00:00";
        $clockOut = "{$date} 17:30:00";

        return [
            'employee_id' => Employee::factory(),
            'date' => $date,
            'clock_in' => $clockIn,
            'clock_out' => $clockOut,
            'total_hours' => 8.50,
            'status' => AttendanceStatus::Present,
            'ip_address' => fake()->ipv4(),
            'device_info' => 'Mozilla/5.0',
            'notes' => null,
            'is_manual' => false,
            'created_by' => null,
        ];
    }

    /**
     * Indicate that the attendance status is late.
     */
    public function late(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => AttendanceStatus::Late,
        ]);
    }

    /**
     * Indicate that the employee was absent.
     */
    public function absent(): static
    {
        return $this->state(fn (array $attributes): array => [
            'clock_in' => null,
            'clock_out' => null,
            'total_hours' => null,
            'status' => AttendanceStatus::Absent,
        ]);
    }
}
