<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    Role::findOrCreate(UserRole::SUPER_ADMIN->value, 'web');

    putenv('SUPERADMIN_EMAIL=superadmin@example.test');
    putenv('SUPERADMIN_PASSWORD=Strong#Pass!2026Secure');
    putenv('SUPERADMIN_NAME=Super Administrator');
    putenv('SUPERADMIN_MUST_CHANGE_PASSWORD=true');
    putenv('SUPERADMIN_SEED_ALLOW_PRODUCTION=false');
});

afterEach(function (): void {
    foreach ([
        'SUPERADMIN_EMAIL',
        'SUPERADMIN_PASSWORD',
        'SUPERADMIN_NAME',
        'SUPERADMIN_MUST_CHANGE_PASSWORD',
        'SUPERADMIN_SEED_ALLOW_PRODUCTION',
    ] as $var) {
        putenv($var);
        unset($_ENV[$var]);
    }
});

it('1. creates super admin from environment variables with fail-fast validation', function (): void {
    expect(User::where('email', 'superadmin@example.test')->exists())->toBeFalse();

    (new SuperAdminSeeder())->run();

    $user = User::where('email', 'superadmin@example.test')->first();
    expect($user)->not->toBeNull()
        ->and($user->name)->toBe('Super Administrator')
        ->and($user->email)->toBe('superadmin@example.test')
        ->and($user->hasRole(UserRole::SUPER_ADMIN->value))->toBeTrue()
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($user->must_change_password)->toBeTrue()
        ->and(Hash::check('Strong#Pass!2026Secure', $user->password))->toBeTrue();
});

it('2. fails fast when SUPERADMIN_EMAIL or SUPERADMIN_PASSWORD is missing or weak', function (): void {
    putenv('SUPERADMIN_EMAIL=');
    expect(fn () => (new SuperAdminSeeder())->run())
        ->toThrow(RuntimeException::class, 'SUPERADMIN_EMAIL');

    putenv('SUPERADMIN_EMAIL=superadmin@example.test');
    putenv('SUPERADMIN_PASSWORD=password');
    expect(fn () => (new SuperAdminSeeder())->run())
        ->toThrow(RuntimeException::class, 'minimal 12 karakter');

    putenv('SUPERADMIN_PASSWORD=superadmin123');
    expect(fn () => (new SuperAdminSeeder())->run())
        ->toThrow(RuntimeException::class, 'terlalu lemah');
});

it('3. blocks execution in production unless explicitly allowed', function (): void {
    $this->app->detectEnvironment(fn () => 'production');

    expect(fn () => (new SuperAdminSeeder())->run())
        ->toThrow(RuntimeException::class, 'diblokir di environment production');

    putenv('SUPERADMIN_SEED_ALLOW_PRODUCTION=true');
    (new SuperAdminSeeder())->run();

    expect(User::where('email', 'superadmin@example.test')->exists())->toBeTrue();
});

it('4. preserves existing super admin account without resetting password or creating duplicates', function (): void {
    $existing = User::factory()->create([
        'name' => 'Existing Admin',
        'email' => 'superadmin@example.test',
        'password' => Hash::make('CustomExistingSecret#2026'),
    ]);
    $existing->assignRole(UserRole::SUPER_ADMIN->value);

    $initialCount = User::count();

    (new SuperAdminSeeder())->run();

    expect(User::count())->toBe($initialCount);

    $refreshed = User::where('email', 'superadmin@example.test')->first();
    expect($refreshed)->not->toBeNull()
        ->and($refreshed->id)->toBe($existing->id)
        ->and(Hash::check('CustomExistingSecret#2026', $refreshed->password))->toBeTrue()
        ->and(Hash::check('Strong#Pass!2026Secure', $refreshed->password))->toBeFalse();
});

it('5. throws exception when another super admin already exists with different email', function (): void {
    $otherAdmin = User::factory()->create(['email' => 'kepsek@smkn1.sch.id']);
    $otherAdmin->assignRole(UserRole::SUPER_ADMIN->value);

    expect(fn () => (new SuperAdminSeeder())->run())
        ->toThrow(RuntimeException::class, 'Konflik identitas Super Admin');

    expect(User::where('email', 'superadmin@example.test')->exists())->toBeFalse();
});

it('6. is strictly idempotent when run multiple times', function (): void {
    $seeder = new SuperAdminSeeder();

    $seeder->run();
    $countAfterFirst = User::count();
    $firstUser = User::where('email', 'superadmin@example.test')->first();

    $seeder->run();
    $countAfterSecond = User::count();
    $secondUser = User::where('email', 'superadmin@example.test')->first();

    expect($countAfterSecond)->toBe($countAfterFirst)
        ->and($secondUser->id)->toBe($firstUser->id)
        ->and($secondUser->hasRole(UserRole::SUPER_ADMIN->value))->toBeTrue();
});
