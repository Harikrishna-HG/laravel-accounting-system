<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * Creates the first sign-in account on a new installation. The demo accounts
 * from UserSeeder have published passwords and are never seeded in production,
 * so this is how the owner gets in. The password is asked for interactively so
 * it never appears in shell history or the process list.
 */
class CreateAdministrator extends Command
{
    protected $signature = 'accounting:create-admin
        {--name= : Full name}
        {--email= : Email address used to sign in}
        {--role=super-admin : Slug of the role to assign}';

    protected $description = 'Create an administrator account (use for the first account on a new installation)';

    public function handle(): int
    {
        $role = Role::where('slug', $this->option('role'))->first();

        if (! $role) {
            $this->error("The role \"{$this->option('role')}\" does not exist. Create the roles first with: php artisan db:seed --force");

            return self::FAILURE;
        }

        $input = [
            'name' => $this->option('name') ?: $this->ask('Name'),
            'email' => $this->option('email') ?: $this->ask('Email'),
            'password' => $this->secret('Password (at least 8 characters)'),
            'password_confirmation' => $this->secret('Repeat the password'),
        ];

        $validator = Validator::make($input, [
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|min:8|confirmed',
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        // The password attribute is cast to "hashed", so the plain value is
        // hashed exactly once on save.
        User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
            'role_id' => $role->id,
        ]);

        $this->info("Created {$input['email']} with the role {$role->slug}. Sign in at ".route('login'));

        return self::SUCCESS;
    }
}
