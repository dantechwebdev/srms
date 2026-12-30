<?php

namespace App\Services\ReportCard;

use App\Exceptions\ReportCardException;
use App\Models\ReportCard;
use Illuminate\Support\Facades\Storage;

class ReportCardPdfService
{
    public function __construct(
        private readonly ReportCardRendererService $renderer,
    ) {}

    /**
     * Generate a PDF for a report card, store it, and return the storage path.
     * Uses dompdf (composer package) if available; falls back to HTML storage.
     *
     * @throws ReportCardException
     */
    public function generate(ReportCard $card): string
    {
        $html = $this->renderer->toHtml($card);
        $path = $this->storagePath($card);

        if (class_exists(\Dompdf\Dompdf::class)) {
            $page = $card->design_snapshot['page'] ?? [];
            $pdf = new \Dompdf\Dompdf([
                'isRemoteEnabled' => false,
                'defaultPaperSize' => strtolower($page['size'] ?? 'A4'),
                'defaultPaperOrientation' => $page['orientation'] ?? 'portrait',
            ]);
            $pdf->loadHtml($html);
            $pdf->render();
            Storage::disk('local')->put($path, $pdf->output());
        } else {
            // Fallback: store rendered HTML as the "PDF" artifact.
            // In production install dompdf: composer require dompdf/dompdf
            Storage::disk('local')->put(
                str_replace('.pdf', '.html', $path),
                $html
            );
            $path = str_replace('.pdf', '.html', $path);
        }

        return $path;
    }

    /**
     * Delete stored PDF/HTML artifact for a report card.
     */
    public function delete(ReportCard $card): void
    {
        if ($card->pdf_path && Storage::disk('local')->exists($card->pdf_path)) {
            Storage::disk('local')->delete($card->pdf_path);
        }
    }

    /**
     * Return a signed temporary URL for secure delivery.
     * Falls back to a plain internal URL when signed URLs aren't configured.
     */
    public function signedUrl(ReportCard $card, int $expiryMinutes = 60): string
    {
        $expiry = now()->addMinutes($expiryMinutes);

        // Laravel signed routes for internal delivery
        $url = route('report-cards.download', [
            'reportCard' => $card->id,
            'token'      => $this->token($card),
        ]);

        $card->update([
            'signed_url'            => $url,
            'signed_url_expires_at' => $expiry,
        ]);

        return $url;
    }

    /**
     * Verify a download token is valid and not expired.
     */
    public function verifyToken(ReportCard $card, string $token): bool
    {
        if ($card->signed_url_expires_at && $card->signed_url_expires_at->isPast()) {
            return false;
        }

        return hash_equals($this->token($card), $token);
    }

    private function storagePath(ReportCard $card): string
    {
        return sprintf(
            'report_cards/%d/%d/v%d.pdf',
            $card->exam_session_id,
            $card->student_id,
            $card->version
        );
    }

    private function token(ReportCard $card): string
    {
        return hash_hmac(
            'sha256',
            "{$card->id}|{$card->student_id}|{$card->content_hash}",
            config('app.key')
        );
    }
}
