<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A balanced journal entry. Write it only through
 * App\Domain\Accounting\PostingService; once posted the database refuses any
 * change, and corrections are made with a reversal entry.
 */
class JournalEntry extends Model
{
    protected $fillable = [
        'voucher_number', 'fiscal_year_id', 'voucher_type', 'entry_date', 'period_bs',
        'source_type', 'source_id', 'narration', 'reversal_of', 'posted_by', 'posted_at',
    ];

    protected function casts(): array
    {
        return [
            'entry_date' => 'date',
            'posted_at' => 'datetime',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function reversed(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'reversal_of');
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(JournalEntry::class, 'reversal_of');
    }

    public function scopePosted(Builder $query): Builder
    {
        return $query->whereNotNull('posted_at');
    }
}
