<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class SuperAdminSeeder extends Seeder
{
    /**
     * Daftar password lemah yang dilarang untuk akun Super Admin.
     *
     * @var list<string>
     */
    private const FORBIDDEN_PASSWORDS = [
        'password',
        'password123',
        'password1234',
        '12345678',
        '123456789012',
        'admin123',
        'admin12345678',
        'superadmin',
        'superadmin123',
        'qwerty123456',
    ];

    public function run(): void
    {
        if (app()->isProduction() && ! $this->envBool('SUPERADMIN_SEED_ALLOW_PRODUCTION', false)) {
            throw new RuntimeException(
                'SuperAdminSeeder diblokir di environment production. '
                . 'Gunakan akun yang sudah ada atau set SUPERADMIN_SEED_ALLOW_PRODUCTION=true secara eksplisit hanya saat bootstrap awal.'
            );
        }

        $email = trim((string) $this->readEnv('SUPERADMIN_EMAIL'));
        $password = (string) $this->readEnv('SUPERADMIN_PASSWORD');
        $name = trim((string) ($this->readEnv('SUPERADMIN_NAME') ?: 'Super Administrator'));

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException(
                'SUPERADMIN_EMAIL wajib diisi dengan format email yang valid sebelum menjalankan SuperAdminSeeder.'
            );
        }

        $this->validatePassword($password);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $role = Role::firstOrCreate([
            'name' => UserRole::SUPER_ADMIN->value,
            'guard_name' => 'web',
        ]);

        /** @var User|null $user */
        $user = User::where('email', $email)->first();

        if ($user !== null) {
            $updates = [];
            if ($user->role_id !== $role->id) {
                $updates['role_id'] = $role->id;
            }
            if ($user->email_verified_at === null) {
                $updates['email_verified_at'] = now();
            }
            if ($updates !== []) {
                $user->forceFill($updates)->save();
            }
        } else {
            $existingSuperAdmins = User::role(UserRole::SUPER_ADMIN->value)->get();
            if ($existingSuperAdmins->isNotEmpty()) {
                $existingEmails = $existingSuperAdmins->pluck('email')->implode(', ');
                throw new RuntimeException(
                    "Konflik identitas Super Admin: Sudah terdapat akun Super Admin [{$existingEmails}]. "
                    . 'Email akun Super Admin yang sudah ada tidak boleh diubah secara otomatis.'
                );
            }

            $user = User::create([
                'name' => $name,
                'email' => $email,
                'email_verified_at' => now(),
                'password' => Hash::make($password),
                'role_id' => $role->id,
                'must_change_password' => $this->envBool('SUPERADMIN_MUST_CHANGE_PASSWORD', true),
            ]);
        }

        if (! $user->hasRole(UserRole::SUPER_ADMIN->value)) {
            $user->assignRole($role);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function validatePassword(string $password): void
    {
        if (strlen($password) < 12) {
            throw new RuntimeException(
                'SUPERADMIN_PASSWORD wajib diisi minimal 12 karakter (tidak ada password default).'
            );
        }

        if (in_array(strtolower(trim($password)), self::FORBIDDEN_PASSWORDS, true)) {
            throw new RuntimeException(
                'SUPERADMIN_PASSWORD terlalu lemah dan tidak diizinkan.'
            );
        }
    }

    private function readEnv(string $key): ?string
    {
        $getenv = getenv($key);
        if (is_string($getenv) && $getenv !== '') {
            return $getenv;
        }

        if (isset($_ENV[$key]) && is_string($_ENV[$key]) && $_ENV[$key] !== '') {
            return $_ENV[$key];
        }

        return isset($_SERVER[$key]) && is_string($_SERVER[$key]) && $_SERVER[$key] !== ''
            ? $_SERVER[$key]
            : null;
    }

    private function envBool(string $key, bool $default): bool
    {
        $raw = $this->readEnv($key);
        if ($raw === null || $raw === '') {
            return $default;
        }

        return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
    }
}
