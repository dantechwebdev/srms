<?php

namespace App\Enums;

/**
 * Mandate Section 18's conceptual service-state progression. This enum is
 * the vocabulary the Control Center and SMS share — the SMS never
 * transitions itself between these states; the Control Center does, via
 * the provider boundary (ProviderController::setServiceStatus).
 */
enum ServiceStatus: string
{
    case Active      = 'active';
    case RenewalDue  = 'renewal_due';
    case GracePeriod = 'grace_period';
    case Suspended   = 'suspended';
    case Archived    = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Active      => 'Active',
            self::RenewalDue  => 'Renewal Due',
            self::GracePeriod => 'Grace Period',
            self::Suspended   => 'Suspended',
            self::Archived    => 'Archived / Decommissioned',
        };
    }

    /**
     * Whether ordinary school users (admin/teacher/student/parent) should
     * be able to use the application normally. Mandate Section 18 is
     * explicit that suspension must not be immediately destructive —
     * Suspended still allows read access (viewing records, exporting
     * data) even though it blocks new write activity; only Archived locks
     * the application down entirely, and even then the data itself is
     * never deleted by this transition (see DataExportService).
     */
    public function allowsNormalUse(): bool
    {
        return match ($this) {
            self::Active, self::RenewalDue, self::GracePeriod => true,
            self::Suspended, self::Archived => false,
        };
    }

    /**
     * Whether read-only access (viewing, exporting) should still work.
     * Suspended schools can still get their data out — this is what
     * "not destructive" means in practice.
     */
    public function allowsReadAccess(): bool
    {
        return $this !== self::Archived;
    }
}
