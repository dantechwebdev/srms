<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\AcademicSession;
use App\Models\Attendance;
use App\Models\Document;
use App\Models\Enrollment;
use App\Models\Expense;
use App\Models\FeeCategory;
use App\Models\FeeStructure;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\ReportCard;
use App\Models\Result;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentPromotion;
use App\Models\Stream;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Term;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Mandate Section 25: "a sensible mechanism/process for authorized data
 * export and handover." A school's data is its own — this never
 * disappears on suspension, and this service is the mechanism by which an
 * admin (or Nexora, acting on the school's behalf and with their
 * agreement, through the provider boundary) can get it out at any time,
 * including while suspended (EnforceServiceStatus allows read access,
 * including this, in the Suspended state — only Archived blocks it, and
 * even then the underlying data is never deleted by reaching that state).
 *
 * Exports structured JSON, one file per table, plus the original
 * documents, all bundled into a single ZIP on the private disk.
 * Deliberately excludes anything that is a credential rather than a
 * school record: password hashes, provider credential hashes, public API
 * key hashes, and report-PIN values are never included — a school's
 * operational data is not the same thing as its authentication secrets.
 */
class DataExportService
{
    /**
     * @return string the path (on the private `local` disk) of the
     *                 generated ZIP file
     */
    public function export(): string
    {
        $exportId = now()->format('Y-m-d_His') . '_' . Str::random(6);
        $dir = "exports/{$exportId}";
        Storage::disk('local')->makeDirectory($dir);

        $this->writeTable($dir, 'students', Student::all()->map(fn (Student $s) => [
            'id' => $s->id, 'admission_number' => $s->admission_number,
            'first_name' => $s->first_name, 'last_name' => $s->last_name, 'middle_name' => $s->middle_name,
            'date_of_birth' => $s->date_of_birth, 'gender' => $s->gender, 'status' => $s->status,
            'class_id' => $s->class_id, 'stream_id' => $s->stream_id, 'admission_date' => $s->admission_date,
            'guardian_name' => $s->guardian_name, 'guardian_phone' => $s->guardian_phone,
            'guardian_email' => $s->guardian_email, 'address' => $s->address,
            'external_registration_number' => $s->external_registration_number,
        ]));

        $this->writeTable($dir, 'teachers', Teacher::all()->map(fn (Teacher $t) => [
            'id' => $t->id, 'first_name' => $t->first_name, 'last_name' => $t->last_name,
            'phone' => $t->phone, 'date_joined' => $t->date_joined, 'status' => $t->status,
            'qualification' => $t->qualification, 'external_registration_number' => $t->external_registration_number,
        ]));

        $this->writeTable($dir, 'guardians', Guardian::with('students:id')->get()->map(fn (Guardian $g) => [
            'id' => $g->id, 'first_name' => $g->first_name, 'last_name' => $g->last_name,
            'phone' => $g->phone, 'email' => $g->email, 'address' => $g->address,
            'student_ids' => $g->students->pluck('id'),
        ]));

        $this->writeTable($dir, 'classes', SchoolClass::all());
        $this->writeTable($dir, 'streams', Stream::all());
        $this->writeTable($dir, 'subjects', Subject::all());
        $this->writeTable($dir, 'academic_sessions', AcademicSession::all());
        $this->writeTable($dir, 'terms', Term::all());
        $this->writeTable($dir, 'enrollments', Enrollment::all());
        $this->writeTable($dir, 'promotions', StudentPromotion::all());
        $this->writeTable($dir, 'attendance', Attendance::all());
        $this->writeTable($dir, 'results', Result::all());
        $this->writeTable($dir, 'report_cards', ReportCard::all()->map(fn (ReportCard $r) => [
            'id' => $r->id, 'student_id' => $r->student_id, 'exam_session_id' => $r->exam_session_id,
            'state' => $r->state, 'content_hash' => $r->content_hash, 'published_at' => $r->published_at,
            'snapshot' => $r->snapshot,
        ]));
        $this->writeTable($dir, 'fee_categories', FeeCategory::all());
        $this->writeTable($dir, 'fee_structures', FeeStructure::all());
        $this->writeTable($dir, 'invoices', Invoice::all());
        $this->writeTable($dir, 'payments', Payment::all());
        $this->writeTable($dir, 'expenses', Expense::all());
        $this->writeTable($dir, 'announcements', Announcement::all());
        $this->writeTable($dir, 'documents_index', Document::all()->map(fn (Document $d) => [
            'id' => $d->id, 'title' => $d->title, 'category' => $d->category,
            'original_filename' => $d->original_filename, 'file_path' => $d->file_path,
        ]));

        $this->copyDocumentFiles($dir);

        $zipPath = $this->zip($dir, $exportId);
        Storage::disk('local')->deleteDirectory($dir);

        return $zipPath;
    }

    private function writeTable(string $dir, string $name, $rows): void
    {
        Storage::disk('local')->put("{$dir}/{$name}.json", json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    private function copyDocumentFiles(string $dir): void
    {
        Storage::disk('local')->makeDirectory("{$dir}/files");

        foreach (Document::all() as $document) {
            if (! Storage::disk('local')->exists($document->file_path)) {
                continue;
            }
            $ext = pathinfo($document->file_path, PATHINFO_EXTENSION);
            Storage::disk('local')->put(
                "{$dir}/files/document_{$document->id}.{$ext}",
                Storage::disk('local')->get($document->file_path),
            );
        }
    }

    private function zip(string $dir, string $exportId): string
    {
        $sourcePath = Storage::disk('local')->path($dir);
        $zipRelativePath = "exports/srms-export-{$exportId}.zip";
        $zipAbsolutePath = Storage::disk('local')->path($zipRelativePath);

        $zip = new ZipArchive();
        $zip->open($zipAbsolutePath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($sourcePath, \FilesystemIterator::SKIP_DOTS),
        );

        foreach ($files as $file) {
            $relativePath = substr($file->getPathname(), strlen($sourcePath) + 1);
            $zip->addFile($file->getPathname(), $relativePath);
        }

        $zip->close();

        return $zipRelativePath;
    }
}
