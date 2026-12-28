<?php

namespace Tests\Unit\Services;

use App\DTO\CreateClassDTO;
use App\DTO\CreateStreamDTO;
use App\Exceptions\ClassException;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Stream;
use App\Services\ClassService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClassServiceTest extends TestCase
{
    use RefreshDatabase;

    private ClassService $service;
    private SchoolLevel $primary;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(ClassService::class);
        $this->primary = SchoolLevel::where('code', 'primary')->firstOrFail();
        $this->primary->update(['is_active' => true, 'initialized_at' => now()]);
    }

    public function test_create_class(): void
    {
        $dto   = new CreateClassDTO('JSS1', 'JSS1', $this->primary->id, 'general', 40, true);
        $class = $this->service->createClass($dto);

        $this->assertDatabaseHas('school_classes', ['name' => 'JSS1']);
        $this->assertInstanceOf(SchoolClass::class, $class);
    }

    public function test_duplicate_class_name_throws(): void
    {
        SchoolClass::factory()->create(['name' => 'JSS1']);
        $this->expectException(ClassException::class);
        $this->service->createClass(new CreateClassDTO('JSS1', null, $this->primary->id, 'general', 40, true));
    }

    public function test_create_stream(): void
    {
        $class  = SchoolClass::factory()->create();
        $dto    = new CreateStreamDTO($class->id, 'East', 40, true);
        $stream = $this->service->createStream($dto);

        $this->assertDatabaseHas('streams', ['class_id' => $class->id, 'name' => 'East']);
        $this->assertInstanceOf(Stream::class, $stream);
    }

    public function test_duplicate_stream_in_same_class_throws(): void
    {
        $class = SchoolClass::factory()->create();
        Stream::create(['class_id' => $class->id, 'name' => 'West', 'capacity' => 40, 'is_active' => true]);

        $this->expectException(ClassException::class);
        $this->service->createStream(new CreateStreamDTO($class->id, 'West', 40, true));
    }

    public function test_toggle_active(): void
    {
        $class = SchoolClass::factory()->create(['is_active' => true]);
        $this->service->toggleActive($class);
        $this->assertFalse($class->fresh()->is_active);
    }

    public function test_delete_class_with_students_throws(): void
    {
        $class = SchoolClass::factory()->create();
        \App\Models\Student::factory()->create(['class_id' => $class->id]);

        $this->expectException(ClassException::class);
        $this->service->deleteClass($class);
    }
}
