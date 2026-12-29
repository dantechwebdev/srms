<?php

namespace Tests\Feature\Teacher;

use App\Enums\UserRole;
use App\Http\Middleware\EnforceServiceStatus;
use App\Models\ExamSession;
use App\Models\Result;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Stream;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TeacherResultEntryDataIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_stream_scoped_teacher_only_receives_existing_results_for_assigned_stream(): void
    {
        $this->withoutMiddleware(EnforceServiceStatus::class);

        $secondary = SchoolLevel::where('code', 'secondary')->firstOrFail();
        $secondary->update(['is_active' => true, 'initialized_at' => now()]);
        $class = SchoolClass::factory()->create([
            'school_level_id' => $secondary->id, 
        ]);
        $science = Stream::create([
            'class_id' => $class->id,
            'name' => 'Science',
            'capacity' => 40,
            'is_active' => true,
        ]);
        $arts = Stream::create([
            'class_id' => $class->id,
            'name' => 'Arts',
            'capacity' => 40,
            'is_active' => true,
        ]);

        $user = User::factory()->create([
            'role' => UserRole::Teacher,
            'is_active' => true,
            'force_password_change' => false,
            'school_level_id' => $secondary->id,
        ]);
        $teacher = Teacher::factory()->create([
            'user_id' => $user->id,
            'school_level_id' => $secondary->id, 
        ]);
        $subject = Subject::factory()->create([
            'school_level_id' => $secondary->id, 
        ]);

        $scienceStudent = Student::factory()->create([
            'class_id' => $class->id,
            'stream_id' => $science->id,
            'school_level_id' => $secondary->id, 
        ]);
        $artsStudent = Student::factory()->create([
            'class_id' => $class->id,
            'stream_id' => $arts->id,
            'school_level_id' => $secondary->id, 
        ]);

        $session = ExamSession::create([
            'class_id' => $class->id,
            'name' => 'First Term Examination',
            'exam_type' => 'end_term',
            'term' => 'term_1',
            'year' => now()->year,
            'is_published' => false,
        ]);

        DB::table('teacher_subjects')->insert([
            'teacher_id' => $teacher->id,
            'subject_id' => $subject->id,
            'class_id' => $class->id,
            'stream_id' => $science->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Result::create([
            'exam_session_id' => $session->id,
            'student_id' => $scienceStudent->id,
            'subject_id' => $subject->id,
            'class_id' => $class->id,
            'stream_id' => $science->id,
            'score' => 88,
            'entered_by' => $user->id,
        ]);
        Result::create([
            'exam_session_id' => $session->id,
            'student_id' => $artsStudent->id,
            'subject_id' => $subject->id,
            'class_id' => $class->id,
            'stream_id' => $arts->id,
            'score' => 42,
            'entered_by' => $user->id,
        ]);

        $this->actingAs($user)
            ->get(route('teacher.results.entry', [
                'session' => $session->id,
                'subject_id' => $subject->id,
                'stream_id' => $science->id,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Teacher/Results/EntrySheet')
                ->has('students', 1)
                ->where('students.0.id', $scienceStudent->id)
                ->has('existing', 1)
                ->where("existing.{$scienceStudent->id}.student_id", $scienceStudent->id)
            );
    }
}
