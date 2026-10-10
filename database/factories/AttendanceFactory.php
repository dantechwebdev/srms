<?php

namespace Database\Factories;

use App\Enums\AttendanceStatus;
use App\Models\Student;
use App\Models\SchoolClass;
use Illuminate\Database\Eloquent\Factories\Factory;

class AttendanceFactory extends Factory
{
    protected $model = \App\Models\Attendance::class;

    public function definition(): array
    {
        return [
            'student_id'  => Student::factory(),
            'class_id'    => SchoolClass::factory(),
            'stream_id'   => null,
            'recorded_by' => null,
            'date'        => fake()->dateTimeBetween('-30 days', 'now')->format('Y-m-d'),
            'status'      => fake()->randomElement(AttendanceStatus::cases()),
            'remarks'     => null,
        ];
    }

    public function present(): static
    {
        return $this->state(['status' => AttendanceStatus::Present]);
    }

    public function absent(): static
    {
        return $this->state(['status' => AttendanceStatus::Absent]);
    }
}
