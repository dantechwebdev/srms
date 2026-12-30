<?php

namespace Tests\Feature\Teacher;

use App\Enums\ExamType;
use App\Enums\Term as TermEnum;
use App\Enums\UserRole;
use App\Models\AcademicSession;
use App\Models\BehaviourCategory;
use App\Models\BehaviourRating;
use App\Models\ExamSession;
use App\Models\GeneralRemark;
use App\Models\GradeBand;
use App\Models\GradingScale;
use App\Models\Installation;
use App\Models\ReportCard;
use App\Models\ReportCardIssue;
use App\Models\ReportTemplate;
use App\Models\Result;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Stream;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectRemark;
use App\Models\Term;
use App\Models\User;
use App\Services\GradingService;
use App\Services\ReportStudio\ReportDataProvider;
use App\Services\ReportStudio\ReportDesign;
use App\Services\ReportStudio\ReportEntitlementService;
use App\Services\ReportStudio\ReportGenerationService;
use App\Services\ReportStudio\ReportStudioRenderer;
use App\Services\ReportStudio\ReportTemplateCatalogue;
use App\Services\ReportStudio\ReportTemplateService;
use App\Services\ReportStudio\StudentReportHistoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use ZipArchive;

/**
 * Stage 2 (Phases 6–9): category gallery, module guards, simultaneous
 * module actives, personalization/editor/versioning, generation/PDF/
 * ZIP/combined, immutable archive + correction, learner history/photo,
 * premium entitlements and an end-to-end acceptance scenario.
 */
class ReportStudioStage2Test extends TestCase
{
    use RefreshDatabase;

    private SchoolLevel $nursery;
    private SchoolLevel $primary;
    private SchoolLevel $secondary;
    private User $admin;          // secondary
    private User $primaryAdmin;
    private User $nurseryAdmin;
    private SchoolClass $class;
    private Stream $stream;
    private Subject $maths;
    private ExamSession $exam;
    private Student $studentA;
    private Student $studentB;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $scale = GradingScale::create(['name' => 'Test Scale', 'is_active' => true]);
        GradeBand::create(['grading_scale_id' => $scale->id, 'min_score' => 40, 'max_score' => 100,
            'grade' => 'P', 'grade_point' => 5, 'description' => 'Pass', 'is_pass' => true]);
        GradeBand::create(['grading_scale_id' => $scale->id, 'min_score' => 0, 'max_score' => 39,
            'grade' => 'F', 'grade_point' => 1, 'description' => 'Fail', 'is_pass' => false]);
        GradingService::forgetCache();

        foreach (['nursery', 'primary', 'secondary'] as $code) {
            $this->{$code} = SchoolLevel::where('code', $code)->firstOrFail();
            $this->{$code}->update(['is_active' => true, 'initialized_at' => now()]);
        }
        $mkAdmin = fn (SchoolLevel $level) => User::factory()->create([
            'role' => UserRole::LevelAdmin, 'school_level_id' => $level->id,
            'is_active' => true, 'force_password_change' => false]);
        $this->admin = $mkAdmin($this->secondary);
        $this->primaryAdmin = $mkAdmin($this->primary);
        $this->nurseryAdmin = $mkAdmin($this->nursery);

        $session = AcademicSession::create(['name' => '2026/2027', 'start_year' => 2026,
            'end_year' => 2027, 'is_current' => true, 'school_level_id' => $this->secondary->id]);
        $term = Term::create(['academic_session_id' => $session->id, 'name' => 'First Term',
            'sequence' => 1, 'start_date' => today()->subDays(30),
            'end_date' => today()->addDays(60), 'is_current' => true]);
        $this->class = SchoolClass::factory()->create(['name' => 'JSS1',
            'school_level_id' => $this->secondary->id, 'section' => 'junior']);
        $this->stream = Stream::create(['class_id' => $this->class->id, 'name' => 'A',
            'is_active' => true, 'arm' => 'A', 'inclination' => 'General']);
        $this->maths = Subject::factory()->create(['name' => 'Mathematics', 'code' => 'MTH',
            'max_mark' => 100, 'pass_mark' => 40, 'school_level_id' => $this->secondary->id,
            'section' => 'junior']);
        DB::table('class_subjects')->insert(['class_id' => $this->class->id,
            'subject_id' => $this->maths->id, 'stream_id' => null, 'is_offered' => true,
            'created_at' => now(), 'updated_at' => now()]);
        $this->studentA = $this->student('Ada');
        $this->studentB = $this->student('Bola');
        $this->exam = ExamSession::create(['name' => 'End of Term Exam',
            'exam_type' => ExamType::EndTerm, 'term' => TermEnum::Term1, 'year' => 2026,
            'class_id' => $this->class->id, 'term_id' => $term->id,
            'academic_session_id' => $session->id, 'is_published' => false,
            'created_by' => $this->admin->id]);
        foreach ([$this->studentA, $this->studentB] as $student) {
            Result::create(['exam_session_id' => $this->exam->id, 'student_id' => $student->id,
                'subject_id' => $this->maths->id, 'class_id' => $this->class->id,
                'stream_id' => $this->stream->id, 'score' => 70, 'score_state' => 'scored',
                'ca_score' => 30, 'exam_score' => 40]);
            SubjectRemark::create(['school_level_id' => $this->secondary->id,
                'exam_session_id' => $this->exam->id, 'class_id' => $this->class->id,
                'stream_id' => $this->stream->id, 'student_id' => $student->id,
                'subject_id' => $this->maths->id, 'body' => 'Strong work.', 'status' => 'submitted']);
            GeneralRemark::create(['school_level_id' => $this->secondary->id,
                'exam_session_id' => $this->exam->id, 'class_id' => $this->class->id,
                'stream_id' => $this->stream->id, 'student_id' => $student->id,
                'body' => 'Well behaved.', 'status' => 'submitted']);
        }
        $category = BehaviourCategory::withoutGlobalScope('level_module')->firstOrCreate(
            ['school_level_id' => $this->secondary->id, 'domain' => 'behavioural',
                'name' => 'Punctuality'], ['is_active' => true]);
        BehaviourRating::create(['school_level_id' => $this->secondary->id,
            'exam_session_id' => $this->exam->id, 'class_id' => $this->class->id,
            'stream_id' => $this->stream->id, 'student_id' => $this->studentA->id,
            'behaviour_category_id' => $category->id, 'rating' => 'good', 'status' => 'submitted']);
    }

    private function student(string $first): Student
    {
        return Student::factory()->create(['first_name' => $first,
            'class_id' => $this->class->id, 'stream_id' => $this->stream->id,
            'school_level_id' => $this->secondary->id, 'status' => 'active',
            'admission_date' => today()->subDays(60)]);
    }

    private function templates(): ReportTemplateService
    {
        return app(ReportTemplateService::class);
    }

    private function setPremium(bool $on): void
    {
        $installation = Installation::query()->first()
            ?? Installation::create(['installation_id' => 'test-installation']);
        $installation->forceFill(['entitlements' => $on
            ? ['plan' => 'premium', 'features' => ['report_studio_premium']]
            : ['plan' => 'free', 'features' => []]])->save();
    }

    public function test_gallery_categories_tags_and_module_compatibility(): void
    {
        $categories = ReportTemplateCatalogue::categories();
        $this->assertSame(['nursery', 'primary', 'secondary'],
            array_column($categories, 'code'));
        foreach (['nursery', 'primary', 'secondary'] as $code) {
            $entries = ReportTemplateCatalogue::forModule($code);
            $this->assertGreaterThanOrEqual(3, count($entries), "$code needs multiple templates");
            // Genuinely different designs, not colour variants.
            $structures = collect($entries)->map(fn ($e) => collect($e['design']['components'])
                ->pluck('type')->implode(','))->unique();
            $this->assertGreaterThan(1, $structures->count());
            $this->assertTrue(collect($entries)->contains(fn ($e) => $e['tier'] === 'free'));
            $this->assertTrue(collect($entries)->contains(fn ($e) => $e['tier'] === 'premium'));
        }

        $gallery = $this->templates()->gallery($this->secondary);
        $own = collect($gallery)->where('compatible', true);
        $other = collect($gallery)->where('compatible', false);
        $this->assertTrue($own->every(fn ($t) => $t['module_code'] === 'secondary'));
        $this->assertTrue($other->isNotEmpty());
        foreach ($gallery as $item) {
            $this->assertNotEmpty($item['tags']['classes']);
            $this->assertNotEmpty($item['tags']['report_type']);
            $this->assertContains($item['orientation'], ['portrait', 'landscape']);
            $this->assertContains($item['tier'], ['free', 'premium']);
        }
        // Category filtering is by module_code.
        $this->assertCount(3, collect($gallery)->where('module_code', 'nursery'));
        $this->assertCount(3, collect($gallery)->where('module_code', 'primary'));

        // Gallery page renders for the module admin.
        $this->actingAs($this->admin)->get('/admin/report-studio')->assertOk();
        // Real rendered preview, not a colour swatch.
        $this->actingAs($this->admin)
            ->get('/admin/report-studio/preview?system_key=secondary_academic&mode=sample')
            ->assertOk()->assertSee('Ada Sample')->assertSee('Mathematics');
        $this->actingAs($this->admin)
            ->get('/admin/report-studio/preview?mode=blank')
            ->assertOk()->assertSee('Preview warnings');
    }

    public function test_cross_module_activation_refused_and_simultaneous_actives(): void
    {
        $service = $this->templates();
        $secondaryTemplates = $service->ensureSystemTemplates($this->secondary);
        $primaryTemplates = $service->ensureSystemTemplates($this->primary);
        $nurseryTemplates = $service->ensureSystemTemplates($this->nursery);

        // Cross-module activation refused server-side (service + HTTP).
        try {
            $service->activate($this->admin, $primaryTemplates->first());
            $this->fail('Cross-module activation must be refused.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('another module', $e->errors()['template'][0]);
        }
        $this->actingAs($this->admin)
            ->post('/admin/report-studio/templates/'.$primaryTemplates->first()->id.'/activate')
            ->assertNotFound(); // cross-module records are invisible (LevelScoped)

        // Simultaneous actives: one per module, none deactivates another.
        $service->activate($this->nurseryAdmin,
            $nurseryTemplates->firstWhere('tier', 'free'));
        $service->activate($this->primaryAdmin,
            $primaryTemplates->firstWhere('tier', 'free'));
        $service->activate($this->admin,
            $secondaryTemplates->firstWhere('tier', 'free'));
        foreach ([$this->nursery, $this->primary, $this->secondary] as $level) {
            $this->assertSame(1, ReportTemplate::withoutGlobalScope('level_module')
                ->where('school_level_id', $level->id)->where('status', 'active')->count(),
                $level->code.' must keep its own active template');
        }
        // Re-activating within Secondary leaves Nursery/Primary untouched.
        $otherFree = $secondaryTemplates->where('tier', 'free')->last();
        if ($otherFree->id !== $service->activeTemplate($this->secondary)->id) {
            $service->activate($this->admin, $otherFree);
        }
        $this->assertSame(1, ReportTemplate::withoutGlobalScope('level_module')
            ->where('school_level_id', $this->primary->id)->where('status', 'active')->count());
    }

    public function test_personalization_editor_versioning_restore_and_field_bindings(): void
    {
        $service = $this->templates();
        $template = $service->activeTemplate($this->secondary);

        // Quick personalization is free and versioned.
        $versionBefore = $template->version;
        $personalized = $service->personalize($this->admin, $template, [
            'header_title' => 'Our Report', 'primary_color' => '#123456',
            'show_photo' => false, 'orientation' => 'landscape',
            'sections' => ['attendance' => false],
            'stamp_text' => 'Official', 'principal_signature_name' => 'Dr Head',
        ]);
        $this->assertSame($versionBefore + 1, $personalized->version);
        $design = ReportDesign::applyPersonalization($personalized->design, $personalized->personalization);
        $this->assertSame('landscape', $design['page']['orientation']);
        $this->assertFalse(collect($design['components'])->firstWhere('type', 'photo')['visible']);

        // Advanced editor is premium-gated on the free plan.
        $this->setPremium(false);
        try {
            $service->saveDesign($this->admin, $personalized, $personalized->design);
            $this->fail('Editor save must be premium-gated.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('premium', $e->errors()['design'][0]);
        }
        $this->setPremium(true);
        $edited = $personalized->design;
        $edited['components'] = array_reverse($edited['components']);
        $versionBeforeSave = $personalized->version;
        $saved = $service->saveDesign($this->admin, $personalized, $edited);
        $this->assertSame($versionBeforeSave + 1, $saved->version);

        // Duplicate (premium), restore version, restore original, archive.
        $copy = $service->duplicate($this->admin, $saved, 'My Design');
        $this->assertFalse($copy->is_system);
        $versionBeforeRestore = $saved->version;
        $restored = $service->restore($this->admin, $saved, 1);
        $this->assertGreaterThan($versionBeforeRestore, $restored->version);
        $original = $service->restore($this->admin, $restored);
        $entry = ReportTemplateCatalogue::find($original->system_key);
        $this->assertSame(
            collect($entry['design']['components'])->pluck('type')->all(),
            collect($original->design['components'])->pluck('type')->all());
        $service->archive($this->admin, $copy);
        $this->assertSame('archived', $copy->fresh()->status);

        // Mandatory components and arbitrary expressions are refused.
        $broken = $original->design;
        $broken['components'] = collect($broken['components'])
            ->reject(fn ($c) => $c['type'] === 'subject_results')->values()->all();
        $this->expectException(ValidationException::class);
        ReportDesign::validate($broken);
    }

    public function test_design_validation_rejects_unknown_bindings_and_components(): void
    {
        $template = $this->templates()->activeTemplate($this->secondary);
        $design = $template->design;
        $design['components'][] = ReportDesign::component('custom_text',
            ['text' => 'Hi {{student.password}}']);
        try {
            ReportDesign::validate($design);
            $this->fail('Unknown binding must be refused.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Unknown field binding',
                collect($e->errors())->flatten()->first());
        }
        $design['components'] = [ReportDesign::component('school_header')];
        $design['components'][] = ['id' => 'x', 'type' => 'raw_html', 'visible' => true,
            'props' => [], 'style' => []];
        $this->expectException(ValidationException::class);
        ReportDesign::validate($design);
    }

    public function test_generation_pdf_zip_combined_and_snapshot_immutability(): void
    {
        $generation = app(ReportGenerationService::class);
        $card = $generation->generate($this->admin, $this->studentA, $this->exam);
        $this->assertSame('Strong work.',
            $card->snapshot['results']['subjects'][0]['teacher_remark']);
        $this->assertSame('Well behaved.', $card->snapshot['remarks']['teacher']);
        $this->assertSame('Punctuality', $card->snapshot['behaviour'][0]['category']);
        $this->assertNotEmpty($card->snapshot['grading_legend']);
        $this->assertNotNull($card->design_snapshot);
        $this->assertTrue(app(\App\Services\ReportCard\ReportCardSnapshotService::class)->verify($card));

        $issue = $generation->publish($this->admin, $card);
        $this->assertSame('published', $card->fresh()->state->value);
        $this->assertNotNull($issue->pdf_path);
        Storage::disk('local')->assertExists($issue->pdf_path);
        $pdf = $generation->pdfBytes($card->fresh());
        $this->assertStringStartsWith('%PDF', $pdf);

        // Template change after issue never alters the issued report.
        $this->setPremium(true);
        $template = ReportTemplate::withoutGlobalScope('level_module')
            ->find($card->report_template_id);
        $changed = $template->design;
        $changed['theme']['primary'] = '#ff0000';
        $this->templates()->saveDesign($this->admin, $template, $changed);
        $this->assertSame($issue->content_hash, $issue->fresh()->content_hash);
        $this->assertNotSame('#ff0000', $issue->fresh()->design_snapshot['theme']['primary']);
        $html = app(\App\Services\ReportCard\ReportCardRendererService::class)
            ->toHtml($card->fresh());
        $this->assertStringContainsString('Ada', $html);
        $this->assertStringNotContainsString('#ff0000', $html);

        // Class generation + ZIP + combined PDF.
        $result = $generation->generateForClass($this->admin, $this->exam,
            $this->class->id, $this->stream->id);
        $cards = ReportCard::withoutGlobalScope('level_module')
            ->where('exam_session_id', $this->exam->id)->get();
        $this->assertCount(2, $cards);
        $zipPath = $generation->zipForCards($cards);
        $zip = new ZipArchive;
        $zip->open($zipPath);
        $this->assertSame(2, $zip->numFiles);
        $zip->close();
        @unlink($zipPath);
        $combined = $generation->combinedPdf($cards);
        $this->assertStringStartsWith('%PDF', $combined);

        // Dynamic table: many subjects, long names, missing scores.
        $data = app(ReportDataProvider::class)->sample('secondary');
        $data['results']['subjects'] = collect(range(1, 18))->map(fn ($i) => [
            'subject_name' => "Very Long Subject Name Number {$i} With Extra Words",
            'subject_code' => 'S'.$i, 'score_state' => $i === 3 ? 'missing' : 'scored',
            'raw_score' => $i === 3 ? null : 50, 'ca_score' => 20, 'exam_score' => 30,
            'grade' => 'C', 'percentage' => 50, 'points' => 3, 'remark' => 'Good',
            'teacher_remark' => null, 'max_mark' => 100, 'components' => [],
        ])->all();
        $rendered = app(ReportStudioRenderer::class)->render($template->design, $data);
        $this->assertStringContainsString('Very Long Subject Name Number 18', $rendered);
        $this->assertStringContainsString('table-header-group', $rendered);
        $warnings = app(ReportDataProvider::class)->warnings($data);
        $this->assertStringContainsString('Missing scores', implode(' ', $warnings));
    }

    public function test_correction_reason_reapprove_republish_audit(): void
    {
        $generation = app(ReportGenerationService::class);
        $card = $generation->generate($this->admin, $this->studentA, $this->exam);
        $first = $generation->publish($this->admin, $card);

        try {
            $generation->correct($this->admin, $card->fresh(), '');
            $this->fail('Correction reason is mandatory.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        Result::where('student_id', $this->studentA->id)->update(['score' => 85]);
        $second = $generation->correct($this->admin, $card->fresh(), 'Score entered wrongly.');
        $this->assertSame('superseded', $first->fresh()->status);
        $this->assertSame('issued', $second->status);
        $this->assertSame($first->id, $second->correction_of_id);
        $this->assertSame($first->content_hash, $second->previous_hash);
        $this->assertNotSame($first->content_hash, $second->content_hash);
        $this->assertSame('Score entered wrongly.', $second->correction_reason);
        $this->assertSame('published', $card->fresh()->state->value);
        $this->assertDatabaseHas('report_studio_events',
            ['action' => 'report.corrected_republished']);
    }

    public function test_student_history_isolation_and_photo_approval(): void
    {
        $generation = app(ReportGenerationService::class);
        $cardA = $generation->generate($this->admin, $this->studentA, $this->exam);
        $generation->publish($this->admin, $cardA);
        $cardB = $generation->generate($this->admin, $this->studentB, $this->exam);
        $generation->publish($this->admin, $cardB);

        $userA = User::factory()->create(['role' => UserRole::Student,
            'school_level_id' => $this->secondary->id, 'is_active' => true,
            'force_password_change' => false]);
        $this->studentA->update(['user_id' => $userA->id]);

        $history = app(StudentReportHistoryService::class)->history($this->studentA->fresh());
        $this->assertCount(1, $history['reports']);
        $this->assertTrue($history['reports'][0]['is_current']);
        $this->assertNotEmpty($history['performance_history']);

        $this->actingAs($userA)->get('/portal/reports')->assertOk();
        $this->actingAs($userA)->get('/portal/reports/'.$cardA->id)->assertOk();
        // Another learner's report is unreachable by URL manipulation.
        $this->actingAs($userA)->get('/portal/reports/'.$cardB->id)->assertForbidden();
        $this->actingAs($userA)->get('/portal/reports/'.$cardB->id.'/pdf')->assertForbidden();

        // Photo approval flow; issued snapshot photo never changes.
        app(\App\Services\SettingsService::class)->update(
            ['report_photo_approval_required' => '1'], $this->secondary->id);
        $issuedPhoto = $cardA->fresh()->snapshot['student']['photo_path'] ?? null;
        $file = UploadedFile::fake()->image('photo.jpg', 100, 100);
        $this->actingAs($userA)->post('/portal/reports/photo', ['photo' => $file])
            ->assertSessionHas('success');
        $request = \App\Models\StudentPhotoRequest::withoutGlobalScope('level_module')
            ->latest('id')->first();
        $this->assertSame('pending', $request->status);
        $this->assertNull($this->studentA->fresh()->photo_path);

        $this->actingAs($this->admin)->post(
            '/admin/report-studio/photo-requests/'.$request->id.'/decide', ['approve' => true])
            ->assertSessionHas('success');
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertNotNull($this->studentA->fresh()->photo_path);
        $this->assertSame($issuedPhoto,
            ReportCardIssue::withoutGlobalScope('level_module')
                ->where('report_card_id', $cardA->id)->first()
                ->data_snapshot['student']['photo_path'] ?? null);

        // Invalid upload refused.
        $this->actingAs($userA)->post('/portal/reports/photo', [
            'photo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors('photo');
    }

    public function test_entitlements_backend_free_never_blocked(): void
    {
        $entitlements = app(ReportEntitlementService::class);
        $this->setPremium(false);
        $caps = $entitlements->capabilities();
        $this->assertFalse($caps['premium']);
        foreach (['standard_gallery', 'quick_personalization', 'generation',
                  'pdf_export', 'student_access'] as $free) {
            $this->assertTrue($caps[$free], "$free must stay free");
        }
        foreach (['advanced_editor', 'custom_templates', 'premium_templates'] as $premium) {
            $this->assertFalse($caps[$premium]);
        }
        // Premium template activation refused; free generation still works.
        $premium = $this->templates()->ensureSystemTemplates($this->secondary)
            ->firstWhere('tier', 'premium');
        try {
            $this->templates()->activate($this->admin, $premium);
            $this->fail('Premium activation must be refused on free plan.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('premium', $e->errors()['template'][0]);
        }
        $card = app(ReportGenerationService::class)
            ->generate($this->admin, $this->studentA, $this->exam);
        $this->assertNotNull($card->id);

        $this->setPremium(true);
        $this->assertTrue($entitlements->premium());
        $this->templates()->activate($this->admin, $premium);
        $this->assertSame($premium->id,
            $this->templates()->activeTemplate($this->secondary)->id);
    }

    public function test_module_compatibility_previews(): void
    {
        $renderer = app(ReportStudioRenderer::class);
        $provider = app(ReportDataProvider::class);
        foreach (['nursery', 'primary', 'secondary'] as $code) {
            foreach (ReportTemplateCatalogue::forModule($code) as $entry) {
                $html = $renderer->render($entry['design'], $provider->sample($code));
                $this->assertStringContainsString('Ada Sample', $html, $entry['system_key']);
                $this->assertStringContainsString(
                    $entry['design']['page']['orientation'], $html);
            }
        }
        // Nursery never shows position/ranking.
        $nurseryHtml = $renderer->render(
            ReportTemplateCatalogue::forModule('nursery')[0]['design'],
            $provider->sample('nursery'));
        $this->assertStringNotContainsString('Position:', $nurseryHtml);
        // Secondary identity carries arm + inclination.
        $secondaryHtml = $renderer->render(
            ReportTemplateCatalogue::forModule('secondary')[0]['design'],
            $provider->sample('secondary'));
        $this->assertStringContainsString('Inclination', $secondaryHtml);
    }

    public function test_acceptance_end_to_end_pipeline_publish_to_student(): void
    {
        // Teacher work already complete (remarks/results above). Admin
        // personalizes, pipeline approves → stamps → publishes, which
        // generates + archives; learner then sees/downloads own report.
        $template = $this->templates()->activeTemplate($this->secondary);
        $this->templates()->personalize($this->admin, $template, [
            'header_title' => 'Terminal Report', 'stamp_text' => 'Official Stamp',
            'principal_signature_name' => 'Dr Head',
        ]);
        $prep = \App\Models\ReportCardPreparation::create([
            'exam_session_id' => $this->exam->id, 'class_id' => $this->class->id,
            'stream_id' => $this->stream->id, 'status' => 'submitted',
            'pipeline_status' => 'class_submitted']);
        $pipeline = app(\App\Services\ReportPipelineService::class);
        $pipeline->transition($this->admin, $prep, 'admin_review');
        $pipeline->transition($this->admin, $prep->fresh(), 'approved');
        $pipeline->transition($this->admin, $prep->fresh(), 'stamped');
        $pipeline->transition($this->admin, $prep->fresh(), 'published');

        $this->assertSame('published', $prep->fresh()->pipeline_status);
        $cards = ReportCard::withoutGlobalScope('level_module')
            ->where('exam_session_id', $this->exam->id)->get();
        $this->assertCount(2, $cards);
        $this->assertTrue($cards->every(fn ($c) => $c->state->value === 'published'));
        $this->assertSame(2, ReportCardIssue::withoutGlobalScope('level_module')
            ->where('status', 'issued')->count());
        $html = app(\App\Services\ReportCard\ReportCardRendererService::class)
            ->toHtml($cards->first());
        $this->assertStringContainsString('Official Stamp', $html);
        $this->assertStringContainsString('Strong work.', $html);

        // Management centre + exports over HTTP.
        $this->actingAs($this->admin)->get('/admin/report-studio/centre')->assertOk();
        $this->actingAs($this->admin)->get(
            '/admin/report-studio/export/zip?exam_session_id='.$this->exam->id
            .'&class_id='.$this->class->id.'&stream_id='.$this->stream->id)
            ->assertOk();
        $this->actingAs($this->admin)->get(
            '/admin/report-studio/export/combined-pdf?exam_session_id='.$this->exam->id
            .'&class_id='.$this->class->id.'&stream_id='.$this->stream->id)
            ->assertOk();

        $userA = User::factory()->create(['role' => UserRole::Student,
            'school_level_id' => $this->secondary->id, 'is_active' => true,
            'force_password_change' => false]);
        $this->studentA->update(['user_id' => $userA->id]);
        $this->actingAs($userA)->get('/portal/reports')->assertOk();
        $own = $cards->firstWhere('student_id', $this->studentA->id);
        $this->actingAs($userA)->get('/portal/reports/'.$own->id.'/pdf')->assertOk();
    }
}
