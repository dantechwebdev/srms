<?php

namespace App\Exceptions;

use Exception;

class FeeException extends Exception
{
    public static function noFeeStructureForClass(string $className, string $termName): self
    {
        return new self("No fee structure has been configured for {$className} in {$termName}.");
    }

    public static function invoiceAlreadyExists(string $studentName, string $termName): self
    {
        return new self("{$studentName} already has an invoice for {$termName}.");
    }

    public static function paymentExceedsBalance(string $amount, string $balance): self
    {
        return new self("Payment of {$amount} exceeds the outstanding balance of {$balance}.");
    }

    public static function cannotVoidWithoutReason(): self
    {
        return new self('A reason is required to void a payment.');
    }

    public static function waiverExceedsBalance(string $amount, string $balance): self
    {
        return new self("Waiver of {$amount} exceeds the outstanding balance of {$balance}.");
    }

    public static function expenseAlreadyDecided(string $status): self
    {
        return new self("This expense has already been {$status} and cannot be decided again.");
    }
}
