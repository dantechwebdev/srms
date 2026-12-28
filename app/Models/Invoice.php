<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    use LevelScoped;

    public $levelScopeRelation = 'student';
    use HasFactory;

    protected $appends = ['balance'];

    protected $fillable = [
        'invoice_number', 'student_id', 'term_id', 'total_amount',
        'amount_paid', 'amount_waived', 'status', 'due_date', 'generated_by',
        'last_reminded_at',
    ];

    protected function casts(): array
    {
        return [
            'total_amount'  => 'decimal:2',
            'amount_paid'   => 'decimal:2',
            'amount_waived' => 'decimal:2',
            'due_date'      => 'date',
            'last_reminded_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function waivers(): HasMany
    {
        return $this->hasMany(FeeWaiver::class);
    }

    public function generatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    /**
     * Outstanding balance, as a string with 2 decimal places. Deliberately
     * not bcmath: the amounts involved are school-fee sized (bounded,
     * already validated at entry), and ext-bcmath is not declared as a
     * composer requirement, so relying on it here would make this model
     * fail only on installations that happen to lack the extension.
     */
    public function getBalanceAttribute(): string
    {
        return number_format(
            (float) $this->total_amount - (float) $this->amount_paid - (float) $this->amount_waived,
            2, '.', ''
        );
    }

    public function scopeOutstanding($query)
    {
        return $query->whereIn('status', ['unpaid', 'partially_paid', 'overdue']);
    }

    public function scopeForStudent($query, int $studentId)
    {
        return $query->where('student_id', $studentId);
    }
}
