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

    /** @return HasMany<DudiOperationalHour, $this> */
    public function operationalHours(): HasMany
    {
        return $this->hasMany(DudiOperationalHour::class, 'dudi_id');
    }

    public function getOperationalHourForDate(CarbonInterface $date): ?DudiOperationalHour
    {
        $dayOfWeek = $date->dayOfWeek;

        if ($this->relationLoaded('operationalHours')) {
            return $this->operationalHours->firstWhere('day_of_week', $dayOfWeek);
        }

        return $this->operationalHours()->where('day_of_week', $dayOfWeek)->first();
    }

    public function hasOperationalScheduleConfigured(): bool
    {
        $hasDaily = $this->relationLoaded('operationalHours')
            ? $this->operationalHours->isNotEmpty()
            : $this->operationalHours()->exists();

        if ($hasDaily) {
            return true;
        }

        return $this->jam_masuk !== null && $this->jam_pulang !== null;
    }

    /**
     * Build ordered Mon-Sun schedule rows for UI forms.
     *
     * @return list<array{day_of_week: int, slug: string, label: string, jam_masuk: string, jam_pulang: string, toleransi_menit: int, is_libur: bool}>
     */
    public function getDailyScheduleMatrix(): array
    {
        $existing = ($this->relationLoaded('operationalHours')
            ? $this->operationalHours
            : $this->operationalHours()->get())
            ->keyBy('day_of_week');

        $defaultMasuk = $this->normalizeTimeShort($this->jam_masuk, '08:00');
        $defaultPulang = $this->normalizeTimeShort($this->jam_pulang, '16:00');
        $defaultToleransi = max(0, (int) ($this->toleransi_keterlambatan ?? 15));
        $activeDays = $this->getEffectiveHariOperasional();

        $rows = [];
        foreach (DudiOperationalHour::DAY_SLUGS as $dayOfWeek => $slug) {
            /** @var DudiOperationalHour|null $record */
            $record = $existing->get($dayOfWeek);
            $isLibur = $record !== null
                ? (bool) $record->is_libur
                : ! in_array($slug, $activeDays, true);

            $rows[] = [
                'day_of_week' => $dayOfWeek,
                'slug' => $slug,
                'label' => DudiOperationalHour::DAY_LABELS[$dayOfWeek],
                'jam_masuk' => $record && $record->jam_masuk
                    ? $this->normalizeTimeShort($record->jam_masuk, $defaultMasuk)
                    : $defaultMasuk,
                'jam_pulang' => $record && $record->jam_pulang
                    ? $this->normalizeTimeShort($record->jam_pulang, $defaultPulang)
                    : $defaultPulang,
                'toleransi_menit' => $record && $record->toleransi_menit !== null
                    ? (int) $record->toleransi_menit
                    : $defaultToleransi,
                'is_libur' => $isLibur,
            ];
        }

        return $rows;
    }

    /**
     * Resolve effective schedule (jam_masuk, jam_pulang, batas_terlambat, batas_sangat_terlambat)
     * for a specific date in Asia/Jakarta, prioritizing per-day operational hours and falling
     * back cleanly to legacy DUDI defaults.
     *
     * @return array{jam_masuk: string, jam_pulang: string, batas_terlambat: string, batas_sangat_terlambat: string, is_libur: bool, is_configured: bool, source: string}
     */
    public function resolveEffectiveScheduleForDate(CarbonInterface $date): array
    {
        $daily = $this->getOperationalHourForDate($date);
        $defaultMasuk = $this->normalizeTimeFull($this->jam_masuk, '08:00:00');
        $defaultPulang = $this->normalizeTimeFull($this->jam_pulang, '16:00:00');
        $defaultBatasTerlambat = $this->getEffectiveBatasTerlambat();
        $defaultBatasSangatTerlambat = $this->getEffectiveBatasSangatTerlambat();

        if ($daily !== null) {
            if ($daily->is_libur) {
                return [
                    'jam_masuk' => $defaultMasuk,
                    'jam_pulang' => $defaultPulang,
                    'batas_terlambat' => $defaultBatasTerlambat,
                    'batas_sangat_terlambat' => $defaultBatasSangatTerlambat,
                    'is_libur' => true,
                    'is_configured' => true,
                    'source' => 'daily_libur',
                ];
            }

            $dailyMasuk = $daily->getNormalizedJamMasuk();
            $dailyPulang = $daily->getNormalizedJamPulang();

            if ($dailyMasuk !== null && $dailyPulang !== null) {
                $batasTerlambat = $daily->getEffectiveBatasTerlambat() ?? $defaultBatasTerlambat;
                $sangatOffsetMinutes = 60;
                if ($this->jam_masuk !== null && $this->batas_sangat_terlambat !== null) {
                    try {
                        $diff = Carbon::parse($defaultMasuk)->diffInMinutes(Carbon::parse($defaultBatasSangatTerlambat), false);
                        if ($diff > 0) {
                            $sangatOffsetMinutes = (int) $diff;
                        }
                    } catch (\Throwable) {
                        $sangatOffsetMinutes = 60;
                    }
                }

                $batasSangatCarbon = Carbon::parse($dailyMasuk)->addMinutes($sangatOffsetMinutes);
                $batasTerlambatCarbon = Carbon::parse($batasTerlambat);
                if ($batasSangatCarbon->lte($batasTerlambatCarbon)) {
                    $batasSangatCarbon = $batasTerlambatCarbon->copy()->addMinutes(45);
                }

                return [
                    'jam_masuk' => $dailyMasuk,
                    'jam_pulang' => $dailyPulang,
                    'batas_terlambat' => $batasTerlambat,
                    'batas_sangat_terlambat' => $batasSangatCarbon->format('H:i:s'),
                    'is_libur' => false,
                    'is_configured' => true,
                    'source' => 'daily',
                ];
            }
        }

        $isConfigured = $this->jam_masuk !== null && $this->jam_pulang !== null;

        return [
            'jam_masuk' => $defaultMasuk,
            'jam_pulang' => $defaultPulang,
            'batas_terlambat' => $defaultBatasTerlambat,
            'batas_sangat_terlambat' => $defaultBatasSangatTerlambat,
            'is_libur' => ! $this->isHariOperasional($date),
            'is_configured' => $isConfigured,
            'source' => $isConfigured ? 'default' : 'unconfigured',
        ];
    }

    /**
     * Persist per-day operational hours (Senin–Minggu), record calendar audit log,
     * and protect past dates from retroactive Alfa when flipping libur -> masuk.
     *
     * @param array<int|string, array<string, mixed>> $dailyHours
     */
    public function syncDailyOperationalHours(
        array $dailyHours,
        bool $allowRetroactive = false,
        ?int $actorUserId = null,
        ?string $reason = null,
    ): void {
        $timezone = (string) config('pkl.absensi.timezone', config('app.timezone', 'Asia/Jakarta'));
        $todayStr = Carbon::today($timezone)->toDateString();

        \Illuminate\Support\Facades\DB::transaction(function () use ($dailyHours, $allowRetroactive, $actorUserId, $reason, $todayStr): void {
            $existingRows = $this->operationalHours()->get()->keyBy('day_of_week');
            $previousActiveDays = $this->getEffectiveHariOperasional();
            $activeSlugs = [];
            $oldAudit = [];
            $newAudit = [];

            foreach (DudiOperationalHour::DAY_SLUGS as $dayOfWeek => $slug) {
                $row = $dailyHours[$dayOfWeek] ?? $dailyHours[(string) $dayOfWeek] ?? null;
                if (! is_array($row)) {
                    continue;
                }

                /** @var DudiOperationalHour|null $prevRecord */
                $prevRecord = $existingRows->get($dayOfWeek);
                $wasLibur = $prevRecord !== null
                    ? (bool) $prevRecord->is_libur
                    : ! in_array($slug, $previousActiveDays, true);

                $isLibur = filter_var($row['is_libur'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $jamMasuk = ! $isLibur && ! empty($row['jam_masuk'])
                    ? $this->normalizeTimeFull($row['jam_masuk'], '08:00:00')
                    : null;
                $jamPulang = ! $isLibur && ! empty($row['jam_pulang'])
                    ? $this->normalizeTimeFull($row['jam_pulang'], '16:00:00')
                    : null;
                $toleransi = ! $isLibur
                    ? max(0, min(180, (int) ($row['toleransi_menit'] ?? $this->toleransi_keterlambatan ?? 15)))
                    : null;

                // Protect past dates when changing a day from libur -> masuk unless explicitly confirmed
                if ($isLibur) {
                    $effectiveFrom = null;
                } elseif ($wasLibur && ! $allowRetroactive) {
                    $effectiveFrom = $todayStr;
                } elseif ($wasLibur && $allowRetroactive) {
                    $effectiveFrom = null;
                } else {
                    $effectiveFrom = $prevRecord?->effective_from?->format('Y-m-d');
                }

                $changed = $prevRecord === null
                    || $wasLibur !== $isLibur
                    || $prevRecord->getNormalizedJamMasuk() !== $jamMasuk
                    || $prevRecord->getNormalizedJamPulang() !== $jamPulang;

                if ($changed) {
                    $oldAudit[$slug] = [
                        'is_libur' => $wasLibur,
                        'jam_masuk' => $prevRecord?->getNormalizedJamMasuk(),
                        'jam_pulang' => $prevRecord?->getNormalizedJamPulang(),
                        'effective_from' => $prevRecord?->effective_from?->format('Y-m-d'),
                    ];
                    $newAudit[$slug] = [
                        'is_libur' => $isLibur,
                        'jam_masuk' => $jamMasuk,
                        'jam_pulang' => $jamPulang,
                        'effective_from' => $effectiveFrom,
                        'retroactive_confirm' => $allowRetroactive,
                        'alasan' => $reason,
                        'changed_at' => now()->toIso8601String(),
                    ];
                }

                DudiOperationalHour::updateOrCreate(
                    [
                        'dudi_id' => $this->id,
                        'day_of_week' => $dayOfWeek,
                    ],
                    [
                        'jam_masuk' => $jamMasuk,
                        'jam_pulang' => $jamPulang,
                        'toleransi_menit' => $toleransi,
                        'is_libur' => $isLibur,
                        'effective_from' => $effectiveFrom,
                        'schedule_updated_at' => $changed ? now() : $prevRecord?->schedule_updated_at,
                    ],
                );

                if (! $isLibur) {
                    $activeSlugs[] = $slug;
                }
            }

            if ($activeSlugs !== []) {
                $this->update(['hari_operasional' => $activeSlugs]);
            }

            if ($newAudit !== []) {
                AuditLog::create([
                    'user_id' => $actorUserId ?? (auth()->check() ? auth()->id() : null),
                    'action' => 'update_operational_schedule',
                    'table_name' => 'dudi_operational_hours',
                    'record_id' => $this->id,
                    'old_values' => $oldAudit,
                    'new_values' => $newAudit,
                    'ip_address' => request()?->ip(),
                    'method' => request()?->method(),
                    'url' => request()?->fullUrl(),
                    'user_agent' => request()?->userAgent() ? substr((string) request()->userAgent(), 0, 255) : null,
                ]);
            }

            $this->unsetRelation('operationalHours');
        });
    }

    private function normalizeTimeShort(mixed $value, string $fallback): string
    {
        if ($value === null || trim((string) $value) === '') {
            return $fallback;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('H:i');
        }

        if (preg_match('/^(\d{2}:\d{2})/', trim((string) $value), $matches)) {
            return $matches[1];
        }

        return $fallback;
    }

    private function normalizeTimeFull(mixed $value, string $fallback): string
    {
        if ($value === null || trim((string) $value) === '') {
            return $fallback;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('H:i:s');
        }

        try {
            return Carbon::parse((string) $value)->format('H:i:s');
        } catch (\Throwable) {
            return $fallback;
        }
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
        $daily = $this->getOperationalHourForDate($date);
        if ($daily !== null) {
            return ! $daily->is_libur;
        }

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
     * Check if a specific calendar date is operational for this DUDI,
     * respecting per-day `is_libur` and `effective_from` cutoff so flipping
     * a day from libur -> masuk does not retroactively penalize past dates.
     */
    public function isHariOperasionalOnDate(CarbonInterface $date): bool
    {
        $daily = $this->getOperationalHourForDate($date);
        if ($daily !== null) {
            if ($daily->is_libur) {
                return false;
            }

            if ($daily->effective_from !== null && $date->toDateString() < $daily->effective_from->format('Y-m-d')) {
                return false;
            }

            return true;
        }

        return $this->isHariOperasional($date);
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
