<?php

namespace Database\Seeders;

use App\Enums\SubjectCategory;
use App\Models\SchoolLevel;
use App\Models\Subject;
use Illuminate\Database\Seeder;

class SubjectSeeder extends Seeder
{
    public function run(): void
    {
        $subjects = [
            // Core
            ['name' => 'Mathematics',              'code' => 'MATH', 'category' => SubjectCategory::Core,       'is_compulsory' => true,  'pass_mark' => 40],
            ['name' => 'English Language',         'code' => 'ENG',  'category' => SubjectCategory::Languages,  'is_compulsory' => true,  'pass_mark' => 40],
            ['name' => 'Civic Education',          'code' => 'CIV',  'category' => SubjectCategory::Core,       'is_compulsory' => true,  'pass_mark' => 40],

            // Nigerian languages (a school selects the ones it offers)
            ['name' => 'Yoruba',                   'code' => 'YOR',  'category' => SubjectCategory::Languages,  'is_compulsory' => false, 'pass_mark' => 40],
            ['name' => 'Igbo',                     'code' => 'IGB',  'category' => SubjectCategory::Languages,  'is_compulsory' => false, 'pass_mark' => 40],
            ['name' => 'Hausa',                    'code' => 'HAU',  'category' => SubjectCategory::Languages,  'is_compulsory' => false, 'pass_mark' => 40],
            ['name' => 'French',                   'code' => 'FRE',  'category' => SubjectCategory::Languages,  'is_compulsory' => false, 'pass_mark' => 40],

            // Sciences
            ['name' => 'Basic Science',            'code' => 'BSC',  'category' => SubjectCategory::Sciences,   'is_compulsory' => false, 'pass_mark' => 40],
            ['name' => 'Biology',                  'code' => 'BIO',  'category' => SubjectCategory::Sciences,   'is_compulsory' => false, 'pass_mark' => 40],
            ['name' => 'Chemistry',                'code' => 'CHEM', 'category' => SubjectCategory::Sciences,   'is_compulsory' => false, 'pass_mark' => 40],
            ['name' => 'Physics',                  'code' => 'PHY',  'category' => SubjectCategory::Sciences,   'is_compulsory' => false, 'pass_mark' => 40],

            // Humanities
            ['name' => 'History',                  'code' => 'HIST', 'category' => SubjectCategory::Humanities, 'is_compulsory' => false, 'pass_mark' => 40],
            ['name' => 'Geography',                'code' => 'GEO',  'category' => SubjectCategory::Humanities, 'is_compulsory' => false, 'pass_mark' => 40],
            ['name' => 'Christian Religious Studies', 'code' => 'CRS', 'category' => SubjectCategory::Humanities, 'is_compulsory' => false, 'pass_mark' => 40],
            ['name' => 'Islamic Religious Studies',   'code' => 'IRS', 'category' => SubjectCategory::Humanities, 'is_compulsory' => false, 'pass_mark' => 40],

            // Technical/Vocational
            ['name' => 'Computer Studies',         'code' => 'COMP', 'category' => SubjectCategory::Technical,  'is_compulsory' => false, 'pass_mark' => 40],
            ['name' => 'Business Studies',         'code' => 'BST',  'category' => SubjectCategory::Technical,  'is_compulsory' => false, 'pass_mark' => 40],
            ['name' => 'Agricultural Science',     'code' => 'AGRI', 'category' => SubjectCategory::Technical,  'is_compulsory' => false, 'pass_mark' => 40],
            ['name' => 'Home Economics',           'code' => 'HEC',  'category' => SubjectCategory::Technical,  'is_compulsory' => false, 'pass_mark' => 40],

            // Senior stream subjects
            ['name' => 'Further Mathematics',      'code' => 'FMTH', 'category' => SubjectCategory::Sciences,   'is_compulsory' => false, 'pass_mark' => 40],
            ['name' => 'Economics',                'code' => 'ECON', 'category' => SubjectCategory::Humanities, 'is_compulsory' => false, 'pass_mark' => 40],
            ['name' => 'Government',               'code' => 'GOVT', 'category' => SubjectCategory::Humanities, 'is_compulsory' => false, 'pass_mark' => 40],
            ['name' => 'Literature in English',    'code' => 'LIT',  'category' => SubjectCategory::Humanities, 'is_compulsory' => false, 'pass_mark' => 40],
            ['name' => 'Accounting',               'code' => 'ACC',  'category' => SubjectCategory::Technical,  'is_compulsory' => false, 'pass_mark' => 40],
            ['name' => 'Commerce',                 'code' => 'COMM', 'category' => SubjectCategory::Technical,  'is_compulsory' => false, 'pass_mark' => 40],

            // Arts
            ['name' => 'Fine Art',                 'code' => 'ART',  'category' => SubjectCategory::Arts,       'is_compulsory' => false, 'pass_mark' => 40],
            ['name' => 'Music',                    'code' => 'MUS',  'category' => SubjectCategory::Arts,       'is_compulsory' => false, 'pass_mark' => 40],

            // Sports
            ['name' => 'Physical & Health Education', 'code' => 'PHE', 'category' => SubjectCategory::Sports,   'is_compulsory' => false, 'pass_mark' => 40],
        ];

        $primaryId = SchoolLevel::where('code', 'primary')->value('id');

        foreach ($subjects as $data) {
            $data['school_level_id'] = $primaryId;
            Subject::firstOrCreate(
                ['code' => $data['code']],
                array_merge($data, [
                    'is_active' => true,
                    'max_mark'  => 100,
                ])
            );
        }

        $this->command->info('Seeded ' . count($subjects) . ' default subjects.');
    }
}
