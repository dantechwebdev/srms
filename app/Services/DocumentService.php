<?php

namespace App\Services;

use App\Exceptions\DocumentException;
use App\Models\Document;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Document storage. Files are written to the private `local` disk
 * (storage/app/private — never the public disk, never a web-reachable
 * path), matching exactly the pattern ReportCardPdfService already uses
 * for generated PDFs. A document is only ever served through
 * DocumentController's authorized download action, which checks
 * DocumentPolicy before streaming — never a direct storage URL.
 */
class DocumentService
{
    private const MAX_SIZE_MB = 10;
    private const ALLOWED_MIMES = [
        'application/pdf',
        'image/jpeg', 'image/png', 'image/webp',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    /**
     * @throws DocumentException
     */
    public function upload(
        UploadedFile $file,
        string  $title,
        string  $category,
        string  $visibility,
        ?string $ownerType,
        ?int    $ownerId,
        int     $uploadedBy,
    ): Document {
        if ($file->getSize() > self::MAX_SIZE_MB * 1024 * 1024) {
            throw DocumentException::fileTooLarge(self::MAX_SIZE_MB);
        }

        if (! in_array($file->getMimeType(), self::ALLOWED_MIMES, true)) {
            throw DocumentException::unsupportedType($file->getMimeType() ?? 'unknown');
        }

        $path = $file->storeAs(
            'documents/' . date('Y/m'),
            Str::uuid() . '.' . $file->getClientOriginalExtension(),
            'local',
        );

        return Document::create([
            'title'              => $title,
            'category'           => $category,
            'owner_type'         => $ownerType,
            'owner_id'           => $ownerId,
            'file_path'          => $path,
            'original_filename'  => $file->getClientOriginalName(),
            'mime_type'          => $file->getMimeType(),
            'size_bytes'         => $file->getSize(),
            'visibility'         => $visibility,
            'uploaded_by'        => $uploadedBy,
        ]);
    }

    public function delete(Document $document): void
    {
        if (Storage::disk('local')->exists($document->file_path)) {
            Storage::disk('local')->delete($document->file_path);
        }

        $document->delete();
    }

    public function streamableContents(Document $document): string
    {
        return Storage::disk('local')->get($document->file_path);
    }
}
