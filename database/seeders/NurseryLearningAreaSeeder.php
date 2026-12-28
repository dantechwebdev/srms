<?php

namespace Database\Seeders;

use App\Models\SchoolLevel;
use App\Services\NurseryFrameworkService;
use Illuminate\Database\Seeder;

/**
 * Seeds the standard developmental learning areas for an initialized
 * Nursery module. Idempotent; a Nursery module that has not registered
 * yet gets its areas from LevelModuleService::initialize() instead.
 */
class NurseryLearningAreaSeeder extends Seeder
{
    public function run(): void
    {
        $nursery = SchoolLevel::where('code', SchoolLevel::NURSERY)
            ->whereNotNull('initialized_at')->first();

        if ($nursery) {
            app(NurseryFrameworkService::class)->ensureStandardAreas($nursery);
        }
    }
}
