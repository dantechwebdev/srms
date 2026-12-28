<?php

namespace Tests\Unit\ReportCard;

use App\Enums\ExamType;
use App\Enums\ReportCardState;
use App\Enums\Term;
use App\Enums\UserRole;
use App\Models\ExamSession;
use App\Models\ReportCard;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\ReportCard\ReportCardSnapshotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportCardSnapshotTest extends TestCase
{
    use RefreshDatabase;

    public function test_hash_is_deterministic(): void
    {
        $service  = app(ReportCardSnapshotService::class);
        $snapshot = ['school' => ['name' => 'Test'], 'results' => ['mean_grade' => 'A']];

        $hash1 = $service->hash($snapshot);
        $hash2 = $service->hash($snapshot);

        $this->assertEquals($hash1, $hash2);
    }

    public function test_hash_differs_when_content_changes(): void
    {
        $service = app(ReportCardSnapshotService::class);

        $hash1 = $service->hash(['mean_grade' => 'A']);
        $hash2 = $service->hash(['mean_grade' => 'B']);

        $this->assertNotEquals($hash1, $hash2);
    }

    public function test_verify_detects_tampered_snapshot(): void
    {
        $admin   = User::factory()->create(['role' => UserRole::LevelAdmin]);
        $class   = SchoolClass::factory()->create();
        $session = ExamSession::create([
            'name' => 'Test', 'exam_type' => ExamType::EndTerm,
            'term' => Term::Term1, 'year' => 2025,
            'class_id' => $class->id, 'is_published' => true, 'created_by' => $admin->id,
        ]);
        $student = Student::factory()->create(['class_id' => $class->id, 'status' => 'active']);

        $service  = app(ReportCardSnapshotService::class);
        $snapshot = ['mean_grade' => 'A'];
        $hash     = $service->hash($snapshot);

        $card = ReportCard::create([
            'exam_session_id' => $session->id,
            'student_id'      => $student->id,
            'state'           => ReportCardState::Published,
            'snapshot'        => $snapshot,
            'content_hash'    => $hash,
            'version'         => 1,
        ]);

        $this->assertTrue($service->verify($card));

        // Tamper with the snapshot directly in DB
        $card->update(['snapshot' => ['mean_grade' => 'E']]);
        $card->refresh();

        $this->assertFalse($service->verify($card));
    }
}
