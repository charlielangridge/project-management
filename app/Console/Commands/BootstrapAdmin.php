<?php

namespace App\Console\Commands;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class BootstrapAdmin extends Command
{
    protected $signature = 'app:bootstrap-admin';

    protected $description = 'Create the first administrator using an interactive, hidden password prompt';

    public function handle(): int
    {
        if (! $this->input->isInteractive() || Role::where('name', 'Bootstrap administrator')->exists()) {
            $this->error('Bootstrap requires an interactive shell and can only be run once.');

            return self::FAILURE;
        }

        $name = trim((string) $this->ask('Full name'));
        $email = strtolower(trim((string) $this->ask('Email address')));

        $validator = Validator::make(compact('name', 'email'), [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
        ]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        $password = $this->secret('New password (at least 8 characters, at most 72 bytes)', false);
        if (! is_string($password) || mb_strlen($password, 'UTF-8') < 8 || strlen($password) > 72 || $password !== $this->secret('Confirm password', false)) {
            $this->error('Passwords must match, contain at least 8 characters, and be no more than 72 bytes.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($name, $email, $password) {
            // The unique role is the one-time marker, committed together with the account.
            $role = Role::create(['name' => 'Bootstrap administrator', 'guard_name' => 'web']);
            app(PermissionsSeeder::class)->run();
            $role->syncPermissions(Permission::where('guard_name', 'web')->get());

            User::createQuietly([
                'name' => $name,
                'email' => $email,
                'type' => 'db',
                'password' => Hash::make($password),
                'email_verified_at' => now(),
            ])->assignRole($role);
        });

        $this->info('Administrator created. Sign in using the form login.');

        return self::SUCCESS;
    }
}
