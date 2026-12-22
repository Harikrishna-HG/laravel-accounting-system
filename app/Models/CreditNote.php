<?php

namespace App\Models;

use App\Models\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A credit note against an issued invoice. Immutable once saved; create it only
 * through App\Domain\Sales\IssueCreditNote.
 */
class CreditNote extends Model
{
    use Auditable;

    protected $fillable = [
        'credit_note_number', 'fiscal_year_id', 'invoice_id', 'client_id', 'credit_note_date', 'reason',
        'subtotal', 'discount', 'taxable', 'tax', 'total', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'credit_note_date' => 'date',
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'taxable' => 'decimal:2',
            'tax' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(CreditNoteItem::class);
    }

    protected function auditDescription(string $action, array $changed): string
    {
        return "CreditNote {$this->credit_note_number} {$action}";
    }
}
