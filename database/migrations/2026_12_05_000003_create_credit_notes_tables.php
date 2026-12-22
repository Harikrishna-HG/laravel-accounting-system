<?php

use App\Support\Database\RowGuards;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const MESSAGE = 'An issued credit note cannot be changed or deleted';

    public function up(): void
    {
        // A credit note is the only way to correct or reverse an issued invoice:
        // goods returned, or a price reduced after the sale.
        Schema::create('credit_notes', function (Blueprint $table) {
            $table->id();
            $table->string('credit_note_number', 30);
            $table->foreignId('fiscal_year_id')->constrained()->restrictOnDelete();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('credit_note_date');
            $table->string('reason');
            $table->decimal('subtotal', 14, 2);
            $table->decimal('discount', 14, 2)->default(0);
            $table->decimal('taxable', 14, 2);
            $table->decimal('tax', 14, 2)->default(0);
            $table->decimal('total', 14, 2);
            // No foreign key: a user who issued credit notes can still be removed;
            // the audit log keeps who they were.
            $table->unsignedBigInteger('created_by')->nullable()->index();
            $table->timestamps();

            $table->unique(['fiscal_year_id', 'credit_note_number']);
            $table->index('credit_note_date');
        });

        Schema::create('credit_note_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('credit_note_id')->constrained()->restrictOnDelete();
            $table->foreignId('invoice_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('product_name');
            $table->decimal('quantity', 12, 3);
            $table->decimal('price', 14, 2);
            $table->decimal('total', 14, 2);      // quantity × price, before discount
            $table->decimal('discount', 14, 2)->default(0);
            $table->decimal('taxable', 14, 2);
            $table->decimal('tax', 14, 2)->default(0);
            $table->timestamps();
        });

        RowGuards::forbidUpdate('credit_notes', 'credit_notes_immutable', self::MESSAGE);
        RowGuards::forbidDelete('credit_notes', 'credit_notes_no_delete', self::MESSAGE);
        RowGuards::forbidUpdate('credit_note_items', 'credit_note_items_immutable', self::MESSAGE);
        RowGuards::forbidDelete('credit_note_items', 'credit_note_items_no_delete', self::MESSAGE);
    }

    public function down(): void
    {
        RowGuards::drop('credit_note_items', 'credit_note_items_no_delete');
        RowGuards::drop('credit_note_items', 'credit_note_items_immutable');
        RowGuards::drop('credit_notes', 'credit_notes_no_delete');
        RowGuards::drop('credit_notes', 'credit_notes_immutable');

        Schema::dropIfExists('credit_note_items');
        Schema::dropIfExists('credit_notes');
    }
};
