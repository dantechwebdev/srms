<?php

namespace Tests\Feature\LevelModules;

use App\Enums\ExamType;
use App\Enums\ReportCardState;
use App\Enums\Term as TermEnum;
use App\Mail\FeeReminderMail;
use App\Mail\ReportCardReleasedMail;
use App\Models\AcademicSession;
use App\Models\ExamSession;
use App\Models\Invoice;
use App\Models\ReportCard;
use App\Models\Result;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use App\Services\DataExportService;
use App\Services\ReportCard\ReportCardRendererService;
use App\Services\ReportCard\ReportCardSnapshotService;
use App\Support\LevelModule;
use Database\Seeders\GradingScaleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/**
 * Terminology sweep: Nursery/Primary learners are pupils, Secondary
 * learners are students, and a genuinely unknown level is the neutral
 * "learner". Mail, printed report cards and the data export derive the
 * term from the record's own level, not from the actor.
 */
class LearnerTerminologyTest extends TestCase
{
    use RefreshDatabase;

    private SchoolLevel $primary;
    private SchoolLevel $secondary;
    private SchoolClass $primaryClass;
    private SchoolClass $secondaryClass;
    private User $admin;
    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->primary = SchoolLevel::where('code', 'primary')->firstOrFail();
        $this->secondary = SchoolLevel::where('code', 'secondary')->firstOrFail();
        $this->primaryClass = SchoolClass::factory()->create([
            'name' => 'Primary 4', 'school_level_id' => $this->primary->id, 'section' => 'general',
        ]);
        $this->secondaryClass = SchoolClass::factory()->create([
            'name' => 'JSS 2', 'school_level_id' => $this->secondary->id, 'section' => 'junior',
        ]);
        $this->admin = User::factory()->create();
    }

    private function learner(SchoolLevel $level, SchoolClass $class): Student
    {
        return Student::factory()->create([
            'school_level_id' => $level->id,
            'class_id' => $class->id,
            'status' => 'active',
        ]);
    }

    private function examSession(SchoolClass $class): ExamSession
    {
        return ExamSession::create([
            'name' => $class->name.' First Term Exam',
            'exam_type' => ExamType::EndTerm,
            'term' => TermEnum::Term1,
            'year' => 2026,
            'class_id' => $class->id,
            'is_published' => true,
            'created_by' => $this->admin->id,
        ]);
    }

    private function reportCard(Student $student, SchoolClass $class, ?array $snapshot = null): ReportCard
    {
        return ReportCard::create([
            'exam_session_id' => $this->examSession($class)->id,
            'student_id' => $student->id,
            'state' => ReportCardState::Published,
            'content_hash' => hash('sha256', 'card-'.(++$this->seq)),
            'snapshot' => $snapshot ?? ['student' => ['full_name' => $student->full_name]],
            'generated_by' => $this->admin->id,
        ]);
    }

    public function test_helper_terms_per_level_and_neutral_when_unknown(): void
    {
        $this->assertSame('pupil', LevelModule::learnerTerm('nursery'));
        $this->assertSame('pupils', LevelModule::learnerTerm('primary', true));
        $this->assertSame('student', LevelModule::learnerTerm('secondary'));
        $this->assertSame('Students', LevelModule::learnerLabel('secondary', true));
        // Unknown level: neutral, never a guess.
        $this->assertSame('learner', LevelModule::learnerTerm(null));
        $this->assertSame('learners', LevelModule::learnerTerm('unknown-code', true));
        $this->assertSame('learner', LevelModule::currentLearnerTerm());

        $primary = $this->learner($this->primary, $this->primaryClass);
        $secondary = $this->learner($this->secondary, $this->secondaryClass);
        $unassigned = Student::factory()->create(['school_level_id' => null, 'class_id' => null]);

        $this->assertSame('Pupil', LevelModule::learnerTermForStudent($primary, capitalize: true));
        $this->assertSame('students', LevelModule::learnerTermForStudent($secondary, plural: true));
        $this->assertSame('learner', LevelModule::learnerTermForStudent($unassigned));
        $this->assertSame('learner', LevelModule::learnerTermForStudent(null));
    }

    public function test_report_card_release_mail_says_pupil_for_primary_and_student_for_secondary(): void
    {
        $primaryCard = $this->reportCard(
            $this->learner($this->primary, $this->primaryClass),
            $this->primaryClass,
        );
        $primaryHtml = (new ReportCardReleasedMail($primaryCard, ['schoolName' => 'Test Academy']))->render();
        $this->assertStringContainsString('<strong>Pupil:</strong>', $primaryHtml);
        $this->assertStringContainsString('the pupil portal account', $primaryHtml);
        $this->assertStringNotContainsString('student portal', $primaryHtml);

        $secondaryCard = $this->reportCard(
            $this->learner($this->secondary, $this->secondaryClass),
            $this->secondaryClass,
        );
        $secondaryHtml = (new ReportCardReleasedMail($secondaryCard, ['schoolName' => 'Test Academy']))->render();
        $this->assertStringContainsString('<strong>Student:</strong>', $secondaryHtml);
        $this->assertStringContainsString('the student portal account', $secondaryHtml);
        $this->assertStringNotContainsString('pupil', $secondaryHtml);
    }

    public function test_fee_reminder_mail_labels_the_learner_by_level(): void
    {
        $session = AcademicSession::create([
            'name' => '2026/2027', 'start_year' => 2026, 'end_year' => 2027, 'is_current' => true,
        ]);
        $term = Term::create([
            'academic_session_id' => $session->id, 'name' => 'First Term',
            'sequence' => 1, 'is_current' => true,
        ]);

        foreach ([[$this->primary, $this->primaryClass, 'Pupil'], [$this->secondary, $this->secondaryClass, 'Student']] as [$level, $class, $label]) {
            $student = $this->learner($level, $class);
            $invoice = Invoice::create([
                'invoice_number' => 'INV-TERM-'.(++$this->seq),
                'student_id' => $student->id,
                'term_id' => $term->id,
                'total_amount' => 50000,
                'amount_paid' => 0,
                'amount_waived' => 0,
                'status' => 'unpaid',
                'due_date' => today()->addDays(7),
                'generated_by' => $this->admin->id,
            ]);

            $mail = new FeeReminderMail($invoice, ['schoolName' => 'Test Academy', 'logoUrl' => null]);
            $this->assertSame($label, $mail->learnerLabel);
            $this->assertStringContainsString('>'.$label.'</td>', $mail->render());
        }
    }

    public function test_snapshot_freezes_term_and_printed_report_uses_it(): void
    {
        $this->seed(GradingScaleSeeder::class);
        $snapshots = app(ReportCardSnapshotService::class);
        $renderer = app(ReportCardRendererService::class);

        foreach ([[$this->primary, $this->primaryClass, 'pupil', 'Pupil Information'],
                  [$this->secondary, $this->secondaryClass, 'student', 'Student Information']] as [$level, $class, $term, $heading]) {
            $student = $this->learner($level, $class);
            $session = $this->examSession($class);
            Result::create([
                'exam_session_id' => $session->id, 'student_id' => $student->id,
                'subject_id' => Subject::factory()->create([
                    'school_level_id' => $level->id, 'max_mark' => 100, 'pass_mark' => 40,
                ])->id,
                'class_id' => $class->id, 'score' => 78, 'is_absent' => false,
                'entered_by' => $this->admin->id,
            ]);
            $snapshot = $snapshots->build($student, $session);

            $this->assertSame($term, $snapshot['student']['learner_term']);
            $this->assertSame($level->id, $snapshot['student']['school_level_id']);

            $card = $this->reportCard($student, $class, $snapshot);
            $html = $renderer->toHtml($card);
            $this->assertStringContainsString($heading, $html);
        }

        // Legacy snapshot without a frozen term: neutral, not a guess
        // from live records.
        $legacy = $this->reportCard(
            $this->learner($this->primary, $this->primaryClass),
            $this->primaryClass,
            ['student' => ['full_name' => 'Legacy Learner']],
        );
        $this->assertStringContainsString('Learner Information', $renderer->toHtml($legacy));
    }

    public function test_data_export_carries_learner_term_per_record(): void
    {
        Storage::fake('local');
        $primary = $this->learner($this->primary, $this->primaryClass);
        $secondary = $this->learner($this->secondary, $this->secondaryClass);

        $zipPath = app(DataExportService::class)->export();

        $zip = new ZipArchive();
        $this->assertTrue($zip->open(Storage::disk('local')->path($zipPath)));
        $rows = collect(json_decode($zip->getFromName('students.json'), true))->keyBy('id');
        $readme = $zip->getFromName('README.txt');
        $zip->close();

        $this->assertSame('pupil', $rows[$primary->id]['learner_term']);
        $this->assertSame($this->primary->id, $rows[$primary->id]['school_level_id']);
        $this->assertSame('student', $rows[$secondary->id]['learner_term']);
        $this->assertStringContainsString('Nursery and Primary learners are', $readme);
        $this->assertStringContainsString('pupils; Secondary learners are students', $readme);
    }
}
