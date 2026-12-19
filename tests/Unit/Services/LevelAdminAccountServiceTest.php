<?php

namespace Tests\Unit\Services;

use App\Enums\UserRole;
use App\Models\SchoolLevel;
use App\Services\LevelAdminAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use Tests\TestCase;

class LevelAdminAccountServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_issue_one_level_admin_account_with_one_time_credentials(): void
    {
        $level = SchoolLevel::where('code', 'secondary')->firstOrFail();
        $level->update(['is_active' => true]);

        $result = app(LevelAdminAccountService::class)->create($level, 'Secondary Administrator');

        $this->assertSame(UserRole::LevelAdmin, $result->user->role);
        $this->assertSame($level->id, $result->user->school_level_id);
        $this->assertStringStartsWith('SRM-LVL-SEC-', $result->loginId);
        $this->assertSame($result->loginId, $result->user->login_id);
        $this->assertTrue($result->user->force_password_change);
        $this->assertTrue(Hash::check($result->temporaryPassword, $result->user->password));
        $this->assertNotSame($result->temporaryPassword, $result->user->password);
    }

    public function test_only_one_level_admin_can_be_assigned_to_a_level(): void
    {
        $level = SchoolLevel::where('code', 'primary')->firstOrFail();
        $level->update(['is_active' => true]);
        $service = app(LevelAdminAccountService::class);
        $service->create($level, 'Primary Administrator');

        $this->expectException(InvalidArgumentException::class);
        $service->create($level, 'Second Primary Administrator');
    }

    public function test_inactive_level_cannot_receive_a_level_admin(): void
    {
        $level = SchoolLevel::where('code', 'nursery')->firstOrFail();

        $this->expectException(InvalidArgumentException::class);
        app(LevelAdminAccountService::class)->create($level, 'Nursery Administrator');
    }
}
