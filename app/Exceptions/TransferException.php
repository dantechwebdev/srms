<?php

namespace App\Exceptions;

use App\Support\LevelModule;
use Exception;

class TransferException extends Exception
{
    public static function destinationClassNotAllocatedToLevel(): self
    {
        return new self('The destination class must be assigned to a school level before processing this transfer.');
    }

    public static function cannotTransferOutAlreadyTransferredStudent(): self
    {
        return new self('This '. LevelModule::currentLearnerTerm() .' has already been marked as transferred out.');
    }
}
