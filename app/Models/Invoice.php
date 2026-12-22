<?php

namespace App\Models;

use App\Domain\Platform\FiscalCalendar;
use App\Models\Traits\Auditable;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An issued tax invoice. Create it only through App\Domain\Sales\IssueInvoice.
 *
 * Once saved, the database refuses any change to what the invoice says or any
 * attempt to delete it; corrections go through a credit note. Only the
 * settlement columns (paid, credited, due, status) move afterwards.
 *
 * SoftDeletes stays so that invoices deleted before invoices became immutable
 * remain hidden; no new invoice can be soft-deleted.
 */
class Invoice extends Model
{
    use Auditable, SoftDeletes;

    protected $fillable = [
        'invoice_number', 'fiscal_year_id', 'client_id', 'client_name', 'client_phone', 'client_address',
        'client_pan', 'invoice_date', 'due_date', 'subtotal', 'discount', 'tax',
        'tax_type', 'total', 'paid_amount', 'credited_amount', 'due_amount', 'status', 'notes', 'payment_method',
    ];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date',
            'due_date' => 'date',
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'tax' => 'decimal:2',
            'total' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'credited_amount' => 'decimal:2',
            'due_amount' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        // Every invoice belongs to the fiscal year of its date; numbers are unique
        // within a fiscal year.
        static::creating(function (Invoice $invoice) {
            $invoice->fiscal_year_id ??= app(FiscalCalendar::class)->fiscalYearFor($invoice->invoice_date)->id;
        });
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    public function items()
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class);
    }

    public function scopeUnpaid($query)
    {
        return $query->where('status', 'unpaid');
    }

    public function scopeOverdue($query)
    {
        return $query->where('status', 'unpaid')->where('due_date', '<', now());
    }

    public function taxableAmount(): BigDecimal
    {
        return BigDecimal::of($this->subtotal)->minus($this->discount);
    }

    /**
     * Recompute what is still owed and the status from the total, the payments
     * received and the credit notes issued. Updates only settlement columns, the
     * ones the database allows to change on an issued invoice.
     */
    public function settle(): void
    {
        $total = BigDecimal::of($this->total);
        $paid = BigDecimal::of($this->paid_amount);
        $credited = BigDecimal::of($this->credited_amount);

        $due = $total->minus($paid)->minus($credited);
        if ($due->isNegative()) {
            $due = BigDecimal::zero();
        }

        $status = match (true) {
            $credited->isGreaterThanOrEqualTo($total) => 'returned',
            $due->isZero() => 'paid',
            $paid->isPositive() => 'partial',
            default => 'unpaid',
        };

        $this->update([
            'due_amount' => (string) $due->toScale(2),
            'status' => $status,
        ]);
    }

    public function canBeCredited(): bool
    {
        return $this->items->contains(fn (InvoiceItem $item) => $item->returnableQuantity() > 0);
    }
}
