<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class SchoolClassFactory extends Factory
{
    protected $model = \App\Models\SchoolClass::class;

    public function definition(): array
    {
        static $counter = 0;
        $counter++;

        return [
            'name'      => 'Form ' . $counter,
            'level'     => 'Form ' . $counter,
            'capacity'  => 40,
            'is_active' => true,
        ];
    }
}
