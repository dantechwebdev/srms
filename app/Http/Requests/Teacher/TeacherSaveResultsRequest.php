<?php

namespace App\Http\Requests\Teacher;

use App\Http\Requests\Result\SaveResultsRequest;
use App\Models\ExamSession;
use App\Services\TeacherAccessService;

/**
 * Same validation rules as the admin result-entry request, but
 * authorization is object-level: the caller must be assigned to teach this
 * subject in this exam session's class (and stream, if a stream is given).
 *
 * The class is derived from the exam session itself, never trusted from
 * the request body — the client-supplied `class_id` is checked against the
 * session again by ResultService::saveResults as defence in depth.
 */
class TeacherSaveResultsRequest extends SaveResultsRequest
{
    public function authorize(): bool
    {
        $session = ExamSession::find($this->input('exam_session_id'));

        if (! $session) {
            return false;
        }

        $streamId = $this->filled('stream_id') ? (int) $this->input('stream_id') : null;

        return app(TeacherAccessService::class)
            ->canEnterResults($this->user(), $session, (int) $this->input('subject_id'), $streamId);
    }
}
