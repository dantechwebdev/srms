<?php

namespace App\Exceptions;

use Exception;

class PinException extends Exception
{
    public static function tooManyAttempts(int $availableInSeconds): self
    {
        $minutes = (int) ceil($availableInSeconds / 60);

        return new self("Too many PIN attempts. Please try again in {$minutes} minute" . ($minutes === 1 ? '' : 's') . '.');
    }
}
