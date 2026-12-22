<?php

use App\Domain\Platform\FiscalCalendar;
use App\Support\Database\RowGuards;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What a tax invoice says once issued. Only the settlement columns
     * (paid_amount, due_amount, credited_amount, status) may change afterwards,
     * as payments and credit notes arrive.
     */
    private const PRINTED_COLUMNS = [
        'invoice_number', 'fiscal_year_id', 'client_id', 'client_name', 'client_phone',
        'client_address', 'client_pan', 'invoice_date', 'due_date', 'subtotal', 'discount',
        'tax', 'tax_type', 'total', 'notes', 'payment_method', 'created_at', 'deleted_at',
    ];

    private const MESSAGE = 'An issued invoice cannot be changed or deleted; issue a credit note instead';

    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('fiscal_year_id')->nullable()->after('invoice_number')
                ->constrained()->restrictOnDelete();
            $table->decimal('credited_amount', 14, 2)->default(0)->after('paid_amount');
        });

        $this->backfillFiscalYears();

        // Numbers restart every fiscal year, so uniqueness is per fiscal year.
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique(['invoice_number']);
            $table->unique(['fiscal_year_id', 'invoice_number']);
            $table->index('invoice_number');
        });

        RowGuards::forbidColumnChanges('invoices', 'invoices_issued_immutable', self::PRINTED_COLUMNS, self::MESSAGE);
        RowGuards::forbidDelete('invoices', 'invoices_no_delete', self::MESSAGE);
        RowGuards::forbidUpdate('invoice_items', 'invoice_items_immutable', self::MESSAGE);
        RowGuards::forbidDelete('invoice_items', 'invoice_items_no_delete', self::MESSAGE);
    }

    public function down(): void
    {
        RowGuards::drop('invoice_items', 'invoice_items_no_delete');
        RowGuards::drop('invoice_items', 'invoice_items_immutable');
        RowGuards::drop('invoices', 'invoices_no_delete');
        RowGuards::drop('invoices', 'invoices_issued_immutable');

        // The foreign key goes first: MySQL/MariaDB uses the (fiscal_year_id,
        // invoice_number) unique index to back it and refuses to drop that index
        // while the key exists.
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropForeign(['fiscal_year_id']);
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique(['fiscal_year_id', 'invoice_number']);
            $table->dropIndex(['invoice_number']);
            $table->dropColumn(['fiscal_year_id', 'credited_amount']);
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->unique('invoice_number');
        });
    }

    /**
     * Existing invoices (including soft-deleted ones) get the fiscal year their
     * invoice date falls in. Runs before the guards exist.
     */
    private function backfillFiscalYears(): void
    {
        $calendar = app(FiscalCalendar::class);

        DB::table('invoices')->whereNull('fiscal_year_id')->orderBy('id')
            ->select(['id', 'invoice_date'])
            ->chunkById(500, function ($invoices) use ($calendar) {
                foreach ($invoices as $invoice) {
                    DB::table('invoices')->where('id', $invoice->id)->update([
                        'fiscal_year_id' => $calendar->fiscalYearFor($invoice->invoice_date)->id,
                    ]);
                }
            });
    }
};
