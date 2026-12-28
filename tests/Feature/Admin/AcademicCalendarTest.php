<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\AcademicSession;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Term;
use App\Models\User;
use App\Services\AcademicCalendarService;
use App\Services\AttendanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AcademicCalendarTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private SchoolLevel $primary;
    private SchoolLevel $secondary;
    private AcademicSession $session;
    private Term $term;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'role' => UserRole::LevelAdmin,
            'is_active' => true,
            'force_password_change' => false,
        ]);
        $this->primary = SchoolLevel::where('code', 'primary')->firstOrFail();
        $this->secondary = SchoolLevel::where('code', 'secondary')->firstOrFail();
        $this->primary->update(['is_active' => true, 'initialized_at' => now()]);
        $this->secondary->update(['is_active' => true, 'initialized_at' => now()]);

        $this->session = AcademicSession::create([
            'school_level_id' => $this->primary->id,
            'name' => '2094/2095',
            'start_year' => 2094,
            'end_year' => 2095,
            'is_current' => true,
        ]);
        $this->term = Term::create([
            'school_level_id' => $this->primary->id,
            'academic_session_id' => $this->session->id,
            'name' => 'First Term',
            'sequence' => 1,
            'start_date' => '2094-09-01',
            'end_date' => '2094-12-18',
            'is_current' => true,
        ]);
    }

    public function test_calendar_editor_displays_only_own_module_calendar(): void
    {
        $this->actingAs($this->admin)->get('/admin/calendar')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Calendar/Index')
                ->where('session.name', '2094/2095')
                ->where('selectedTerm.id', $this->term->id)
                ->has('calendars', 1)
                ->where('calendars.0.shared_start_date', '2094-09-01')
                ->where('calendars.0.shared_end_date', '2094-12-18')
            );
    }

    public function test_level_date_override_takes_precedence_and_null_restores_inheritance(): void
    {
        $service = app(AcademicCalendarService::class);

        $service->saveLevelCalendarOverride($this->primary, $this->term, [
            'start_date' => '2094-09-05',
            'end_date' => null,
            'holiday_dates' => ['2094-10-01', '2094-10-02'],
            'midterm_start_date' => '2094-11-10',
            'midterm_end_date' => '2094-11-14',
            'notes' => 'Primary level midterm',
        ], $this->admin->id);

        $calendar = $service->calendarForLevel($this->term, $this->primary);
        $this->assertSame('2094-09-05', $calendar['start_date']);
        $this->assertSame('2094-12-18', $calendar['end_date']);
        $this->assertTrue($calendar['start_date_overridden']);
        $this->assertFalse($calendar['end_date_overridden']);
        $this->assertSame(['2094-10-01', '2094-10-02'], $calendar['holiday_dates']);

        $service->saveLevelCalendarOverride($this->primary, $this->term, [
            'start_date' => null,
            'end_date' => null,
            'holiday_dates' => [],
            'midterm_start_date' => null,
            'midterm_end_date' => null,
            'notes' => null,
        ], $this->admin->id);

        $inherited = $service->calendarForLevel($this->term, $this->primary);
        $this->assertSame('2094-09-01', $inherited['start_date']);
        $this->assertSame('2094-12-18', $inherited['end_date']);
        $this->assertFalse($inherited['start_date_overridden']);
        $this->assertFalse($inherited['end_date_overridden']);
    }

    public function test_admin_can_save_own_module_calendar_only(): void
    {
        // Another module's calendar cannot be edited.
        $this->actingAs($this->admin)->put('/admin/calendar/'.$this->term->id.'/'.$this->secondary->id, [
            'start_date' => '2094-09-03',
            'end_date' => null,
            'holiday_dates' => ['2094-10-01'],
            'midterm_start_date' => null,
            'midterm_end_date' => null,
            'notes' => 'Not my module',
        ])->assertForbidden();
        $this->assertDatabaseMissing('school_level_calendar_overrides', [
            'school_level_id' => $this->secondary->id,
            'term_id' => $this->term->id,
        ]);

        $this->actingAs($this->admin)->put('/admin/calendar/'.$this->term->id.'/'.$this->primary->id, [
            'start_date' => '2094-09-03',
            'end_date' => null,
            'holiday_dates' => ['2094-10-01'],
            'midterm_start_date' => null,
            'midterm_end_date' => null,
            'notes' => 'Primary calendar',
        ])->assertRedirect();

        $this->assertDatabaseHas('school_level_calendar_overrides', [
            'school_level_id' => $this->primary->id,
            'term_id' => $this->term->id,
        ]);
        $effective = app(AcademicCalendarService::class)->calendarForLevel($this->term->fresh(), $this->primary);
        $this->assertSame('2094-09-03', $effective['start_date']);
        $this->assertSame('2094-12-18', $effective['end_date']);
    }

    public function test_calendar_rejects_end_date_before_start_date(): void
    {
        $this->expectException(ValidationException::class);

        app(AcademicCalendarService::class)->saveLevelCalendarOverride($this->primary, $this->term, [
            'start_date' => '2094-12-20',
            'end_date' => '2094-12-10',
            'holiday_dates' => [],
            'midterm_start_date' => null,
            'midterm_end_date' => null,
            'notes' => null,
        ], $this->admin->id);
    }

    public function test_attendance_term_resolution_uses_level_specific_calendar_dates(): void
    {
        $secondTerm = Term::create([
            'academic_session_id' => $this->session->id,
            'name' => 'Second Term',
            'sequence' => 2,
            'start_date' => '2095-01-10',
            'end_date' => '2095-04-10',
            'is_current' => true,
        ]);
        $this->term->update(['is_current' => false]);

        app(AcademicCalendarService::class)->saveLevelCalendarOverride($this->primary, $this->term, [
            'start_date' => '2094-09-05',
            'end_date' => '2094-12-18',
            'holiday_dates' => [],
            'midterm_start_date' => null,
            'midterm_end_date' => null,
            'notes' => null,
        ], $this->admin->id);

        $calendar = app(AcademicCalendarService::class);
        $this->assertSame($this->term->id, $calendar->termForDate('2094-09-03', $this->secondary)?->id);
        $this->assertSame($secondTerm->id, $calendar->termForDate('2094-09-03', $this->primary)?->id);
    }


    public function test_admin_can_update_own_module_term_dates(): void
    {
        $this->actingAs($this->admin)->put('/admin/calendar/terms/'.$this->term->id, [
            'start_date' => '2094-09-04',
            'end_date' => '2094-12-20',
        ])->assertRedirect();

        $this->assertDatabaseHas('terms', ['id' => $this->term->id]);

        $calendar = app(AcademicCalendarService::class)->calendarForLevel($this->term->fresh(), $this->primary);
        $this->assertSame('2094-09-04', $calendar['start_date']);
        $this->assertSame('2094-12-20', $calendar['end_date']);
    }


    public function test_attendance_register_receives_level_holiday_and_midterm_context(): void
    {
        $class = SchoolClass::factory()->create([
            'school_level_id' => $this->primary->id,
            'section' => 'general',
        ]);
        app(AcademicCalendarService::class)->saveLevelCalendarOverride($this->primary, $this->term, [
            'start_date' => null,
            'end_date' => null,
            'holiday_dates' => ['2094-10-01'],
            'midterm_start_date' => '2094-11-10',
            'midterm_end_date' => '2094-11-14',
            'notes' => null,
        ], $this->admin->id);

        $register = app(AttendanceService::class)->getRegister($class->id, '2094-10-01');

        $this->assertSame('First Term', $register['calendar']['term_name']);
        $this->assertTrue($register['calendar']['is_holiday']);
        $this->assertFalse($register['calendar']['is_midterm']);
    }

}
