<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A payment is never edited after it's recorded — a mistaken entry is
 * corrected by soft-deleting it (FeeService::voidPayment, admin-only,
 * always with a reason) and recording a new one, never by changing the
 * amount or date in place. This keeps "how much has this student actually
 * paid, and when" reconstructable from an unbroken history rather than a
 * mutable running total that could be edited without a trace.
 */
class Payment extends Model
{
    use LevelScoped;

    public $levelScopeRelation = 'invoice.student';
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'payment_reference', 'invoice_id', 'amount', 'channel',
        'gateway_reference', 'paid_on', 'recorded_by', 'notes',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'paid_on' => 'date'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
