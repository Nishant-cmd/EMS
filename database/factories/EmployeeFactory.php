<?php

namespace Database\Factories;

use App\Enums\EmployeeStatus;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_code' => 'EMP-'.fake()->unique()->numerify('####'),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->numerify('+1-###-###-####'),
            'department' => fake()->randomElement(['Engineering', 'HR', 'Finance', 'Operations', 'Sales']),
            'designation' => fake()->randomElement(['Software Engineer', 'Senior Engineer', 'HR Manager', 'Accountant', 'Team Lead']),
            'status' => EmployeeStatus::Active,
            'hire_date' => fake()->dateTimeBetween('-5 years', 'now')->format('Y-m-d'),
            'salary' => fake()->randomFloat(2, 40000, 150000),
        ];
    }

    /**
     * Indicate that the employee is inactive (soft-deleted).
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => EmployeeStatus::Inactive,
            'deleted_at' => now(),
        ]);
    }
}
