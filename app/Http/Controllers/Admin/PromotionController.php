<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PromotionStatus;
use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Services\ClassService;
use App\Services\PromotionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PromotionController extends Controller
{
    public function __construct(
        private readonly PromotionService $promotionService,
        private readonly ClassService     $classService,
    ) {}

    public function index(): Response
    {
        return Inertia::render('Promotions/Index', [
            'classes' => $this->classService->forSelect(),
        ]);
    }

    public function bulk(Request $request): RedirectResponse
    {
        $request->validate([
            'from_class_id' => ['required', \App\Support\LevelModule::existsInModule('school_classes')],
            'to_class_id'   => ['required', \App\Support\LevelModule::existsInModule('school_classes'), 'different:from_class_id'],
            'from_year'     => ['required', 'integer', 'min:2000'],
            'to_year'       => ['required', 'integer', 'gte:from_year'],
            'remarks'       => ['nullable', 'string', 'max:500'],
        ]);

        $promotions = $this->promotionService->bulkPromote(
            fromClassId: $request->integer('from_class_id'),
            toClassId:   $request->integer('to_class_id'),
            fromYear:    $request->integer('from_year'),
            toYear:      $request->integer('to_year'),
            approvedBy:  $request->user()->id,
            remarks:     $request->get('remarks', ''),
        );

        return redirect()->route('admin.promotions.index')
            ->with('success', "{$promotions->count()} ".\App\Support\LevelModule::currentLearnerTerm()."(s) promoted successfully.");
    }

    public function single(Request $request, Student $student): RedirectResponse
    {
        $request->validate([
            'to_class_id'  => ['required', \App\Support\LevelModule::existsInModule('school_classes')],
            'to_stream_id' => ['nullable', \App\Support\LevelModule::existsInModule('streams')],
            'from_year'    => ['required', 'integer'],
            'to_year'      => ['required', 'integer', 'gte:from_year'],
            'status'       => ['required', 'in:promoted,repeated,graduated,withdrawn'],
            'remarks'      => ['nullable', 'string', 'max:500'],
        ]);

        $this->promotionService->promoteStudent(
            student:      $student,
            fromClassId:  $student->class_id,
            toClassId:    $request->integer('to_class_id'),
            fromStreamId: $student->stream_id,
            toStreamId:   $request->integer('to_stream_id') ?: null,
            fromYear:     $request->integer('from_year'),
            toYear:       $request->integer('to_year'),
            approvedBy:   $request->user()->id,
            status:       PromotionStatus::from($request->get('status')),
            remarks:      $request->get('remarks', ''),
        );

        return back()->with('success', \App\Support\LevelModule::currentLearnerTerm(capitalize: true).' promotion recorded.');
    }

    public function history(Request $request): Response
    {
        $request->validate([
            'class_id' => ['required', \App\Support\LevelModule::existsInModule('school_classes')],
            'year'     => ['nullable', 'integer'],
        ]);

        return Inertia::render('Promotions/History', [
            'promotions' => $this->promotionService->listForClass(
                $request->integer('class_id'),
                $request->integer('year') ?: null,
            ),
            'classes' => $this->classService->forSelect(),
            'filters' => $request->only(['class_id', 'year']),
        ]);
    }
}
