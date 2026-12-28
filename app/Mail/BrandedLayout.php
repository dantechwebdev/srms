<?php

namespace App\Mail;

/**
 * Shared plain, professional HTML shell for notification mailables.
 * Inline styles only (mail clients strip stylesheets); every dynamic
 * value passed in must already be escaped by the caller.
 */
class BrandedLayout
{
    public static function wrap(string $schoolName, ?string $logoUrl, string $heading, string $bodyHtml): string
    {
        $logo = $logoUrl
            ? '<img src="'.e($logoUrl).'" alt="" style="max-height:56px;margin-bottom:12px;">'
            : '';

        return '<!DOCTYPE html><html><body style="margin:0;padding:24px;background:#f4f4f5;'
            .'font-family:Arial,Helvetica,sans-serif;color:#1f2937;">'
            .'<div style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #e5e7eb;'
            .'border-radius:8px;padding:32px;">'
            .$logo
            .'<p style="margin:0 0 4px;font-size:13px;letter-spacing:.08em;text-transform:uppercase;color:#6b7280;">'
            .e($schoolName).'</p>'
            .'<h1 style="margin:0 0 16px;font-size:20px;line-height:1.3;">'.e($heading).'</h1>'
            .$bodyHtml
            .'<hr style="border:none;border-top:1px solid #e5e7eb;margin:24px 0 12px;">'
            .'<p style="margin:0;font-size:12px;color:#6b7280;">This is an automated message from '
            .e($schoolName).'. Please contact the school office if you have any questions.</p>'
            .'</div></body></html>';
    }

    /** One label/value row for a details list. Values are escaped here. */
    public static function detail(string $label, string $value): string
    {
        return '<p style="margin:0 0 8px;"><strong>'.e($label).':</strong> '.e($value).'</p>';
    }

    public static function paragraph(string $text): string
    {
        return '<p style="margin:0 0 16px;line-height:1.6;">'.e($text).'</p>';
    }
}
