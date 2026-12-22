<?php

use App\Domain\Accounting\PostingService;
use App\Models\Account;
use App\Models\Client;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Payment;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function ledgerUser(): User
{
    (new RoleAndPermissionSeeder)->run();

    return User::factory()->create(['role_id' => Role::where('slug', 'super-admin')->firstOrFail()->id]);
}

function ledgerInvoice($test, User $user, Client $client, string $date, string $taxType = 'vat', float $price = 1000, int $quantity = 2): Invoice
{
    $test->actingAs($user)->post('/accounting/invoices', [
        'client_id' => $client->id,
        'client_name' => $client->name,
        'invoice_date' => $date,
        'tax_type' => $taxType,
        'items' => [['product_name' => 'Kurta', 'quantity' => $quantity, 'price' => $price]],
    ])->assertRedirect();

    return Invoice::latest('id')->firstOrFail();
}

/**
 * Net debit (positive) or credit (negative) on an account, optionally for one party.
 */
function ledgerBalance(string $code, ?Client $party = null): float
{
    $query = JournalLine::whereHas('entry', fn ($q) => $q->whereNotNull('posted_at'))
        ->where('account_id', Account::where('code', $code)->value('id'));

    if ($party) {
        $query->where('party_type', $party->getMorphClass())->where('party_id', $party->id);
    }

    return round((float) $query->sum('debit') - (float) $query->sum('credit'), 2);
}

function ledgerIsBalanced(): bool
{
    $posted = JournalLine::whereHas('entry', fn ($q) => $q->whereNotNull('posted_at'));

    return round((float) (clone $posted)->sum('debit') - (float) (clone $posted)->sum('credit'), 2) === 0.0;
}

it('posts an invoice as a receivable against sales and VAT', function () {
    $user = ledgerUser();
    $client = Client::create(['name' => 'Acme', 'is_active' => true, 'balance' => 0]);

    $invoice = ledgerInvoice($this, $user, $client, now()->toDateString());

    $entry = JournalEntry::where('source_type', $invoice->getMorphClass())->where('source_id', $invoice->id)->firstOrFail();

    expect($entry->voucher_type)->toBe('sales')
        ->and($entry->posted_by)->toBe($user->id)
        ->and($entry->posted_at)->not->toBeNull()
        ->and(ledgerBalance('1200', $client))->toBe(2260.0)
        ->and(ledgerBalance('4100'))->toBe(-2000.0)
        ->and(ledgerBalance('2200'))->toBe(-260.0)
        ->and(ledgerIsBalanced())->toBeTrue();
});

it('numbers invoices and vouchers consecutively within a fiscal year and restarts on Shrawan 1', function () {
    $user = ledgerUser();
    $client = Client::create(['name' => 'Acme', 'is_active' => true, 'balance' => 0]);

    $a = ledgerInvoice($this, $user, $client, '2026-12-05');   // FY 2083/84
    $b = ledgerInvoice($this, $user, $client, '2027-07-16');   // last day of FY 2083/84
    $c = ledgerInvoice($this, $user, $client, '2027-07-17');   // Shrawan 1, FY 2084/85

    expect([$a->invoice_number, $b->invoice_number, $c->invoice_number])->toBe(['INV-000001', 'INV-000002', 'INV-000001'])
        ->and([$a->fiscalYear->name, $b->fiscalYear->name, $c->fiscalYear->name])->toBe(['2083/84', '2083/84', '2084/85'])
        ->and(JournalEntry::orderBy('id')->pluck('voucher_number')->all())->toBe(['JV-000001', 'JV-000002', 'JV-000001'])
        ->and(JournalEntry::orderBy('id')->pluck('period_bs')->all())->toBe(['2083-08', '2084-03', '2084-04']);
});

it('posts a payment, then reverses and re-posts it when it is edited', function () {
    $user = ledgerUser();
    $client = Client::create(['name' => 'Acme', 'is_active' => true, 'balance' => 0]);
    $invoice = ledgerInvoice($this, $user, $client, now()->toDateString(), 'none', 100, 2);

    $this->actingAs($user)->post('/accounting/payments', [
        'invoice_id' => $invoice->id, 'client_id' => $client->id, 'amount' => 50,
        'payment_method' => 'cash', 'payment_date' => now()->toDateString(),
    ])->assertRedirect();
    $payment = Payment::latest('id')->firstOrFail();

    expect(ledgerBalance('1110'))->toBe(50.0)
        ->and(ledgerBalance('1200', $client))->toBe(150.0);

    $this->actingAs($user)->put("/accounting/payments/{$payment->id}", [
        'invoice_id' => $invoice->id, 'client_id' => $client->id, 'amount' => 80,
        'payment_method' => 'bank', 'payment_date' => now()->toDateString(),
    ])->assertRedirect();

    $entries = JournalEntry::where('source_type', $payment->getMorphClass())->where('source_id', $payment->id)->orderBy('id')->get();

    expect($entries->pluck('voucher_type')->all())->toBe(['receipt', 'reversal', 'receipt'])
        ->and($entries[1]->reversal_of)->toBe($entries[0]->id)
        ->and(ledgerBalance('1110'))->toBe(0.0)
        ->and(ledgerBalance('1130'))->toBe(80.0)
        ->and(ledgerBalance('1200', $client))->toBe(120.0)
        ->and((float) $client->fresh()->balance)->toBe(120.0)
        ->and(ledgerIsBalanced())->toBeTrue();
});

it('records an edit that does not touch the amounts without new ledger entries', function () {
    $user = ledgerUser();

    $this->actingAs($user)->post('/accounting/expenses', [
        'category' => 'Rent', 'amount' => 500, 'expense_date' => now()->toDateString(), 'payment_method' => 'cash',
    ])->assertRedirect();
    $expense = Expense::latest('id')->firstOrFail();

    $this->actingAs($user)->put("/accounting/expenses/{$expense->id}", [
        'category' => 'Rent', 'amount' => 500, 'expense_date' => now()->toDateString(), 'payment_method' => 'cash',
        'notes' => 'Mangsir rent',
    ])->assertRedirect();

    expect(JournalEntry::count())->toBe(1);
});

it('posts an expense and reverses it when it is deleted', function () {
    $user = ledgerUser();

    $this->actingAs($user)->post('/accounting/expenses', [
        'category' => 'Rent', 'amount' => 500, 'expense_date' => now()->toDateString(), 'payment_method' => 'cash',
    ])->assertRedirect();
    $expense = Expense::latest('id')->firstOrFail();

    expect(ledgerBalance('6130'))->toBe(500.0)
        ->and(ledgerBalance('1110'))->toBe(-500.0);

    $this->actingAs($user)->delete("/accounting/expenses/{$expense->id}")->assertRedirect();

    expect(ledgerBalance('6130'))->toBe(0.0)
        ->and(ledgerBalance('1110'))->toBe(0.0)
        ->and(JournalEntry::count())->toBe(2)
        ->and(ledgerIsBalanced())->toBeTrue();
});

it('keeps the books balanced and each client ledger equal to the client balance', function () {
    $user = ledgerUser();
    $acme = Client::create(['name' => 'Acme', 'is_active' => true, 'balance' => 0]);
    $zen = Client::create(['name' => 'Zen', 'is_active' => true, 'balance' => 0]);

    $one = ledgerInvoice($this, $user, $acme, now()->toDateString(), 'vat', 333.33, 3);
    ledgerInvoice($this, $user, $zen, now()->toDateString(), 'none', 250, 4);

    $this->actingAs($user)->post('/accounting/payments', [
        'invoice_id' => $one->id, 'client_id' => $acme->id, 'amount' => 500,
        'payment_method' => 'mobile', 'payment_date' => now()->toDateString(),
    ])->assertRedirect();

    $this->actingAs($user)->post(route('accounting.invoices.credit-notes.store', $one), [
        'credit_note_date' => now()->toDateString(),
        'reason' => 'Wrong size',
        'quantities' => [$one->items()->value('id') => 1],
    ])->assertRedirect();

    expect(ledgerIsBalanced())->toBeTrue()
        ->and(ledgerBalance('1200', $acme))->toBe((float) $acme->fresh()->balance)
        ->and(ledgerBalance('1200', $zen))->toBe((float) $zen->fresh()->balance)
        ->and(ledgerBalance('1140'))->toBe(500.0)
        ->and(ledgerBalance('4110'))->toBe(333.33)
        ->and(ledgerBalance('2200'))->toBe(-86.67);   // 130.00 charged − 43.33 reversed
});

it('refuses an unbalanced entry before touching the database', function () {
    ledgerUser();

    expect(fn () => app(PostingService::class)->post('journal', now(), 'Unbalanced', [
        ['account' => '1110', 'debit' => '100.00'],
        ['account' => '4100', 'credit' => '99.99'],
    ]))->toThrow(InvalidArgumentException::class);

    expect(JournalEntry::count())->toBe(0);
});

it('posts history saved before the ledger existed, once', function () {
    ledgerUser();
    $client = Client::create(['name' => 'Acme', 'is_active' => true, 'balance' => 0]);

    // Rows as the old code saved them: no journal, and float VAT a paisa off.
    $invoice = Invoice::create([
        'invoice_number' => 'INV-20261201-0001', 'client_id' => $client->id, 'client_name' => 'Acme',
        'invoice_date' => '2026-12-01', 'subtotal' => 1200.50, 'discount' => 0, 'tax' => 156.07,
        'tax_type' => 'vat', 'total' => 1356.56, 'paid_amount' => 0, 'due_amount' => 1356.56, 'status' => 'unpaid',
    ]);
    Payment::create([
        'payment_number' => 'PAY-OLD-1', 'invoice_id' => $invoice->id, 'client_id' => $client->id,
        'type' => 'incoming', 'amount' => 356.56, 'payment_method' => 'cash', 'payment_date' => '2026-12-02',
    ]);
    Expense::create([
        'expense_number' => 'EXP-OLD-1', 'category' => 'Utilities', 'amount' => 1200,
        'expense_date' => '2026-12-03', 'payment_method' => 'bank',
    ]);

    $this->artisan('accounting:post-history', ['--dry-run' => true])->assertSuccessful();
    expect(JournalEntry::count())->toBe(0);

    $this->artisan('accounting:post-history')->assertSuccessful();
    $this->artisan('accounting:post-history')->assertSuccessful();

    expect(JournalEntry::count())->toBe(3)
        ->and(ledgerIsBalanced())->toBeTrue()
        ->and(ledgerBalance('1200', $client))->toBe(1000.0)
        ->and(ledgerBalance('4210'))->toBe(0.01)        // the paisa the old float maths lost
        ->and(ledgerBalance('6120'))->toBe(1200.0);
});

it('shows posted lines on the ledger page and warns about unposted history', function () {
    $user = ledgerUser();
    $client = Client::create(['name' => 'Acme', 'is_active' => true, 'balance' => 0]);
    ledgerInvoice($this, $user, $client, now()->toDateString());

    Expense::create([
        'expense_number' => 'EXP-OLD-1', 'category' => 'Rent', 'amount' => 100, 'expense_date' => now()->toDateString(),
    ]);

    $this->actingAs($user)->get('/accounting/transactions')
        ->assertOk()
        ->assertSee('JV-000001')
        ->assertSee('1200 · ', false)
        ->assertSee('accounting:post-history');

    $sales = Account::where('code', '4100')->value('id');
    $this->actingAs($user)->get("/accounting/transactions?account_id={$sales}")
        ->assertOk()
        ->assertSee('2,000.00 Cr');
});
