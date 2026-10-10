<?php

namespace Tests\Feature\Timetable;

use App\DTO\TimetableEntryDTO;
use App\Exceptions\TimetableException;
use App\Models\AcademicSession;
use App\Models\Period;
use App\Models\SchoolClass;
use App\Models\Stream;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Term;
use App\Models\TimetableEntry;
use App\Services\TimetableService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TimetableServiceTest extends TestCase
{
    use RefreshDatabase;

    private TimetableService $timetable;
    private Term $term;
    private Period $period1;
    private Period $period2;
    private SchoolClass $classA;
    private SchoolClass $classB;
    private Subject $maths;
    private Subject $physics;
    private Teacher $teacherA;
    private Teacher $teacherB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->timetable = app(TimetableService::class);

        $session = AcademicSession::create(['name' => '2025/2026', 'start_year' => 2025, 'end_year' => 2026, 'is_current' => true]);
        $this->term = Term::create(['academic_session_id' => $session->id, 'name' => 'First Term', 'sequence' => 1, 'is_current' => true]);

        $this->period1 = Period::create(['name' => 'Period 1', 'start_time' => '08:00', 'end_time' => '08:40', 'sequence' => 1]);
        $this->period2 = Period::create(['name' => 'Period 2', 'start_time' => '08:40', 'end_time' => '09:20', 'sequence' => 2]);

        $this->classA = SchoolClass::factory()->create(['name' => 'JSS1']);
        $this->classB = SchoolClass::factory()->create(['name' => 'JSS2']);
        $this->maths   = Subject::factory()->create(['name' => 'Mathematics']);
        $this->physics = Subject::factory()->create(['name' => 'Physics']);
        $this->teacherA = Teacher::factory()->create();
        $this->teacherB = Teacher::factory()->create();
    }

    private function dto(array $overrides = []): TimetableEntryDTO
    {
        return new TimetableEntryDTO(
            classId:   $overrides['classId']   ?? $this->classA->id,
            streamId:  $overrides['streamId']  ?? null,
            subjectId: $overrides['subjectId'] ?? $this->maths->id,
            teacherId: $overrides['teacherId'] ?? $this->teacherA->id,
            periodId:  $overrides['periodId']  ?? $this->period1->id,
            termId:    $overrides['termId']    ?? $this->term->id,
            weekday:   $overrides['weekday']   ?? 1,
            room:      $overrides['room']      ?? null,
        );
    }

    public function test_creates_a_valid_entry(): void
    {
        $entry = $this->timetable->createEntry($this->dto());

        $this->assertDatabaseHas('timetable_entries', ['id' => $entry->id, 'class_id' => $this->classA->id]);
    }

    public function test_same_teacher_cannot_be_scheduled_twice_in_the_same_slot(): void
    {
        $this->timetable->createEntry($this->dto(['classId' => $this->classA->id]));

        $this->expectException(TimetableException::class);
        $this->timetable->createEntry($this->dto(['classId' => $this->classB->id, 'subjectId' => $this->physics->id]));
    }

    public function test_same_teacher_in_a_different_period_is_fine(): void
    {
        $this->timetable->createEntry($this->dto(['periodId' => $this->period1->id]));
        $entry2 = $this->timetable->createEntry($this->dto(['periodId' => $this->period2->id, 'classId' => $this->classB->id]));

        $this->assertDatabaseHas('timetable_entries', ['id' => $entry2->id]);
    }

    public function test_same_teacher_on_a_different_weekday_is_fine(): void
    {
        $this->timetable->createEntry($this->dto(['weekday' => 1]));
        $entry2 = $this->timetable->createEntry($this->dto(['weekday' => 2, 'classId' => $this->classB->id]));

        $this->assertDatabaseHas('timetable_entries', ['id' => $entry2->id]);
    }

    public function test_whole_class_entry_conflicts_with_another_whole_class_entry(): void
    {
        $this->timetable->createEntry($this->dto(['teacherId' => $this->teacherA->id]));

        $this->expectException(TimetableException::class);
        $this->timetable->createEntry($this->dto(['teacherId' => $this->teacherB->id, 'subjectId' => $this->physics->id]));
    }

    public function test_whole_class_entry_conflicts_with_a_stream_specific_entry_in_the_same_class(): void
    {
        $stream = Stream::create(['class_id' => $this->classA->id, 'name' => 'Science', 'capacity' => 30, 'is_active' => true]);
        $this->timetable->createEntry($this->dto(['streamId' => $stream->id, 'teacherId' => $this->teacherA->id]));

        $this->expectException(TimetableException::class);
        // A whole-class entry (no stream) would now double-book the Science stream.
        $this->timetable->createEntry($this->dto(['streamId' => null, 'teacherId' => $this->teacherB->id, 'subjectId' => $this->physics->id]));
    }

    public function test_different_streams_of_the_same_class_do_not_conflict(): void
    {
        $science = Stream::create(['class_id' => $this->classA->id, 'name' => 'Science', 'capacity' => 30, 'is_active' => true]);
        $arts    = Stream::create(['class_id' => $this->classA->id, 'name' => 'Arts', 'capacity' => 30, 'is_active' => true]);

        $this->timetable->createEntry($this->dto(['streamId' => $science->id, 'teacherId' => $this->teacherA->id]));
        $entry2 = $this->timetable->createEntry($this->dto(['streamId' => $arts->id, 'teacherId' => $this->teacherB->id, 'subjectId' => $this->physics->id]));

        $this->assertDatabaseHas('timetable_entries', ['id' => $entry2->id, 'stream_id' => $arts->id]);
    }

    public function test_same_class_in_a_different_class_entirely_does_not_conflict(): void
    {
        $this->timetable->createEntry($this->dto(['classId' => $this->classA->id, 'teacherId' => $this->teacherA->id]));
        $entry2 = $this->timetable->createEntry($this->dto(['classId' => $this->classB->id, 'teacherId' => $this->teacherB->id, 'subjectId' => $this->physics->id]));

        $this->assertDatabaseHas('timetable_entries', ['id' => $entry2->id, 'class_id' => $this->classB->id]);
    }

    public function test_same_room_cannot_be_double_booked(): void
    {
        $this->timetable->createEntry($this->dto(['classId' => $this->classA->id, 'teacherId' => $this->teacherA->id, 'room' => 'Lab 1']));

        $this->expectException(TimetableException::class);
        $this->timetable->createEntry($this->dto(['classId' => $this->classB->id, 'teacherId' => $this->teacherB->id, 'subjectId' => $this->physics->id, 'room' => 'Lab 1']));
    }

    public function test_two_entries_with_no_room_set_do_not_conflict_on_room(): void
    {
        // This is exactly the nullable-room case the migration's own
        // comment explains cannot be a plain unique constraint.
        $this->timetable->createEntry($this->dto(['classId' => $this->classA->id, 'teacherId' => $this->teacherA->id, 'room' => null]));
        $entry2 = $this->timetable->createEntry($this->dto(['classId' => $this->classB->id, 'teacherId' => $this->teacherB->id, 'subjectId' => $this->physics->id, 'room' => null]));

        $this->assertDatabaseHas('timetable_entries', ['id' => $entry2->id]);
    }

    public function test_updating_an_entry_excludes_itself_from_its_own_conflict_check(): void
    {
        $entry = $this->timetable->createEntry($this->dto(['room' => 'Lab 1']));

        // Re-saving the same entry with the same room must not conflict
        // with itself.
        $updated = $this->timetable->updateEntry($entry, $this->dto(['room' => 'Lab 1', 'subjectId' => $this->physics->id]));

        $this->assertEquals($this->physics->id, $updated->subject_id);
    }

    public function test_updating_into_a_real_conflict_with_another_entry_is_still_rejected(): void
    {
        $this->timetable->createEntry($this->dto(['classId' => $this->classA->id, 'teacherId' => $this->teacherA->id]));
        $entryB = $this->timetable->createEntry($this->dto(['classId' => $this->classB->id, 'teacherId' => $this->teacherB->id, 'subjectId' => $this->physics->id]));

        $this->expectException(TimetableException::class);
        $this->timetable->updateEntry($entryB, $this->dto(['classId' => $this->classB->id, 'teacherId' => $this->teacherA->id, 'subjectId' => $this->physics->id]));
    }

    public function test_deleting_an_entry_frees_its_slot(): void
    {
        $entry = $this->timetable->createEntry($this->dto(['teacherId' => $this->teacherA->id]));
        $this->timetable->deleteEntry($entry);

        $again = $this->timetable->createEntry($this->dto(['teacherId' => $this->teacherA->id, 'subjectId' => $this->physics->id]));

        $this->assertDatabaseHas('timetable_entries', ['id' => $again->id]);
        $this->assertDatabaseMissing('timetable_entries', ['id' => $entry->id]);
    }

    public function test_weekly_for_class_groups_by_weekday_and_includes_whole_class_entries_for_a_stream_view(): void
    {
        $stream = Stream::create(['class_id' => $this->classA->id, 'name' => 'Science', 'capacity' => 30, 'is_active' => true]);
        $wholeClassEntry = $this->timetable->createEntry($this->dto(['teacherId' => $this->teacherA->id]));

        $schedule = $this->timetable->weeklyForClass($this->classA->id, $this->term->id, $stream->id);

        $this->assertTrue($schedule->has(1));
        $this->assertTrue($schedule->get(1)->contains('id', $wholeClassEntry->id));
    }

    public function test_weekly_for_teacher_spans_every_class_they_teach(): void
    {
        $this->timetable->createEntry($this->dto(['classId' => $this->classA->id, 'teacherId' => $this->teacherA->id, 'weekday' => 1]));
        $this->timetable->createEntry($this->dto(['classId' => $this->classB->id, 'teacherId' => $this->teacherA->id, 'periodId' => $this->period2->id, 'weekday' => 1]));

        $schedule = $this->timetable->weeklyForTeacher($this->teacherA->id, $this->term->id);

        $this->assertCount(2, $schedule->get(1));
    }
}
