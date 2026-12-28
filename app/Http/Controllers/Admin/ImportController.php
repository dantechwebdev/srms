<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExamSession;
use App\Services\CsvImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Bulk CSV import hub (admin only — enforced by the admin route group).
 *
 * Flow: choose entity → download template → upload → preview (valid rows +
 * per-row errors, nothing written) → confirm (server re-validates and
 * imports only valid rows in one transaction) → summary.
 */
class ImportController extends Controller
{
    public function __construct(private readonly CsvImportService $import) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Admin/Import', $this->pageProps($request->query('entity')));
    }

    public function template(string $entity): HttpResponse
    {
        abort_unless(in_array($entity, CsvImportService::ENTITIES, true), 404);

        return response($this->import->template($entity), 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"srms-{$entity}-template.csv\"",
        ]);
    }

    public function preview(Request $request): Response|RedirectResponse
    {
        $validated = $request->validate([
            'entity'          => ['required', Rule::in(CsvImportService::ENTITIES)],
            'exam_session_id' => ['nullable', 'integer', \App\Support\LevelModule::existsInModule('exam_sessions')],
            // Extension + size guard; content is parsed as CSV regardless
            // of the client-supplied mime type.
            'file'            => ['required', 'file', 'max:5120', 'extensions:csv,txt'],
        ]);

        $parsed = $this->import->parse($request->file('file'), $validated['entity']);
        if ($parsed['error'] !== null) {
            return back()->withErrors(['file' => $parsed['error']])->withInput();
        }

        ['valid' => $valid, 'errors' => $errors] = $this->import->validate(
            $validated['entity'],
            $parsed['rows'],
            $validated['exam_session_id'] ?? null,
        );

        return Inertia::render('Admin/Import', array_merge(
            $this->pageProps($validated['entity']),
            [
                'preview' => [
                    'entity'          => $validated['entity'],
                    'exam_session_id' => $validated['exam_session_id'] ?? null,
                    'total'           => count($parsed['rows']),
                    'valid_count'     => count($valid),
                    'error_count'     => collect($errors)->pluck('row')->unique()->count(),
                    'errors'          => $errors,
                    // Raw rows round-trip for confirm; the server
                    // re-validates them, so tampering gains nothing.
                    'rows'            => $parsed['rows'],
                    'valid_rows'      => collect($valid)->map(fn ($row, $rowNo) => [
                        'row'   => $rowNo,
                        'label' => $this->rowLabel($validated['entity'], $row),
                    ])->values()->all(),
                ],
            ],
        ));
    }

    public function confirm(Request $request): Response
    {
        $validated = $request->validate([
            'entity'          => ['required', Rule::in(CsvImportService::ENTITIES)],
            'exam_session_id' => ['nullable', 'integer', \App\Support\LevelModule::existsInModule('exam_sessions')],
            'rows'            => ['required', 'array', 'min:1', 'max:' . CsvImportService::MAX_ROWS],
            'rows.*'          => ['array'],
        ]);

        // Keys arrive as strings from JSON; restore data-row numbers and
        // drop any internal fields a client may have added.
        $rows = [];
        foreach ($validated['rows'] as $rowNo => $row) {
            $clean = [];
            foreach (CsvImportService::COLUMNS[$validated['entity']] as $column) {
                $value = $row[$column] ?? null;
                $clean[$column] = is_scalar($value) && trim((string) $value) !== ''
                    ? trim((string) $value)
                    : null;
            }
            $rows[(int) $rowNo] = $clean;
        }

        $result = $this->import->import(
            $validated['entity'],
            $rows,
            $validated['exam_session_id'] ?? null,
            $request->user()->id,
        );

        return Inertia::render('Admin/Import', array_merge(
            $this->pageProps($validated['entity']),
            ['result' => array_merge($result, ['entity' => $validated['entity']])],
        ));
    }

    private function pageProps(?string $entity): array
    {
        return [
            'entity'        => in_array($entity, CsvImportService::ENTITIES, true) ? $entity : 'students',
            'columns'       => CsvImportService::COLUMNS,
            'max_rows'      => CsvImportService::MAX_ROWS,
            'exam_sessions' => ExamSession::with('class')
                ->orderByDesc('created_at')
                ->limit(50)
                ->get(['id', 'name', 'class_id', 'term', 'year', 'is_published'])
                ->map(fn ($s) => [
                    'id'           => $s->id,
                    'name'         => $s->name,
                    'class_name'   => $s->class?->name,
                    'is_published' => $s->is_published,
                ]),
            'preview'       => null,
            'result'        => null,
        ];
    }

    private function rowLabel(string $entity, array $row): string
    {
        return match ($entity) {
            'students' => trim("{$row['first_name']} {$row['last_name']}")
                . (! empty($row['class_name']) ? " · {$row['class_name']}" : ''),
            'teachers' => trim("{$row['first_name']} {$row['last_name']}") . " · {$row['email']}",
            'results'  => "{$row['admission_number']} · " . ($row['subject_code'] ?: $row['subject_name'])
                . ' · ' . ($row['_is_absent'] ? 'absent' : $row['_score']),
        };
    }
}
