<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Admin\AuditLogger;
use Database\Seeders\AdminRolesAndPermissionsSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Secure administrator provisioning. No credentials are ever hardcoded:
 * the password is generated (or rotated) and displayed exactly once.
 */
class ProvisionAdmin extends Command
{
    protected $signature = 'admin:provision
        {email : Email of the administrator}
        {--role=super_admin : Administrative role to grant}
        {--name= : Display name (defaults to the email prefix)}
        {--rotate-password : Generate a new password for an existing account}';

    protected $description = 'Create or promote an administrator account with a random password';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $role = (string) $this->option('role');

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('That is not a valid email address.');

            return self::FAILURE;
        }

        if (! in_array($role, array_keys(AdminRolesAndPermissionsSeeder::ROLE_PERMISSIONS), true)) {
            $this->error("Unknown role [{$role}].");

            return self::FAILURE;
        }

        if (Role::query()->where('name', $role)->doesntExist()) {
            $this->info('Seeding administrative roles and permissions…');
            $this->call('db:seed', ['--class' => AdminRolesAndPermissionsSeeder::class, '--force' => true]);
        }

        $user = User::query()->where('email', $email)->first();
        $generatedPassword = null;

        if (! $user) {
            $generatedPassword = Str::password(20);
            $user = User::query()->create([
                'name' => (string) ($this->option('name') ?: Str::headline(Str::before($email, '@'))),
                'email' => $email,
                'password' => $generatedPassword,
                'must_reset_password' => true,
            ]);
            $user->forceFill(['email_verified_at' => now()])->saveQuietly();
            $this->info("Created user {$user->email}.");
        } elseif ($this->option('rotate-password')) {
            $generatedPassword = Str::password(20);
            $user->forceFill([
                'password' => $generatedPassword,
                'must_reset_password' => true,
            ])->saveQuietly();
        }

        $user->assignRole($role);

        AuditLogger::log(
            action: 'admin.provisioned',
            subject: $user,
            metadata: ['role' => $role, 'created' => $generatedPassword !== null],
            severity: 'warning',
            reason: 'Provisioned via the admin:provision command',
        );

        $this->info("{$user->email} now has the [{$role}] role.");
        if ($generatedPassword !== null) {
            $this->warn('Generated password (shown once, must be changed on first use):');
            $this->line($generatedPassword);
        } else {
            $this->line('No password change was made.');
        }

        return self::SUCCESS;
    }
}
