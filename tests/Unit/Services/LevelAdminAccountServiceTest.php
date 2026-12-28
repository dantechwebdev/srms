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

    public function test_module_admin_account_issued_with_one_time_credentials(): void
    {
        $level = SchoolLevel::where('code', 'secondary')->firstOrFail();
        $level->update(['is_active' => true, 'initialized_at' => now()]);

        $result = app(LevelAdminAccountService::class)->create($level, 'Secondary Administrator');

        $this->assertSame(UserRole::LevelAdmin, $result->user->role);
        $this->assertSame($level->id, $result->user->school_level_id);
        $this->assertStringStartsWith('SRM-LVL-SEC-', $result->loginId);
        $this->assertSame($result->loginId, $result->user->login_id);
        $this->assertTrue($result->user->force_password_change);
        $this->assertTrue(Hash::check($result->temporaryPassword, $result->user->password));
        $this->assertNotSame($result->temporaryPassword, $result->user->password);
    }

    public function test_multiple_admins_can_be_provisioned_for_one_level(): void
    {
        $level = SchoolLevel::where('code', 'primary')->firstOrFail();
        $level->update(['is_active' => true, 'initialized_at' => now()]);
        $service = app(LevelAdminAccountService::class);
        $service->create($level, 'Primary Administrator');
        $second = $service->create($level, 'Second Primary Administrator');

        $this->assertSame($level->id, $second->user->school_level_id);
        $this->assertSame(2, \App\Models\User::where('school_level_id', $level->id)->count());
    }

    public function test_uninitialized_level_cannot_receive_a_provisioned_admin(): void
    {
        $level = SchoolLevel::where('code', 'nursery')->firstOrFail();

        $this->expectException(InvalidArgumentException::class);
        app(LevelAdminAccountService::class)->create($level, 'Nursery Administrator');
    }
}
