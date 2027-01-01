<?php

use App\Models\Expense;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RoleAndPermissionSeeder)->run();
});

function accountWithRole(string $slug): User
{
    return User::factory()->create(['role_id' => Role::where('slug', $slug)->firstOrFail()->id]);
}

// =========================================================================
// users.manage alone must not lead to roles.manage.
// =========================================================================

it('stops an admin from making anyone a super admin', function () {
    $admin = accountWithRole('admin');
    $superAdminRole = Role::where('slug', 'super-admin')->firstOrFail();

    $this->actingAs($admin)->put("/dashboard/users/{$admin->id}", [
        'name' => $admin->name, 'email' => $admin->email, 'role_id' => $superAdminRole->id,
    ])->assertForbidden();

    $this->actingAs($admin)->post('/dashboard/users', [
        'name' => 'New', 'email' => 'new@example.com', 'role_id' => $superAdminRole->id,
        'password' => 'password123', 'password_confirmation' => 'password123',
    ])->assertForbidden();

    expect($admin->fresh()->hasRole('admin'))->toBeTrue()
        ->and(User::where('email', 'new@example.com')->exists())->toBeFalse();
});

it('stops an admin from taking over or deleting a super admin', function () {
    $superAdmin = accountWithRole('super-admin');
    $this->actingAs(accountWithRole('admin'));

    $this->get("/dashboard/users/{$superAdmin->id}/edit")->assertForbidden();
    $this->put("/dashboard/users/{$superAdmin->id}", [
        'name' => 'x', 'email' => $superAdmin->email,
        'password' => 'password123', 'password_confirmation' => 'password123',
    ])->assertForbidden();
    $this->delete("/dashboard/users/{$superAdmin->id}")->assertForbidden();

    expect(Hash::check('password', $superAdmin->fresh()->password))->toBeTrue();
});

it('still lets an admin manage ordinary accounts and a super admin manage all', function () {
    $accountantRole = Role::where('slug', 'accountant')->firstOrFail();
    $superAdminRole = Role::where('slug', 'super-admin')->firstOrFail();
    $user = accountWithRole('user');

    $this->actingAs(accountWithRole('admin'))->put("/dashboard/users/{$user->id}", [
        'name' => $user->name, 'email' => $user->email, 'role_id' => $accountantRole->id,
    ])->assertRedirect('/dashboard/users');
    expect($user->fresh()->hasRole('accountant'))->toBeTrue();

    $this->actingAs(accountWithRole('super-admin'))->put("/dashboard/users/{$user->id}", [
        'name' => $user->name, 'email' => $user->email, 'role_id' => $superAdminRole->id,
    ])->assertRedirect('/dashboard/users');
    expect($user->fresh()->hasRole('super-admin'))->toBeTrue();
});

// =========================================================================
// Sign-in and password reset.
// =========================================================================

it('never keeps a failed password in the session', function () {
    $this->post('/login', ['email' => 'someone@example.com', 'password' => 'wrong-password']);

    expect(session()->getOldInput('password'))->toBeNull()
        ->and(session()->getOldInput('email'))->toBe('someone@example.com');
});

it('does not reveal a registered address through reset throttling', function () {
    Notification::fake();
    $user = User::factory()->create();

    foreach (range(1, 2) as $attempt) {
        $this->post('/forgot-password', ['email' => $user->email])
            ->assertRedirect('/login')
            ->assertSessionHas('success')
            ->assertSessionMissing('error');
    }
});

it('builds the reset link from APP_URL, not the Host header', function () {
    Notification::fake();
    config(['app.url' => 'https://books.example.com']);
    $user = User::factory()->create();

    $this->post('http://evil.test/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, fn ($notification) => str_starts_with(
        $notification->toMail($user)->actionUrl, 'https://books.example.com/reset-password/'
    ));
});

it('ends existing sessions when the password changes', function () {
    $user = accountWithRole('accountant');

    // A real sign-in, so that the account is read back from the session.
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    auth()->forgetGuards();
    $this->get('/accounting/dashboard')->assertOk();

    User::find($user->id)->update(['password' => 'AnotherPassword1']);
    auth()->forgetGuards();

    $this->get('/accounting/dashboard')->assertRedirect('/login');
});

// =========================================================================
// Receipts and seeded accounts.
// =========================================================================

it('stores receipts privately and serves them to permitted users only', function () {
    Storage::fake('local');
    Storage::fake('public');

    $this->actingAs(accountWithRole('accountant'))->post('/accounting/expenses', [
        'category' => 'Rent', 'amount' => 100, 'expense_date' => '2026-12-01',
        'receipt' => UploadedFile::fake()->create('receipt.pdf', 10, 'application/pdf'),
    ])->assertRedirect('/accounting/expenses');

    $expense = Expense::firstOrFail();
    Storage::disk('local')->assertExists($expense->receipt);
    Storage::disk('public')->assertMissing($expense->receipt);

    $this->get("/accounting/expenses/{$expense->id}/receipt")->assertOk();
    $this->actingAs(accountWithRole('auditor'))
        ->get("/accounting/expenses/{$expense->id}/receipt")->assertForbidden();
});

it('only uses the published passwords in local and testing environments', function () {
    $this->app['env'] = 'production';
    (new UserSeeder)->run();

    expect(Hash::check('Admin@123', User::where('email', 'admin@gmail.com')->firstOrFail()->password))->toBeFalse();
});
