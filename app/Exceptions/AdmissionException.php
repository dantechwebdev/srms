<?php

namespace App\Exceptions;

use Exception;

class AdmissionException extends Exception
{
    public static function alreadyDecided(string $status): self
    {
        return new self("This application has already been {$status} and cannot be decided again.");
    }

    public static function intendedClassNotAllocatedToLevel(): self
    {
        return new self('The intended class must be assigned to an active school level before admission.');
    }

    public static function cannotApproveWithoutClass(): self
    {
        return new self('An intended class must be set before an application can be admitted.');
    }
}
