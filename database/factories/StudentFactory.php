<?php

namespace Database\Factories;

use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Models\SchoolLevel;
use Illuminate\Database\Eloquent\Factories\Factory;

class StudentFactory extends Factory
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
            'user_id'               => null,
            'class_id'              => null,
            'stream_id'             => null,
            'admission_number'      => sprintf('ADM-%d-%04d', now()->year, $sequence),
            'first_name'            => fake()->firstName(),
            'last_name'             => fake()->lastName(),
            'middle_name'           => null,
            'date_of_birth'         => fake()->dateTimeBetween('-18 years', '-5 years'),
            'gender'                => fake()->randomElement(Gender::cases()),
            'status'                => StudentStatus::Active,
            'admission_date'        => fake()->dateTimeBetween('-3 years', 'now'),
            'guardian_name'         => fake()->name(),
            'guardian_phone'        => '+234' . fake()->numerify('8########'),
            'guardian_email'        => null,
            'guardian_relationship' => fake()->randomElement(['Father', 'Mother', 'Guardian']),
            'address'               => null,
            'external_registration_number' => null,
            'birth_certificate_number' => null,
        ];
    }
}
