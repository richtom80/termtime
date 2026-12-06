<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Console\Command;

class CreateAdmin extends Command
{
    protected $signature = 'termtime:create-admin {email} {name}';

    protected $description = 'Create an admin user (password is prompted, never stored in the repo)';

    public function handle(): int
    {
        $email = strtolower($this->argument('email'));

        if (User::where('email', $email)->exists()) {
            $this->error("A user with {$email} already exists.");

            return self::FAILURE;
        }

        $password = (string) $this->secret('Password (min 12 characters)');

        if (strlen($password) < 12) {
            $this->error('Password must be at least 12 characters.');

            return self::FAILURE;
        }

        User::create([
            'name' => $this->argument('name'),
            'email' => $email,
            'password' => $password,
            'role' => Role::Admin,
            'active' => true,
        ]);

        $this->info("Admin {$email} created.");

        return self::SUCCESS;
    }
}
