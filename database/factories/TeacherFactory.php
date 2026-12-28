<?php

namespace Database\Factories;

use App\Enums\Gender;
use App\Enums\TeacherStatus;
use App\Models\SchoolLevel;
use Illuminate\Database\Eloquent\Factories\Factory;

class TeacherFactory extends Factory
{
    public function definition(): array
    {
        static $sequence = 0;
        $sequence++;

        return [
            'school_level_id' => fn () => SchoolLevel::updateOrCreate(
                ['code' => 'primary'],
                ['name' => 'Primary', 'is_active' => true, 'sort_order' => 2, 'initialized_at' => now()],
            )->id,
            'user_id'         => null,
            'employee_number' => sprintf('TCH-%d-%03d', now()->year, $sequence),
            'first_name'      => fake()->firstName(),
            'last_name'       => fake()->lastName(),
            'middle_name'     => null,
            'date_of_birth'   => fake()->dateTimeBetween('-60 years', '-25 years'),
            'gender'          => fake()->randomElement(Gender::cases()),
            'status'          => TeacherStatus::Active,
            'phone'           => '+234' . fake()->numerify('8########'),
            'email'           => fake()->unique()->safeEmail(),
            'address'         => null,
            'qualification'   => fake()->randomElement(['B.Ed', 'B.Sc', 'BA', 'M.Ed', 'NCE', 'PGDE']),
            'specialization'  => fake()->randomElement(['Mathematics', 'English Language', 'Basic Science', 'Social Studies', 'French']),
            'date_joined'     => fake()->dateTimeBetween('-10 years', 'now'),
            'external_registration_number' => null,
            'national_id'     => null,
        ];
    }
}
