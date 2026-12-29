<?php

namespace Database\Factories;

use App\Models\SchoolLevel;
use Illuminate\Database\Eloquent\Factories\Factory;

class SchoolClassFactory extends Factory
{
    protected $model = \App\Models\SchoolClass::class;

    public function definition(): array
    {
        static $counter = 0;
        $counter++;

        return [
            'school_level_id' => fn () => SchoolLevel::updateOrCreate(
                ['code' => 'primary'],
                ['name' => 'Primary', 'is_active' => true, 'sort_order' => 2, 'initialized_at' => now()],
            )->id,
            'name'      => 'Form ' . $counter,
            'level'     => 'Form ' . $counter,
            'section'   => 'general',
            'capacity'  => 40,
            'is_active' => true,
        ];
    }
}
