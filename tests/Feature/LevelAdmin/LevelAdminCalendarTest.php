<?php

namespace Tests\Feature\LevelAdmin;

use App\Enums\UserRole;
use App\Models\AcademicSession;
use App\Models\SchoolLevel;
use App\Models\Term;
use App\Models\User;
use App\Services\AcademicCalendarService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LevelAdminCalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_level_admin_can_view_their_own_effective_calendar(): void
    {
        $level = SchoolLevel::where('code', 'primary')->firstOrFail();
        $level->update(['is_active' => true, 'initialized_at' => now()]);
        $session = AcademicSession::create([
            'name' => '2093/2094',
            'start_year' => 2093,
            'end_year' => 2094,
            'is_current' => true,
        ]);
        $term = Term::create([
            'academic_session_id' => $session->id,
            'name' => 'First Term',
            'sequence' => 1,
            'start_date' => '2093-09-01',
            'end_date' => '2093-12-15',
            'is_current' => true,
        ]);
        $user = User::factory()->create([
            'role' => UserRole::LevelAdmin,
            'school_level_id' => $level->id,
            'is_active' => true,
            'force_password_change' => false,
        ]);

        app(AcademicCalendarService::class)->saveLevelCalendarOverride($level, $term, [
            'start_date' => '2093-09-04',
            'end_date' => null,
            'holiday_dates' => ['2093-10-01'],
            'midterm_start_date' => '2093-11-01',
            'midterm_end_date' => '2093-11-05',
            'notes' => 'Level-specific midterm',
        ], $user->id);

        $this->actingAs($user)->get('/level-admin/calendar')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('LevelAdmin/Calendar/Index')
                ->where('schoolLevel.code', 'primary')
                ->has('calendars', 1)
                ->where('calendars.0.start_date', '2093-09-04')
                ->where('calendars.0.end_date', '2093-12-15')
                ->where('calendars.0.holiday_dates.0', '2093-10-01')
            );
    }
}
