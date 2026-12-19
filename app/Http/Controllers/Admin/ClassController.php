<?php

namespace App\Http\Controllers\Admin;

use App\DTO\CreateClassDTO;
use App\DTO\CreateStreamDTO;
use App\DTO\UpdateClassDTO;
use App\DTO\UpdateStreamDTO;
use App\Exceptions\ClassException;
use App\Http\Controllers\Controller;
use App\Http\Requests\SchoolClass\CreateClassRequest;
use App\Http\Requests\SchoolClass\CreateStreamRequest;
use App\Http\Requests\SchoolClass\UpdateClassRequest;
use App\Http\Requests\SchoolClass\UpdateStreamRequest;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Stream;
use App\Services\ClassService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class ClassController extends Controller
{
    public function __construct(
        private readonly ClassService $classService
    ) {}

    public function index(): Response
    {
        return Inertia::render('Classes/Index', [
            'classes' => $this->classService->list(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Classes/Create', [
            'schoolLevels' => SchoolLevel::active()->orderBy('sort_order')->get(['id', 'code', 'name']),
        ]);
    }

    public function store(CreateClassRequest $request): RedirectResponse
    {
        try {
            $class = $this->classService->createClass(
                CreateClassDTO::fromRequest($request->validated())
            );

            return redirect()->route('admin.classes.show', $class)
                ->with('success', "Class '{$class->name}' created successfully.");
        } catch (ClassException|InvalidArgumentException $e) {
            return back()->withErrors(['general' => $e->getMessage()])->withInput();
        }
    }

    public function show(SchoolClass $class): Response
    {
        return Inertia::render('Classes/Show', [
            'class' => $class->load(['streams.students', 'teachers', 'subjects', 'schoolLevel']),
        ]);
    }

    public function edit(SchoolClass $class): Response
    {
        return Inertia::render('Classes/Edit', [
            'class' => $class->load(['streams', 'schoolLevel']),
            'schoolLevels' => SchoolLevel::orderBy('sort_order')->get(['id', 'code', 'name']),
        ]);
    }

    public function update(UpdateClassRequest $request, SchoolClass $class): RedirectResponse
    {
        try {
            $updated = $this->classService->updateClass(
                $class,
                UpdateClassDTO::fromRequest($request->validated())
            );

            return redirect()->route('admin.classes.show', $updated)
                ->with('success', 'Class updated successfully.');
        } catch (ClassException|InvalidArgumentException $e) {
            return back()->withErrors(['general' => $e->getMessage()])->withInput();
        }
    }

    public function destroy(SchoolClass $class): RedirectResponse
    {
        try {
            $this->classService->deleteClass($class);

            return redirect()->route('admin.classes.index')
                ->with('success', 'Class deleted.');
        } catch (ClassException|InvalidArgumentException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }

    public function toggleActive(SchoolClass $class): RedirectResponse
    {
        $updated = $this->classService->toggleActive($class);
        $state   = $updated->is_active ? 'activated' : 'deactivated';

        return back()->with('success', "Class '{$class->name}' {$state}.");
    }

    // ── Stream sub-resource ────────────────────────────────────────────────

    public function storeStream(CreateStreamRequest $request): RedirectResponse
    {
        try {
            $stream = $this->classService->createStream(
                CreateStreamDTO::fromRequest($request->validated())
            );

            return redirect()->route('admin.classes.show', $stream->class_id)
                ->with('success', "Stream '{$stream->name}' added.");
        } catch (ClassException|InvalidArgumentException $e) {
            return back()->withErrors(['general' => $e->getMessage()])->withInput();
        }
    }

    public function updateStream(UpdateStreamRequest $request, Stream $stream): RedirectResponse
    {
        try {
            $this->classService->updateStream(
                $stream,
                UpdateStreamDTO::fromRequest($request->validated())
            );

            return redirect()->route('admin.classes.show', $stream->class_id)
                ->with('success', 'Stream updated.');
        } catch (ClassException|InvalidArgumentException $e) {
            return back()->withErrors(['general' => $e->getMessage()])->withInput();
        }
    }

    public function destroyStream(Stream $stream): RedirectResponse
    {
        try {
            $classId = $stream->class_id;
            $this->classService->deleteStream($stream);

            return redirect()->route('admin.classes.show', $classId)
                ->with('success', 'Stream removed.');
        } catch (ClassException|InvalidArgumentException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }
}
