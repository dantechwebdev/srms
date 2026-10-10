<?php

namespace App\DTO;

use Illuminate\Support\Carbon;

final readonly class RecordPaymentDTO
{
    public function __construct(
        public int    $invoiceId,
        public float  $amount,
        public string $channel,
        public ?string $gatewayReference,
        public Carbon $paidOn,
        public int    $recordedBy,
        public ?string $notes,
    ) {}

    public static function fromRequest(array $data, int $recordedBy): self
    {
        return new self(
            invoiceId:        (int) $data['invoice_id'],
            amount:            (float) $data['amount'],
            channel:           $data['channel'],
            gatewayReference:  $data['gateway_reference'] ?? null,
            paidOn:            Carbon::parse($data['paid_on']),
            recordedBy:        $recordedBy,
            notes:             $data['notes'] ?? null,
        );
    }
}
