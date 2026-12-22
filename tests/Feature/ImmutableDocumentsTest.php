<?php

use App\Models\Client;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * Run a statement the database should refuse, inside a savepoint. PostgreSQL
 * aborts the whole surrounding transaction after an error, so without the
 * savepoint every later statement in the test would fail too, and a second
 * "refused" expectation could pass for the wrong reason.
 */
function refused(Closure $statement): Closure
{
    return fn () => DB::transaction($statement);
}

function immutableSetup($test): array
{
    (new RoleAndPermissionSeeder)->run();
    $user = User::factory()->create(['role_id' => Role::where('slug', 'super-admin')->firstOrFail()->id]);
    $client = Client::create(['name' => 'Acme', 'is_active' => true, 'balance' => 0]);

    $test->actingAs($user)->post('/accounting/invoices', [
        'client_id' => $client->id,
        'client_name' => 'Acme',
        'invoice_date' => now()->toDateString(),
        'tax_type' => 'vat',
        'items' => [['product_name' => 'Kurta', 'quantity' => 2, 'price' => 1000]],
    ])->assertRedirect();

    return [$user, Invoice::latest('id')->firstOrFail()];
}

it('has no routes to edit, update or delete an invoice', function () {
    [$user, $invoice] = immutableSetup($this);

    $this->actingAs($user)->get("/accounting/invoices/{$invoice->id}/edit")->assertNotFound();
    $this->actingAs($user)->put("/accounting/invoices/{$invoice->id}", [])->assertMethodNotAllowed();
    $this->actingAs($user)->delete("/accounting/invoices/{$invoice->id}")->assertMethodNotAllowed();

    expect(Invoice::whereKey($invoice->id)->exists())->toBeTrue();
});

it('refuses, in the database, to change what an issued invoice says', function (string $column, mixed $value) {
    [, $invoice] = immutableSetup($this);

    expect(refused(fn () => DB::table('invoices')->where('id', $invoice->id)->update([$column => $value])))
        ->toThrow(QueryException::class, 'An issued invoice cannot be changed or deleted');
})->with([
    'total' => ['total', 1],
    'tax' => ['tax', 0],
    'number' => ['invoice_number', 'INV-999999'],
    'date' => ['invoice_date', '2020-01-01'],
    'buyer' => ['client_name', 'Someone else'],
    'buyer PAN' => ['client_pan', '123456789'],
]);

it('refuses to delete or soft-delete an issued invoice', function () {
    [, $invoice] = immutableSetup($this);

    expect(refused(fn () => DB::table('invoices')->where('id', $invoice->id)->delete()))->toThrow(QueryException::class, 'An issued invoice cannot be changed or deleted')
        ->and(refused(fn () => $invoice->delete()))->toThrow(QueryException::class, 'An issued invoice cannot be changed or deleted');

    expect(Invoice::whereKey($invoice->id)->exists())->toBeTrue();
});

it('refuses to change or delete invoice lines', function () {
    [, $invoice] = immutableSetup($this);
    $item = $invoice->items()->firstOrFail();

    expect(refused(fn () => DB::table('invoice_items')->where('id', $item->id)->update(['price' => 1])))->toThrow(QueryException::class, 'An issued invoice cannot be changed or deleted')
        ->and(refused(fn () => DB::table('invoice_items')->where('id', $item->id)->delete()))->toThrow(QueryException::class, 'An issued invoice cannot be changed or deleted');
});

it('still lets payments and credit notes move the settlement columns', function () {
    [, $invoice] = immutableSetup($this);

    DB::table('invoices')->where('id', $invoice->id)->update([
        'paid_amount' => 100, 'credited_amount' => 50, 'due_amount' => 2110, 'status' => 'partial',
    ]);

    expect($invoice->fresh()->status)->toBe('partial');
});

it('refuses to change or delete an issued credit note', function () {
    [$user, $invoice] = immutableSetup($this);
    $item = $invoice->items()->firstOrFail();

    $this->actingAs($user)->post(route('accounting.invoices.credit-notes.store', $invoice), [
        'credit_note_date' => now()->toDateString(),
        'reason' => 'Damaged',
        'quantities' => [$item->id => 1],
    ])->assertRedirect();

    $note = CreditNote::firstOrFail();

    $this->actingAs($user)->get(route('accounting.credit-notes.show', $note))
        ->assertOk()->assertSee('CN-000001')->assertSee($invoice->invoice_number);
    $this->actingAs($user)->get(route('accounting.credit-notes.index'))
        ->assertOk()->assertSee('CN-000001');
    $this->actingAs($user)->get(route('accounting.invoices.show', $invoice))
        ->assertOk()->assertSee('CN-000001')->assertSee('Credited');

    expect(refused(fn () => DB::table('credit_notes')->where('id', $note->id)->update(['total' => 1])))->toThrow(QueryException::class, 'An issued credit note cannot be changed or deleted')
        ->and(refused(fn () => DB::table('credit_notes')->where('id', $note->id)->delete()))->toThrow(QueryException::class, 'An issued credit note cannot be changed or deleted')
        ->and(refused(fn () => DB::table('credit_note_items')->where('credit_note_id', $note->id)->update(['quantity' => 2])))->toThrow(QueryException::class, 'An issued credit note cannot be changed or deleted');
});

it('refuses to change, delete or extend a posted journal entry', function () {
    immutableSetup($this);
    $entry = JournalEntry::firstOrFail();
    $line = $entry->lines()->firstOrFail();

    expect(refused(fn () => DB::table('journal_lines')->where('id', $line->id)->update(['debit' => 1])))->toThrow(QueryException::class, 'Journal lines cannot be changed or deleted')
        ->and(refused(fn () => DB::table('journal_lines')->where('id', $line->id)->delete()))->toThrow(QueryException::class, 'Journal lines cannot be changed or deleted')
        ->and(refused(fn () => DB::table('journal_entries')->where('id', $entry->id)->update(['narration' => 'edited'])))->toThrow(QueryException::class, 'A posted journal entry cannot be changed or deleted')
        ->and(refused(fn () => DB::table('journal_entries')->where('id', $entry->id)->delete()))->toThrow(QueryException::class, 'A posted journal entry cannot be changed or deleted')
        ->and(refused(fn () => DB::table('journal_lines')->insert([
            'journal_entry_id' => $entry->id, 'account_id' => $line->account_id, 'debit' => 5, 'credit' => 0,
        ])))->toThrow(QueryException::class, 'Lines cannot be added to a journal entry after it is posted');
});

it('refuses, in the database, to post an unbalanced journal entry', function () {
    immutableSetup($this);
    $fiscalYearId = DB::table('fiscal_years')->value('id');
    $cash = DB::table('accounts')->where('code', '1110')->value('id');
    $sales = DB::table('accounts')->where('code', '4100')->value('id');

    $entryId = DB::table('journal_entries')->insertGetId([
        'voucher_number' => 'JV-TEST', 'fiscal_year_id' => $fiscalYearId, 'voucher_type' => 'journal',
        'entry_date' => now()->toDateString(), 'period_bs' => '2083-08', 'narration' => 'Bypassing the app',
    ]);
    DB::table('journal_lines')->insert([
        ['journal_entry_id' => $entryId, 'account_id' => $cash, 'debit' => 100, 'credit' => 0],
        ['journal_entry_id' => $entryId, 'account_id' => $sales, 'debit' => 0, 'credit' => 90],
    ]);

    expect(refused(fn () => DB::table('journal_entries')->where('id', $entryId)->update(['posted_at' => now()])))
        ->toThrow(QueryException::class, 'debits must equal its credits');
});

it('refuses a journal line with both or neither side set', function (float $debit, float $credit) {
    immutableSetup($this);
    $fiscalYearId = DB::table('fiscal_years')->value('id');
    $entryId = DB::table('journal_entries')->insertGetId([
        'voucher_number' => 'JV-TEST', 'fiscal_year_id' => $fiscalYearId, 'voucher_type' => 'journal',
        'entry_date' => now()->toDateString(), 'period_bs' => '2083-08', 'narration' => 'Bad line',
    ]);

    $cash = DB::table('accounts')->where('code', '1110')->value('id');

    expect(refused(fn () => DB::table('journal_lines')->insert([
        'journal_entry_id' => $entryId, 'account_id' => $cash, 'debit' => $debit, 'credit' => $credit,
    ])))->toThrow(QueryException::class, 'Each journal line must be either a positive debit or a positive credit');
})->with([
    'both' => [10, 10],
    'neither' => [0, 0],
    'negative' => [-10, 0],
]);
