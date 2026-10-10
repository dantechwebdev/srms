<?php

namespace Tests\Unit\Services;

use App\Contracts\NotificationChannel;
use App\Services\Notification\NotificationService;
use App\Services\Notification\NullNotificationChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class NotificationServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_binding_is_the_null_channel(): void
    {
        $this->assertInstanceOf(NullNotificationChannel::class, app(NotificationChannel::class));
    }

    public function test_sending_through_the_default_binding_never_throws(): void
    {
        // A fresh installation with no provider configured must keep
        // working, not crash the first time anything tries to notify
        // someone.
        $service = app(NotificationService::class);

        $service->notify('+2348012345678', 'Test message');

        $this->assertTrue(true); // reaching this line means it didn't throw
    }

    public function test_null_channel_logs_instead_of_sending(): void
    {
        Log::shouldReceive('channel')->with('stack')->andReturnSelf();
        Log::shouldReceive('info')->once()->with('[notification:null] would send', [
            'to' => '+2348012345678', 'message' => 'Test message',
        ]);

        (new NullNotificationChannel())->send('+2348012345678', 'Test message');
    }

    public function test_a_different_channel_can_be_bound_without_touching_notification_service(): void
    {
        $fake = new class implements NotificationChannel {
            public array $log = [];
            public function send(string $to, string $message): void { $this->log[] = [$to, $message]; }
            public function identifier(): string { return 'fake'; }
        };

        $this->app->instance(NotificationChannel::class, $fake);

        app(NotificationService::class)->notify('+2348012345678', 'Hello');

        $this->assertCount(1, $fake->log);
        $this->assertEquals(['+2348012345678', 'Hello'], $fake->log[0]);
    }

    public function test_notify_many_reports_sent_count_with_no_failures_on_the_null_channel(): void
    {
        $result = app(NotificationService::class)->notifyMany(
            ['+2348011111111', '+2348022222222', '+2348033333333'],
            'Broadcast message',
        );

        $this->assertEquals(3, $result['sent']);
        $this->assertEmpty($result['failed']);
    }
}
