<?php

namespace Database\Factories;

use App\Enums\SubjectCategory;
use App\Models\SchoolLevel;
use Illuminate\Database\Eloquent\Factories\Factory;

class SubjectFactory extends Factory
{
    protected $model = \App\Models\Subject::class;

    private static array $subjects = [
        ['name' => 'Mathematics',          'code' => 'MATH', 'category' => 'core'],
        ['name' => 'English Language',     'code' => 'ENG',  'category' => 'languages'],
        ['name' => 'Yoruba',               'code' => 'YOR',  'category' => 'languages'],
        ['name' => 'Basic Science',        'code' => 'BSC',  'category' => 'sciences'],
        ['name' => 'Chemistry',            'code' => 'CHEM', 'category' => 'sciences'],
        ['name' => 'Physics',              'code' => 'PHY',  'category' => 'sciences'],
        ['name' => 'History',              'code' => 'HIST', 'category' => 'humanities'],
        ['name' => 'Geography',            'code' => 'GEO',  'category' => 'humanities'],
        ['name' => 'Religious Studies',    'code' => 'RS',   'category' => 'humanities'],
        ['name' => 'Computer Studies',     'code' => 'COMP', 'category' => 'technical'],
    ];

    private static int $index = 0;

    public function definition(): array
    {
        $subject = self::$subjects[self::$index % count(self::$subjects)];
        self::$index++;

        // Ensure uniqueness in tests by appending index if needed
        $suffix = self::$index > count(self::$subjects) ? '_' . self::$index : '';

        return [
            'school_level_id' => fn () => SchoolLevel::updateOrCreate(
                ['code' => 'primary'],
                ['name' => 'Primary', 'is_active' => true, 'sort_order' => 2, 'initialized_at' => now()],
            )->id,
            'name'          => $subject['name'] . $suffix,
            'code'          => $subject['code'] . $suffix,
            'category'      => SubjectCategory::from($subject['category']),
            'description'   => null,
            'is_active'     => true,
            'is_compulsory' => $subject['category'] === 'core',
            'pass_mark'     => 40,
            'max_mark'      => 100,
        ];
    }
}
