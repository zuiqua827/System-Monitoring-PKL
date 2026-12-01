<?php

declare(strict_types=1);

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property int|null $role_id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property bool $must_change_password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $last_login_at
 * @property string|null $last_login_ip
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Role|null $primaryRole
 * @property-read Guru|null $guru
 * @property-read Dudi|null $dudi
 * @property-read Siswa|null $siswa
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Notifikasi> $notifikasi
 * @property-read \Illuminate\Database\Eloquent\Collection<int, AuditLog> $auditLogs
 */
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, PasskeyAuthenticatable, SoftDeletes, TwoFactorAuthenticatable;

    /**
     * @var string
     */
    protected string $guard_name = 'web';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'role_id',
        'name',
        'email',
        'email_verified_at',
        'password',
        'must_change_password',
        'avatar',
        'phone',
        'department',
        'address',
        'gender',
        'birth_date',
        'last_login_at',
        'last_login_ip',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role_id' => 'integer',
            'email_verified_at' => 'datetime',
'password' => 'hashed',
            'must_change_password' => 'boolean',
            'birth_date' => 'date',
            'two_factor_confirmed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    /**
     * Legacy belongsTo relation to the roles table via the `role_id` column.
     *
     * This is a DENORMALIZED / legacy relation. Spatie's `model_has_roles`
     * pivot (managed through `assignRole()`, `hasRole()`, `roles`, etc.) is the
     * single source of truth for authorization. This relation is kept only for
     * backward compatibility and is NOT used for authorization decisions.
     *
     * NOTE: The method is intentionally NOT named `role()` because that name
     * shadows Spatie's `scopeRole()` query scope (breaking `User::role('Guru')`).
     *
     * @return BelongsTo<Role, $this>
     */
    public function primaryRole(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    // ============================================================
    // RELASI PROFIL PERAN (ROLE-SPECIFIC PROFILE RELATIONSHIPS)
    // ============================================================
    // Tabel users menyimpan data autentikasi bersama (email, password, role).
    // Detail entitas spesifik dihubungkan melalui relasi 1:1 (HasOne):

    /**
     * Relasi ke profil Guru jika akun ini berperan sebagai Guru Pembimbing.
     * @return HasOne<Guru, $this>
     */
    public function guru(): HasOne
    {
        return $this->hasOne(Guru::class);
    }

    /**
     * Relasi ke profil DUDI jika akun ini mewakili Perusahaan/Instansi tempat magang.
     * @return HasOne<Dudi, $this>
     */
    public function dudi(): HasOne
    {
        return $this->hasOne(Dudi::class);
    }

    /** @return BelongsToMany<Dudi, $this> */
    public function dudiPembimbing(): BelongsToMany
    {
        return $this->belongsToMany(Dudi::class, 'dudi_users')
            ->withPivot('jabatan')
            ->withTimestamps();
    }

    /**
     * Resolve the DUDI associated with this user, supporting both primary owner (dudi.user_id)
     * and additional mentors (dudi_users pivot).
     */
    public function getEffectiveDudi(): ?Dudi
    {
        return $this->dudi ?? $this->dudiPembimbing()->first();
    }

    /**
     * Relasi ke profil Siswa jika akun ini milik siswa peserta PKL.
     * @return HasOne<Siswa, $this>
     */
    public function siswa(): HasOne
    {
        return $this->hasOne(Siswa::class);
    }


    /** @return HasMany<Notifikasi, $this> */
    public function notifikasi(): HasMany
    {
        return $this->hasMany(Notifikasi::class);
    }

    /** @return HasMany<AuditLog, $this> */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    /** @return HasMany<PenempatanPKL, $this> */
    public function penempatanDibuat(): HasMany
    {
        return $this->hasMany(PenempatanPKL::class, 'dibuat_oleh');
    }

    /** @return HasMany<PenempatanPKL, $this> */
    public function penempatanDisetujui(): HasMany
    {
        return $this->hasMany(PenempatanPKL::class, 'approved_by');
    }

    /** @return HasMany<Aktivitas, $this> */
    public function approvedAktivitas(): HasMany
    {
        return $this->hasMany(Aktivitas::class, 'approved_by');
    }

    /** @return HasMany<Laporan, $this> */
    public function validatedLaporan(): HasMany
    {
        return $this->hasMany(Laporan::class, 'validated_by');
    }

    /** @return HasMany<Penilaian, $this> */
    public function penilaianDiberikan(): HasMany
    {
        return $this->hasMany(Penilaian::class, 'dinilai_oleh');
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }
}
