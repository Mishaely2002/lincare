<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Access;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class CreateAdmin extends Command
{
    protected $signature = 'lincare:create-admin
        {--name= : Full name}
        {--email= : Email address}
        {--password= : Password (omit to generate a strong one)}';

    protected $description = 'Create (or promote) a Super Administrator account';

    public function handle(): int
    {
        $name = $this->option('name') ?: $this->ask('Name', 'Super Administrator');
        $email = $this->option('email') ?: $this->ask('Email');
        $generated = ! $this->option('password');
        $password = $this->option('password') ?: Str::password(16, symbols: false);

        $v = Validator::make(compact('name', 'email', 'password'), [
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'password' => ['required', Password::defaults()],
        ]);
        if ($v->fails()) {
            foreach ($v->errors()->all() as $e) {
                $this->error($e);
            }

            return self::FAILURE;
        }

        $user = User::firstOrNew(['email' => $email]);
        $isNew = ! $user->exists;
        $user->fill(['name' => $name, 'is_active' => true]);
        if ($isNew || $this->option('password')) {
            $user->password = $password;
        }
        $user->email_verified_at ??= now();
        $user->save();
        $user->assignRole(Access::SUPER_ADMIN);

        $this->info(($isNew ? 'Created' : 'Promoted')." super administrator: {$email}");
        if ($isNew && $generated) {
            $this->warn("Generated password: {$password}");
            $this->line('Store it securely and change it after first sign-in.');
        }

        return self::SUCCESS;
    }
}
