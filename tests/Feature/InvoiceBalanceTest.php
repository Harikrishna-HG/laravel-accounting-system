<?php

use App\Models\Client;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function balanceAdmin(): User
{
    (new RoleAndPermissionSeeder)->run();

    return User::factory()->create([
        'role_id' => Role::where('slug', 'super-admin')->firstOrFail()->id,
    ]);
}

function balanceClient(string $name): Client
{
    return Client::create([
        'name' => $name,
        'is_active' => true,
        'total_purchases' => 0,
        'balance' => 0,
    ]);
}

function balancePostInvoice($test, User $user, Client $client, float $price = 200, int $quantity = 1, string $taxType = 'none', float $discount = 0): Invoice
{
    $test->actingAs($user)->post('/accounting/invoices', [
        'client_id' => $client->id,
        'client_name' => $client->name,
        'invoice_date' => now()->toDateString(),
        'discount' => $discount,
        'tax_type' => $taxType,
        'items' => [
            ['product_name' => 'Widget', 'quantity' => $quantity, 'price' => $price],
        ],
    ])->assertRedirect(route('accounting.invoices.index'));

    return Invoice::latest('id')->firstOrFail();
}

function balanceCredit($test, User $user, Invoice $invoice, int $quantity, string $reason = 'Wrong size')
{
    $item = $invoice->items()->firstOrFail();

    return $test->actingAs($user)->post(route('accounting.invoices.credit-notes.store', $invoice), [
        'credit_note_date' => now()->toDateString(),
        'reason' => $reason,
        'quantities' => [$item->id => $quantity],
    ]);
}

it('adds the invoice total to the client', function () {
    $user = balanceAdmin();
    $client = balanceClient('Acme');

    balancePostInvoice($this, $user, $client);

    $client->refresh();
    expect((float) $client->total_purchases)->toBe(200.0)
        ->and((float) $client->balance)->toBe(200.0);
});

it('takes a partial return off what the client owes and off the invoice', function () {
    $user = balanceAdmin();
    $client = balanceClient('Acme');
    $invoice = balancePostInvoice($this, $user, $client, price: 100, quantity: 4);

    balanceCredit($this, $user, $invoice, 1)->assertRedirect();

    $invoice->refresh();
    expect((float) $invoice->total)->toBe(400.0)                 // the issued invoice is unchanged
        ->and((float) $invoice->credited_amount)->toBe(100.0)
        ->and((float) $invoice->due_amount)->toBe(300.0)
        ->and($invoice->status)->toBe('unpaid')
        ->and((float) $client->fresh()->balance)->toBe(300.0)
        ->and((float) $client->fresh()->total_purchases)->toBe(300.0);
});

it('marks an invoice returned once everything on it is credited', function () {
    $user = balanceAdmin();
    $client = balanceClient('Acme');
    $invoice = balancePostInvoice($this, $user, $client, price: 100, quantity: 2);

    balanceCredit($this, $user, $invoice, 1)->assertRedirect();
    balanceCredit($this, $user, $invoice->fresh(), 1)->assertRedirect();

    $invoice->refresh();
    expect($invoice->status)->toBe('returned')
        ->and((float) $invoice->due_amount)->toBe(0.0)
        ->and((float) $client->fresh()->balance)->toBe(0.0)
        ->and(CreditNote::where('invoice_id', $invoice->id)->pluck('credit_note_number')->all())
        ->toBe(['CN-000001', 'CN-000002']);
});

it('refuses to credit more than was sold and writes nothing', function () {
    $user = balanceAdmin();
    $client = balanceClient('Acme');
    $invoice = balancePostInvoice($this, $user, $client, price: 100, quantity: 2);

    balanceCredit($this, $user, $invoice, 3)->assertSessionHasErrors('quantities');

    expect(CreditNote::count())->toBe(0)
        ->and((float) $invoice->fresh()->credited_amount)->toBe(0.0)
        ->and((float) $client->fresh()->balance)->toBe(200.0);
});

it('settles a partly paid invoice correctly when goods come back', function () {
    $user = balanceAdmin();
    $client = balanceClient('Acme');
    $invoice = balancePostInvoice($this, $user, $client, price: 100, quantity: 2);

    $this->actingAs($user)->post('/accounting/payments', [
        'invoice_id' => $invoice->id,
        'client_id' => $client->id,
        'amount' => 50,
        'payment_date' => now()->toDateString(),
    ])->assertRedirect(route('accounting.payments.index'));

    balanceCredit($this, $user, $invoice, 1)->assertRedirect();

    $invoice->refresh();
    expect((float) $invoice->paid_amount)->toBe(50.0)
        ->and((float) $invoice->credited_amount)->toBe(100.0)
        ->and((float) $invoice->due_amount)->toBe(50.0)
        ->and($invoice->status)->toBe('partial')
        ->and((float) $client->fresh()->balance)->toBe(50.0);
});

it('reverses 13 % VAT on a partial return and exactly the invoice VAT on the last one', function () {
    $user = balanceAdmin();
    $client = balanceClient('Acme');
    // 3 × 333.33 = 999.99 taxable, VAT 130.00 (129.9987 rounded)
    $invoice = balancePostInvoice($this, $user, $client, price: 333.33, quantity: 3, taxType: 'vat');

    expect((string) $invoice->tax)->toBe('130.00')
        ->and((string) $invoice->total)->toBe('1129.99');

    balanceCredit($this, $user, $invoice, 1)->assertRedirect();
    $first = CreditNote::latest('id')->first();
    expect((string) $first->taxable)->toBe('333.33')
        ->and((string) $first->tax)->toBe('43.33');      // 13 % of 333.33 = 43.3329

    balanceCredit($this, $user, $invoice->fresh(), 2)->assertRedirect();
    $last = CreditNote::latest('id')->first();
    expect((string) $last->taxable)->toBe('666.66')
        ->and((string) $last->tax)->toBe('86.67');       // what is left of the invoice's 130.00

    $invoice->refresh();
    expect((string) $invoice->credited_amount)->toBe('1129.99')
        ->and($invoice->status)->toBe('returned');
});

it('shares the invoice discount across returned items', function () {
    $user = balanceAdmin();
    $client = balanceClient('Acme');
    $invoice = balancePostInvoice($this, $user, $client, price: 100, quantity: 4, taxType: 'vat', discount: 40);

    // Taxable 360, VAT 46.80, total 406.80. One of four units back: 90 taxable.
    balanceCredit($this, $user, $invoice, 1)->assertRedirect();

    $note = CreditNote::latest('id')->first();
    expect((string) $note->subtotal)->toBe('100.00')
        ->and((string) $note->discount)->toBe('10.00')
        ->and((string) $note->taxable)->toBe('90.00')
        ->and((string) $note->tax)->toBe('11.70')
        ->and((string) $note->total)->toBe('101.70');
});

it('rejects a credit note dated before its invoice', function () {
    $user = balanceAdmin();
    $client = balanceClient('Acme');
    $invoice = balancePostInvoice($this, $user, $client);
    $item = $invoice->items()->firstOrFail();

    $this->actingAs($user)->post(route('accounting.invoices.credit-notes.store', $invoice), [
        'credit_note_date' => now()->subDays(3)->toDateString(),
        'reason' => 'Back-dated',
        'quantities' => [$item->id => 1],
    ])->assertSessionHasErrors('quantities');

    expect(CreditNote::count())->toBe(0);
});
