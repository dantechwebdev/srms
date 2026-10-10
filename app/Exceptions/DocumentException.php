<?php

namespace App\Exceptions;

use Exception;

class DocumentException extends Exception
{
    public static function fileTooLarge(int $maxMb): self
    {
        return new self("File exceeds the maximum allowed size of {$maxMb}MB.");
    }

    public static function unsupportedType(string $mime): self
    {
        return new self("File type \"{$mime}\" is not supported.");
    }
}
