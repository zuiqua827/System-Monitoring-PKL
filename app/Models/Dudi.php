<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\DudiFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Carbon\CarbonInterface;

/**
 * @property int $id
 * @property string|null $sipintu_id
 * @property int|null $user_id
 * @property string|null $sipintu_user_id
 * @property string|null $sipintu_email
 * @property string $nama_perusahaan
 * @property string|null $penanggung_jawab
 * @property string|null $email_perusahaan
 * @property string|null $no_telepon
 * @property string|null $logo
 * @property string|null $website
 * @property string|null $bidang_usaha
 * @property string|null $alamat
 * @property string|null $kecamatan
 * @property string|null $kabupaten
 * @property string|null $provinsi
 * @property float|null $latitude
 * @property float|null $longitude
 * @property bool $status_aktif
 * @property bool $sso_enabled
 * @property Carbon|null $sipintu_synced_at
 * @property Carbon|string|null $jam_masuk
 * @property Carbon|string|null $jam_pulang
 * @property int $toleransi_keterlambatan
 * @property Carbon|string|null $batas_terlambat
 * @property Carbon|string|null $batas_sangat_terlambat
 * @property list<string>|null $hari_operasional
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read User|null $user
 * @property-read \Illuminate\Database\Eloquent\Collection<int, PenempatanPKL> $penempatan
 */
class Dudi extends Model
{
    /** @use HasFactory<DudiFactory> */
    use HasFactory, SoftDeletes;

    protected $table = 'dudi';

    public const SYNC_PENDING = 'pending';
    public const SYNC_SYNCED = 'synced';
    public const SYNC_FAILED = 'failed';

    /**
     * Default operational days (Mon-Fri) used when hari_operasional is null.
     */
    public const DEFAULT_HARI_OPERASIONAL = [
        'senin', 'selasa', 'rabu', 'kamis', 'jumat',
    ];

    /**
     * Mapping from Indonesian day names to Carbon day-of-week constants.
     */
    public const HARI_MAP = [
        'senin'  => Carbon::MONDAY,
        'selasa' => Carbon::TUESDAY,
        'rabu'   => Carbon::WEDNESDAY,
        'kamis'  => Carbon::THURSDAY,
        'jumat'  => Carbon::FRIDAY,
        'sabtu'  => Carbon::SATURDAY,
        'minggu' => Carbon::SUNDAY,
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'sipintu_id',
        'sync_status',
        'sipintu_user_id',
        'sipintu_email',
        'nama_perusahaan',
        'penanggung_jawab',
        'email_perusahaan',
        'no_telepon',
        'logo',
        'website',
        'bidang_usaha',
        'alamat',
        'kecamatan',
        'kabupaten',
        'provinsi',
        'latitude',
        'longitude',
        'status_aktif',
        'is_shift',
        'sso_enabled',
        'sipintu_synced_at',
        'last_synced_at',
        'sync_error',
        'jam_masuk',
        'jam_pulang',
        'toleransi_keterlambatan',
        'batas_terlambat',
        'batas_sangat_terlambat',
        'hari_operasional',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'latitude' => 'decimal:8',
            'longitude' => 'decimal:8',
            'status_aktif' => 'boolean',
            'is_shift' => 'boolean',
            'sso_enabled' => 'boolean',
            'sipintu_synced_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'jam_masuk' => 'datetime:H:i:s',
            'jam_pulang' => 'datetime:H:i:s',
            'toleransi_keterlambatan' => 'integer',
            'batas_terlambat' => 'datetime:H:i:s',
            'batas_sangat_terlambat' => 'datetime:H:i:s',
            'hari_operasional' => 'array',
            'deleted_at' => 'datetime',
        ];
    }

    /** @return HasMany<DudiShift, $this> */
    public function shifts(): HasMany
    {
        return $this->hasMany(DudiShift::class, 'dudi_id')->orderBy('jam_masuk');
    }

    /** @return HasMany<DudiShift, $this> */
    public function activeShifts(): HasMany
    {
        return $this->shifts()->where('is_active', true);
    }

    /**
     * Get the effective operational days, falling back to Mon-Fri.
     *
     * @return list<string>
     */
    public function getEffectiveHariOperasional(): array
    {
        $hari = $this->hari_operasional;

        if (empty($hari)) {
            return self::DEFAULT_HARI_OPERASIONAL;
        }

        return $hari;
    }

    /**
     * Check if a given Carbon date falls on an operational day for this DUDI.
     */
    public function isHariOperasional(CarbonInterface $date): bool
    {
        $activeDays = $this->getEffectiveHariOperasional();
        $dayOfWeek = $date->dayOfWeek;

        foreach ($activeDays as $hari) {
            if (isset(self::HARI_MAP[$hari]) && self::HARI_MAP[$hari] === $dayOfWeek) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get effective batas_terlambat time string (H:i:s), with fallback.
     */
    public function getEffectiveBatasTerlambat(): string
    {
        $jamMasukStr = null;
        if ($this->jam_masuk) {
            $jamMasukStr = $this->jam_masuk instanceof \DateTimeInterface
                ? $this->jam_masuk->format('H:i:s')
                : (string) $this->jam_masuk;
        }

        $val = $this->batas_terlambat;
        $batasStr = $val instanceof \DateTimeInterface
            ? $val->format('H:i:s')
            : ($val ? trim((string) $val) : null);

        if ($batasStr !== null && $batasStr !== '' && ($jamMasukStr === null || $batasStr >= $jamMasukStr)) {
            return $batasStr;
        }

        if ($jamMasukStr !== null && $jamMasukStr !== '') {
            $toleransi = max(0, (int) ($this->toleransi_keterlambatan ?? 15));
            try {
                return Carbon::parse($jamMasukStr)->addMinutes($toleransi)->format('H:i:s');
            } catch (\Throwable) {
                // Fallback below
            }
        }

        return '08:15:00';
    }

    /**
     * Get effective batas_sangat_terlambat time string (H:i:s), with fallback.
     */
    public function getEffectiveBatasSangatTerlambat(): string
    {
        $jamMasukStr = null;
        if ($this->jam_masuk) {
            $jamMasukStr = $this->jam_masuk instanceof \DateTimeInterface
                ? $this->jam_masuk->format('H:i:s')
                : (string) $this->jam_masuk;
        }

        $val = $this->batas_sangat_terlambat;
        $batasStr = $val instanceof \DateTimeInterface
            ? $val->format('H:i:s')
            : ($val ? trim((string) $val) : null);

        if ($batasStr !== null && $batasStr !== '' && ($jamMasukStr === null || $batasStr > $jamMasukStr)) {
            return $batasStr;
        }

        if ($jamMasukStr !== null && $jamMasukStr !== '') {
            try {
                return Carbon::parse($jamMasukStr)->addMinutes(60)->format('H:i:s');
            } catch (\Throwable) {
                // Fallback below
            }
        }

        return '09:00:00';
    }


    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function pembimbingUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'dudi_users')
            ->withPivot('jabatan')
            ->withTimestamps();
    }

/** @return HasMany<PenempatanPKL, $this> */
    public function penempatan(): HasMany
    {
        return $this->hasMany(PenempatanPKL::class, 'dudi_id');
    }
}
