<?php

namespace App\Services\ReportStudio;

use App\Models\Installation;
use Illuminate\Support\Facades\Schema;

/**
 * Premium gating for the Report Card Studio, integrated with the
 * existing Nexora entitlements stored on the installation record
 * (plan + features, written via the signed management API). No fake
 * subscriptions: premium is on only when the stored entitlements say
 * so. Essential reporting (standard gallery, quick personalization,
 * generation, PDF, learner access) is never gated.
 */
class ReportEntitlementService
{
    public const PREMIUM_FEATURES = [
        'report_studio_premium', 'report_studio', 'premium_templates',
    ];

    public function premium(): bool
    {
        if (! Schema::hasTable('installation')) {
            return false;
        }
        $stored = Installation::query()->first()?->entitlements;
        if (! is_array($stored)) {
            return false;
        }
        $plan = strtolower((string) ($stored['plan'] ?? ''));
        if (in_array($plan, ['premium', 'pro', 'professional', 'enterprise'], true)) {
            return true;
        }
        $features = is_array($stored['features'] ?? null) ? $stored['features'] : [];
        foreach ($features as $key => $value) {
            // Supports both list form ['report_studio_premium'] and
            // map form ['report_studio_premium' => true].
            $name = is_int($key) ? (string) $value : (string) $key;
            $enabled = is_int($key) ? true : (bool) $value;
            if ($enabled && in_array($name, self::PREMIUM_FEATURES, true)) {
                return true;
            }
        }

        return false;
    }

    /** Capability map for the studio UI; free capabilities always true. */
    public function capabilities(): array
    {
        $premium = $this->premium();

        return [
            'premium' => $premium,
            'standard_gallery' => true,
            'quick_personalization' => true,
            'generation' => true,
            'pdf_export' => true,
            'student_access' => true,
            'advanced_editor' => $premium,
            'custom_templates' => $premium,
            'premium_templates' => $premium,
            'premium_components' => $premium,
            'multiple_designs' => $premium,
        ];
    }
}
