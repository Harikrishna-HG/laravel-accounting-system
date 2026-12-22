<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Nepali fiscal years run from Shrawan 1 to the last day of Ashadh.
        // Rows are created on demand by App\Domain\Platform\FiscalCalendar.
        Schema::create('fiscal_years', function (Blueprint $table) {
            $table->id();
            $table->string('name', 7)->unique();            // 2083/84
            $table->date('start_date');                     // AD date of Shrawan 1
            $table->date('end_date');                       // AD date of the last day of Ashadh
            $table->string('status', 10)->default('open');  // open, closed
            $table->timestamps();
        });

        // One counter per document type, series and fiscal year. Allocated under
        // a row lock inside the transaction that saves the document, so numbers
        // are consecutive and a rollback leaves no gap.
        Schema::create('document_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('doc_type', 40);
            $table->string('series', 20);
            $table->foreignId('fiscal_year_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('next_number')->default(1);
            $table->unsignedTinyInteger('padding')->default(6);
            $table->timestamps();

            $table->unique(['doc_type', 'series', 'fiscal_year_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_sequences');
        Schema::dropIfExists('fiscal_years');
    }
};
