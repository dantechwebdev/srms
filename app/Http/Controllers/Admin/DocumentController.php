<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\DocumentException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Document\UploadDocumentRequest;
use App\Models\Document;
use App\Models\Student;
use App\Models\Teacher;
use App\Services\DocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class DocumentController extends Controller
{
    public function __construct(private readonly DocumentService $documents) {}

    public function index(Request $request): InertiaResponse
    {
        $documents = Document::with('uploadedBy')
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->get('category')))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('Documents/Index', [
            'documents' => $documents,
            'filters'   => $request->only(['category']),
        ]);
    }

    public function store(UploadDocumentRequest $request): RedirectResponse
    {
        $ownerType = match ($request->validated('owner_type')) {
            'student' => Student::class,
            'teacher' => Teacher::class,
            default   => null,
        };

        try {
            $this->documents->upload(
                file:       $request->file('file'),
                title:      $request->validated('title'),
                category:   $request->validated('category'),
                visibility: $request->validated('visibility'),
                ownerType:  $ownerType,
                ownerId:    $request->validated('owner_id'),
                uploadedBy: $request->user()->id,
            );

            return back()->with('success', 'Document uploaded.');
        } catch (DocumentException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }

    public function download(Request $request, Document $document): Response
    {
        $this->authorize('view', $document);

        $filename = $document->original_filename ?: 'document';

        // Only PDFs and images render inline; office documents download.
        // nosniff + a sandboxing CSP stop a crafted upload from being
        // reinterpreted as active HTML in this origin.
        $inline = in_array($document->mime_type, ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'], true);

        return response($this->documents->streamableContents($document), 200, [
            'Content-Type' => $document->mime_type ?: 'application/octet-stream',
            'Content-Disposition' => HeaderUtils::makeDisposition(
                $inline ? 'inline' : 'attachment',
                $filename,
                Str::ascii($filename)
            ),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    public function destroy(Document $document): RedirectResponse
    {
        $this->authorize('delete', $document);

        $this->documents->delete($document);

        return back()->with('success', 'Document removed.');
    }
}
