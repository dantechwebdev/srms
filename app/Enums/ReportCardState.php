<?php

namespace App\Enums;

enum ReportCardState: string
{
    case Draft     = 'draft';
    case Generated = 'generated';
    case Locked    = 'locked';
    case Published = 'published';
    case Revoked   = 'revoked';

    public function label(): string
    {
        return match($this) {
            self::Draft     => 'Draft',
            self::Generated => 'Generated',
            self::Locked    => 'Locked',
            self::Published => 'Published',
            self::Revoked   => 'Revoked',
        };
    }

    public function color(): string
    {
        return match($this) {
            self::Draft     => 'gray',
            self::Generated => 'blue',
            self::Locked    => 'orange',
            self::Published => 'green',
            self::Revoked   => 'red',
        };
    }

    /** Valid transitions FROM this state */
    public function allowedTransitions(): array
    {
        return match($this) {
            self::Draft     => [self::Generated],
            self::Generated => [self::Locked, self::Draft],
            self::Locked    => [self::Published, self::Generated],
            self::Published => [self::Revoked],
            // Revoked (unpublished) cards may be corrected and
            // re-generated as a new version; the published version
            // stays in the audit trail, never silently edited.
            self::Revoked   => [self::Generated],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    public function isViewable(): bool
    {
        return in_array($this, [self::Published], true);
    }

    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::Generated, self::Revoked], true);
    }
}
