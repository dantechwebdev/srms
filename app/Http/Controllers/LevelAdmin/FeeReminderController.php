<?php

namespace App\Http\Controllers\LevelAdmin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\SchoolClass;
use App\Services\FeeReminderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Level-admin fee reminders: bulk only, hard-scoped server-side to
 * students in the level admin's own school level. A class filter from
 * another level is rejected (403), never silently widened.
 */
class FeeReminderController extends Controller
{
    public function remindBulk(Request $request, FeeReminderService $reminders): RedirectResponse
    {
        $levelId = (int) $request->user()->school_level_id;

        $data = $request->validate([
            'term_id'  => ['nullable', 'integer', \App\Support\LevelModule::existsInModule('terms')],
            'class_id' => ['nullable', 'integer', \App\Support\LevelModule::existsInModule('school_classes')],
        ]);

        if (! empty($data['class_id'])) {
            $class = SchoolClass::findOrFail($data['class_id']);
            abort_if((int) $class->school_level_id !== $levelId, 403, 'That class is not in your school level.');
        }

        $invoices = Invoice::outstanding()
            ->with(['student.guardians', 'student.user', 'term.academicSession'])
            ->whereHas('student', function ($s) use ($levelId, $data) {
                $s->where('school_level_id', $levelId)
                    ->when($data['class_id'] ?? null, fn ($q, $classId) => $q->where('class_id', $classId));
            })
            ->when($data['term_id'] ?? null, fn ($q, $termId) => $q->where('term_id', $termId))
            ->orderBy('id')
            ->limit(FeeReminderService::MAX_BULK + 1)
            ->get();

        $counts = $reminders->sendBulk($invoices);

        return back()->with(
            FeeReminderService::summaryFlashKey($counts),
            FeeReminderService::summaryMessage($counts),
        );
    }
}
