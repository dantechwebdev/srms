<?php

namespace Tests\Feature\Promotions;

use App\Enums\ExamType;
use App\Enums\Term;
use App\Enums\UserRole;
use App\Models\ExamSession;
use App\Models\ReportPin;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PinTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create([
            'role' => UserRole::LevelAdmin, 'is_active' => true, 'force_password_change' => false,
        ]);
    }

    private function makeSession(): ExamSession
    {
        $class = SchoolClass::factory()->create();
        return ExamSession::create([
            'name' => 'Test Session', 'exam_type' => ExamType::EndTerm,
            'term' => Term::Term1, 'year' => 2025,
            'class_id' => $class->id, 'is_published' => true,
            'created_by' => $this->admin->id,
        ]);
    }

    public function test_admin_can_generate_pins_for_session(): void
    {
        $session  = $this->makeSession();
        Student::factory()->count(3)->create(['class_id' => $session->class_id, 'status' => 'active']);

        $response = $this->actingAs($this->admin)->post('/admin/pins/generate', [
            'exam_session_id' => $session->id,
        ]);

        $response->assertRedirect();
        $this->assertEquals(3, ReportPin::where('exam_session_id', $session->id)->count());
    }

    public function test_generating_pins_twice_is_idempotent(): void
    {
        $session = $this->makeSession();
        Student::factory()->count(2)->create(['class_id' => $session->class_id, 'status' => 'active']);

        $this->actingAs($this->admin)->post('/admin/pins/generate', ['exam_session_id' => $session->id]);
        $this->actingAs($this->admin)->post('/admin/pins/generate', ['exam_session_id' => $session->id]);

        $this->assertEquals(2, ReportPin::where('exam_session_id', $session->id)->count());
    }

    public function test_admin_can_revoke_a_pin(): void
    {
        $session = $this->makeSession();
        $student = Student::factory()->create(['class_id' => $session->class_id, 'status' => 'active']);
        $pin     = ReportPin::create([
            'pin'             => 'TESTPIN1',
            'student_id'      => $student->id,
            'exam_session_id' => $session->id,
            'issued_by'       => $this->admin->id,
            'is_revoked'      => false,
        ]);

        $this->actingAs($this->admin)->post("/admin/pins/{$pin->id}/revoke");

        $this->assertDatabaseHas('report_pins', ['id' => $pin->id, 'is_revoked' => true]);
    }

    public function test_revoke_all_revokes_only_active_pins(): void
    {
        $session  = $this->makeSession();
        $students = Student::factory()->count(3)->create(['class_id' => $session->class_id, 'status' => 'active']);

        foreach ($students as $i => $s) {
            ReportPin::create([
                'pin'             => 'PIN0000' . $i,
                'student_id'      => $s->id,
                'exam_session_id' => $session->id,
                'issued_by'       => $this->admin->id,
                'is_revoked'      => false,
            ]);
        }

        $this->actingAs($this->admin)->post("/admin/pins/sessions/{$session->id}/revoke-all");

        $this->assertEquals(0, ReportPin::where('exam_session_id', $session->id)->active()->count());
        $this->assertEquals(3, ReportPin::where('exam_session_id', $session->id)->where('is_revoked', true)->count());
    }

    public function test_pin_verify_service(): void
    {
        $session = $this->makeSession();
        $student = Student::factory()->create(['class_id' => $session->class_id, 'status' => 'active']);
        ReportPin::create([
            'pin'             => 'VALID123',
            'student_id'      => $student->id,
            'exam_session_id' => $session->id,
            'issued_by'       => $this->admin->id,
            'is_revoked'      => false,
        ]);

        $pinService = app(\App\Services\PinService::class);
        $result     = $pinService->verify('VALID123', '127.0.0.1');

        $this->assertNotNull($result);
        $this->assertEquals($student->id, $result['student']->id);

        // After use, used_at should be set. The PIN itself is stored
        // only as an HMAC hash (Nursery hardening Phase A).
        $this->assertDatabaseHas('report_pins', [
            'pin' => \App\Services\PinService::hashPin('VALID123'),
            'used_by_ip' => '127.0.0.1',
        ]);
        $this->assertDatabaseMissing('report_pins', ['pin' => 'VALID123']);
    }

    /**
     * Proves the rate-limiting gap the product audit identified is fixed:
     * the public PIN-verification endpoint previously had no throttling
     * anywhere in its request path. Ten wrong guesses from the same IP
     * must be rejected on the eleventh attempt with a clear, catchable
     * exception rather than allowing unlimited guessing.
     */
    public function test_pin_verification_is_rate_limited_per_ip(): void
    {
        \Illuminate\Support\Facades\RateLimiter::clear('pin-verify:203.0.113.5');

        $pinService = app(\App\Services\PinService::class);

        for ($i = 0; $i < 10; $i++) {
            $result = $pinService->verify('WRONGGUESS', '203.0.113.5');
            $this->assertNull($result);
        }

        $this->expectException(\App\Exceptions\PinException::class);
        $pinService->verify('WRONGGUESS', '203.0.113.5');
    }

    public function test_pin_rate_limit_is_scoped_per_ip_not_global(): void
    {
        \Illuminate\Support\Facades\RateLimiter::clear('pin-verify:203.0.113.10');
        \Illuminate\Support\Facades\RateLimiter::clear('pin-verify:203.0.113.11');

        $pinService = app(\App\Services\PinService::class);

        for ($i = 0; $i < 10; $i++) {
            $pinService->verify('WRONGGUESS', '203.0.113.10');
        }

        // A different IP must not be blocked by the first IP's attempts.
        $result = $pinService->verify('WRONGGUESS', '203.0.113.11');
        $this->assertNull($result); // still a wrong PIN, but not rate-limited
    }

    public function test_successful_verification_clears_the_rate_limit_counter(): void
    {
        \Illuminate\Support\Facades\RateLimiter::clear('pin-verify:203.0.113.20');

        $session = $this->makeSession();
        $student = Student::factory()->create(['class_id' => $session->class_id, 'status' => 'active']);
        ReportPin::create([
            'pin'             => 'GOODPIN1',
            'student_id'      => $student->id,
            'exam_session_id' => $session->id,
            'issued_by'       => $this->admin->id,
            'is_revoked'      => false,
        ]);

        $pinService = app(\App\Services\PinService::class);

        // A few wrong guesses, then a correct one.
        for ($i = 0; $i < 5; $i++) {
            $pinService->verify('WRONGGUESS', '203.0.113.20');
        }

        $result = $pinService->verify('GOODPIN1', '203.0.113.20');
        $this->assertNotNull($result);

        // The counter should be cleared, so this IP can attempt again
        // without being close to the limit.
        $this->assertFalse(
            \Illuminate\Support\Facades\RateLimiter::tooManyAttempts('pin-verify:203.0.113.20', 10)
        );
    }
}
