<?php

namespace App\Exceptions;

use Exception;

class TransferException extends Exception
{
    public static function cannotTransferOutAlreadyTransferredStudent(): self
    {
        return new self('This student has already been marked as transferred out.');
    }
}
