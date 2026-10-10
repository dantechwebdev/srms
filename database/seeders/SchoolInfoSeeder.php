<?php

namespace Database\Seeders;

use App\Models\SchoolInfo;
use Illuminate\Database\Seeder;

class SchoolInfoSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            // identity
            ['key' => 'school_name',      'value' => 'My School',         'label' => 'School Name',        'group' => 'identity'],
            ['key' => 'school_motto',     'value' => 'Excellence Always',  'label' => 'School Motto',       'group' => 'identity'],
            ['key' => 'school_type',      'value' => 'Secondary',          'label' => 'School Type',        'group' => 'identity'],
            ['key' => 'school_code',      'value' => '',                   'label' => 'Ministry School Code','group' => 'identity'],
            // contact
            ['key' => 'school_address',   'value' => '',                   'label' => 'Physical Address',   'group' => 'contact'],
            ['key' => 'school_phone',     'value' => '',                   'label' => 'Phone',              'group' => 'contact'],
            ['key' => 'school_email',     'value' => '',                   'label' => 'Email',              'group' => 'contact'],
            ['key' => 'school_website',   'value' => '',                   'label' => 'Website',            'group' => 'contact'],
            // academic
            ['key' => 'current_year',     'value' => date('Y'),            'label' => 'Current Academic Year', 'group' => 'academic'],
            ['key' => 'current_term',     'value' => 'term_1',             'label' => 'Current Term',       'group' => 'academic'],
        ];

        foreach ($defaults as $row) {
            SchoolInfo::firstOrCreate(['key' => $row['key']], $row);
        }

        $this->command->info('School info defaults seeded.');
    }
}
