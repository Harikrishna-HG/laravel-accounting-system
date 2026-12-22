<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Business profile
    |--------------------------------------------------------------------------
    |
    | Shown on every invoice. Keep the details in the environment so the same
    | build can be deployed for a different company without a code change.
    |
    */

    'business' => [
        'name' => env('BUSINESS_NAME', env('APP_NAME', 'Accounting System')),
        'address' => env('BUSINESS_ADDRESS', 'Nepal'),
        'phone' => env('BUSINESS_PHONE', ''),
        'email' => env('BUSINESS_EMAIL', ''),
        'pan' => env('BUSINESS_PAN', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Document numbering
    |--------------------------------------------------------------------------
    |
    | Each series restarts at 000001 on Shrawan 1, the start of every Nepali
    | fiscal year, so an invoice is identified by its number and fiscal year
    | together (e.g. INV-000412, FY 2083/84). Numbers are allocated without gaps
    | by App\Domain\Platform\SequenceAllocator. Changing a series mid-year starts
    | a new sequence.
    |
    */

    'numbering' => [
        'invoice_series' => env('INVOICE_SERIES', 'INV'),
        'credit_note_series' => env('CREDIT_NOTE_SERIES', 'CN'),
        'journal_series' => env('JOURNAL_SERIES', 'JV'),
    ],

    /*
    |--------------------------------------------------------------------------
    | PDF fonts
    |--------------------------------------------------------------------------
    |
    | Mukta is bundled because it covers both Devanagari (Nepali dates and
    | names) and Latin text in a single family, so no glyph fallback is needed.
    |
    */

    'fonts' => [
        'family' => 'mukta',
        'regular' => resource_path('fonts/Mukta-Regular.ttf'),
        'bold' => resource_path('fonts/Mukta-Bold.ttf'),
    ],

];
