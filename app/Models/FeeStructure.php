<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a class owes for one fee category in one term — the template
 * invoices are generated from. Editing a structure after invoices have
 * already been issued from it never changes those invoices: invoice_items
 * are their own stored rows, not a live join back to this table, the same
 * "snapshot, don't re-derive" discipline the report-card engine uses and
 * for the same reason (a fee change mid-term must not silently rewrite
 * what a family has already been billed).
 */
class FeeStructure extends Model
{
    use LevelScoped;

    public $levelScopeRelation = 'class';
    use HasFactory;

    protected $fillable = ['fee_category_id', 'class_id', 'term_id', 'amount', 'is_mandatory'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'is_mandatory' => 'boolean'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(FeeCategory::class, 'fee_category_id');
    }

    public function class(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }
}
