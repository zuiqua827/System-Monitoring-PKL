<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Interfaces\SiPintuServiceInterface;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Validates and authenticates a PKL user login request.
 *
 * This is the shared entry point for Siswa, Guru, and DUDI on the /login page.
 * The role is determined by the selected tab:
 *  - "siswa": email sekolah ([NIS]@smkn1bangsri.sch.id) + password
 *  - "guru":  email + password
 *  - "dudi":  email + password
 *
 * Cross-role login is prevented: a user may only log in via the tab matching
 * their assigned role. Super Admin is not allowed here.
 */
class PklLoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $role = $this->input('role', 'siswa');

        $rules = [
            'role' => ['required', 'string', 'in:siswa,guru,dudi'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];

        if ($role === 'siswa') {
            $rules['email'][] = 'regex:/^[0-9]+@smkn1bangsri\.sch\.id$/';
        }

        return $rules;
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.regex' => 'Format email siswa harus menggunakan NIS (contoh: 1234@smkn1bangsri.sch.id).',
        ];
    }

    /**
     * Attempt to authenticate the request's credentials based on the selected role.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $role = (string) $this->input('role');

        if ($role === 'siswa') {
            $this->authenticateSiswa();

            return;
        }

        $this->authenticateEmailRole($role);
    }

    /**
     * Authenticate a Siswa using email sekolah + password.
     *
     * @throws ValidationException
     */
    private function authenticateSiswa(): void
    {
        $email = (string) $this->input('email');
        $password = (string) $this->input('password');

        /** @var User|null $user */
        $user = User::query()
            ->where('email', $email)
            ->with('siswa')
            ->first();

        if ($user === null || $user->siswa === null) {
            $this->throwFailedLogin('email');
        }

        if (! $user->hasRole(UserRole::SISWA->value)) {
            $this->throwCrossRole('email');
        }

        $authenticated = Auth::attempt(
            ['email' => $email, 'password' => $password],
            $this->boolean('remember'),
        );

        if (! $authenticated && ! $this->tryAuthenticateWithSiPintu($user, $password, [$email, $user->siswa->nis])) {
            $this->throwFailedLogin('email');
        }

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Authenticate Guru or DUDI using email + password.
     *
     * @throws ValidationException
     */
    private function authenticateEmailRole(string $role): void
    {
        $email = (string) $this->input('email');
        $password = (string) $this->input('password');
        $expectedRole = $role === 'guru'
            ? UserRole::GURU->value
            : UserRole::DUDI->value;

        if (! Auth::attempt(['email' => $email, 'password' => $password], $this->boolean('remember'))) {
            /** @var User|null $user */
            $user = User::query()
                ->where('email', $email)
                ->with(['roles', 'dudi', 'guru'])
                ->first();

            if ($user === null) {
                $this->throwFailedLogin('email');
            }

            if (! $user->hasRole($expectedRole)) {
                $this->throwCrossRole('email');
            }

            if ($expectedRole === UserRole::DUDI->value) {
                $dudi = $user->dudi;
                if ($dudi === null || ! $dudi->status_aktif) {
                    RateLimiter::hit($this->throttleKey());

                    throw ValidationException::withMessages([
                        'email' => $dudi === null
                            ? 'Data profil DUDI tidak ditemukan untuk akun ini.'
                            : 'Akun DUDI Anda sedang dinonaktifkan. Silakan hubungi pihak sekolah.',
                    ]);
                }

                if (! $dudi->sso_enabled) {
                    $this->throwFailedLogin('email');
                }
            }

            $identities = $expectedRole === UserRole::GURU->value
                ? [$email, $user->guru?->nip]
                : [$email];

            if (! $this->tryAuthenticateWithSiPintu($user, $password, $identities)) {
                $this->throwFailedLogin('email');
            }

            RateLimiter::clear($this->throttleKey());

            return;
        }

        /** @var User $user */
        $user = Auth::user();

        if (! $user->hasRole($expectedRole)) {
            Auth::logout();

            $this->session()->regenerate();

            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => 'Akun tidak terdaftar untuk role yang dipilih.',
            ]);
        }

        if ($expectedRole === UserRole::DUDI->value) {
            $dudi = $user->dudi;
            if ($dudi === null || ! $dudi->status_aktif) {
                Auth::logout();

                $this->session()->regenerate();

                RateLimiter::hit($this->throttleKey());

                throw ValidationException::withMessages([
                    'email' => $dudi === null
                        ? 'Data profil DUDI tidak ditemukan untuk akun ini.'
                        : 'Akun DUDI Anda sedang dinonaktifkan. Silakan hubungi pihak sekolah.',
                ]);
            }
        }

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Fallback credential verification against SiPintu when the user's password was updated there.
     *
     * @param  array<int, string|null>  $identities
     */
    private function tryAuthenticateWithSiPintu(User $user, string $password, array $identities): bool
    {
        if ($user->hasRole(UserRole::SUPER_ADMIN->value)) {
            return false;
        }

        if (trim((string) config('services.sipintu.api_url', '')) === '') {
            return false;
        }

        $candidates = array_values(array_unique(array_filter(
            array_map(static fn (?string $value): string => trim((string) $value), $identities),
            static fn (string $value): bool => $value !== '',
        )));

        if ($candidates === []) {
            return false;
        }

        /** @var SiPintuServiceInterface $siPintuService */
        $siPintuService = app(SiPintuServiceInterface::class);

        foreach ($candidates as $identity) {
            $result = $siPintuService->verifyCredentials($identity, $password);
            $isSuccess = (bool) ($result['success'] ?? false);
            $data = is_array($result['data'] ?? null) ? $result['data'] : [];
            $isValidPayload = ($data['valid'] ?? true) !== false && ($data['success'] ?? true) !== false;

            if ($isSuccess && $isValidPayload) {
                $user->forceFill([
                    'password' => Hash::make($password),
                ])->save();

                Auth::login($user, $this->boolean('remember'));

                return true;
            }

            $status = $result['status'] ?? null;
            if ($status === null || (is_int($status) && $status >= 500)) {
                break;
            }
        }

        return false;
    }

    /**
     * Throw a generic failed-login validation error.
     *
     * @throws ValidationException
     */
    private function throwFailedLogin(string $field): never
    {
        RateLimiter::hit($this->throttleKey());

        throw ValidationException::withMessages([
            $field => trans('auth.failed'),
        ]);
    }

    /**
     * Throw a cross-role validation error.
     *
     * @throws ValidationException
     */
    private function throwCrossRole(string $field): never
    {
        RateLimiter::hit($this->throttleKey());

        throw ValidationException::withMessages([
            $field => 'Akun tidak terdaftar untuk role yang dipilih.',
        ]);
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'login' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        $identifier = (string) $this->input('email');

        return Str::transliterate(Str::lower($identifier).'|'.$this->ip());
    }
}
