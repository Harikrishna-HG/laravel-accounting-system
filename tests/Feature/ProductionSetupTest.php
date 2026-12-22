<?php

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

// =========================================================================
// Seeding: the demo accounts have published passwords, so production gets
// the roles only.
// =========================================================================

it('seeds roles but no demo accounts in production', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('db:seed', ['--force' => true])
        ->expectsOutputToContain('accounting:create-admin')
        ->assertSuccessful();

    expect(Role::where('slug', 'super-admin')->exists())->toBeTrue()
        ->and(User::count())->toBe(0);
});

it('still seeds the demo accounts outside production', function () {
    $this->artisan('db:seed')->assertSuccessful();

    expect(User::where('email', 'admin@gmail.com')->exists())->toBeTrue();
});

// =========================================================================
// accounting:create-admin
// =========================================================================

it('creates a super administrator from the console', function () {
    (new RoleAndPermissionSeeder)->run();

    $this->artisan('accounting:create-admin', ['--name' => 'Owner', '--email' => 'owner@example.test'])
        ->expectsQuestion('Password (at least 8 characters)', 'Kathmandu-2083')
        ->expectsQuestion('Repeat the password', 'Kathmandu-2083')
        ->assertSuccessful();

    $user = User::where('email', 'owner@example.test')->firstOrFail();

    expect($user->role->slug)->toBe('super-admin')
        ->and(Hash::check('Kathmandu-2083', $user->password))->toBeTrue()
        ->and($user->hasPermission('users.manage'))->toBeTrue();
});

it('asks for the name and email when they are not passed as options', function () {
    (new RoleAndPermissionSeeder)->run();

    $this->artisan('accounting:create-admin', ['--role' => 'accountant'])
        ->expectsQuestion('Name', 'Sita')
        ->expectsQuestion('Email', 'sita@example.test')
        ->expectsQuestion('Password (at least 8 characters)', 'Kathmandu-2083')
        ->expectsQuestion('Repeat the password', 'Kathmandu-2083')
        ->assertSuccessful();

    expect(User::where('email', 'sita@example.test')->firstOrFail()->role->slug)->toBe('accountant');
});

it('refuses a password that is too short or does not match', function (string $password, string $repeat) {
    (new RoleAndPermissionSeeder)->run();

    $this->artisan('accounting:create-admin', ['--name' => 'Owner', '--email' => 'owner@example.test'])
        ->expectsQuestion('Password (at least 8 characters)', $password)
        ->expectsQuestion('Repeat the password', $repeat)
        ->assertFailed();

    expect(User::count())->toBe(0);
})->with([
    'too short' => ['short', 'short'],
    'mismatch' => ['Kathmandu-2083', 'Kathmandu-2084'],
]);

it('refuses an email that already has an account', function () {
    (new RoleAndPermissionSeeder)->run();
    User::factory()->create(['email' => 'owner@example.test']);

    $this->artisan('accounting:create-admin', ['--name' => 'Owner', '--email' => 'owner@example.test'])
        ->expectsQuestion('Password (at least 8 characters)', 'Kathmandu-2083')
        ->expectsQuestion('Repeat the password', 'Kathmandu-2083')
        ->assertFailed();

    expect(User::count())->toBe(1);
});

it('explains that the roles must be seeded first', function () {
    $this->artisan('accounting:create-admin', ['--name' => 'Owner', '--email' => 'owner@example.test'])
        ->expectsOutputToContain('db:seed')
        ->assertFailed();
});
