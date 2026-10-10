<?php

namespace App\Exceptions;

use App\Enums\ReportCardState;
use Exception;

class ReportCardException extends Exception
{
    public static function invalidTransition(ReportCardState $from, ReportCardState $to): self
    {
        return new self("Cannot transition report card from '{$from->value}' to '{$to->value}'.");
    }

    public static function wrongState(ReportCardState $actual, ReportCardState $expected): self
    {
        return new self("Expected report card in state '{$expected->value}', but found '{$actual->value}'.");
    }

    public static function notEditable(ReportCardState $state): self
    {
        return new self("Report card in state '{$state->value}' cannot be edited or re-generated.");
    }

    public static function notPublished(): self
    {
        return new self('Only published report cards can be downloaded.');
    }

    public static function invalidDownloadToken(): self
    {
        return new self('The download link is invalid or has expired.');
    }

    public static function integrityFailure(): self
    {
        return new self('Report card integrity check failed — the snapshot has been tampered with.');
    }
}
