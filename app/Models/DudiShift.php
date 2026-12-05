<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $dudi_id
 * @property string $nama_shift
 * @property string $jam_masuk
 * @property string $jam_pulang
 * @property int $toleransi_menit
 * @property bool $is_overnight
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Dudi $dudi
 */
class DudiShift extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'dudi_shifts';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'dudi_id',
        'nama_shift',
        'jam_masuk',
        'jam_pulang',
        'toleransi_menit',
        'is_overnight',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dudi_id' => 'integer',
            'toleransi_menit' => 'integer',
            'is_overnight' => 'boolean',
            'is_active' => 'boolean',
            'deleted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Dudi, $this> */
    public function dudi(): BelongsTo
    {
        return $this->belongsTo(Dudi::class, 'dudi_id');
    }

    /** @return HasMany<PenempatanPKL, $this> */
    public function penempatanPKL(): HasMany
    {
        return $this->hasMany(PenempatanPKL::class, 'shift_id');
    }

    /** @return HasMany<Absensi, $this> */
    public function absensi(): HasMany
    {
        return $this->hasMany(Absensi::class, 'shift_id');
    }

    /**
     * Normalized jam_masuk in H:i:s format.
     */
    public function getNormalizedJamMasuk(): string
    {
        return $this->normalizeTimeString($this->jam_masuk, '08:00:00');
    }

    /**
     * Normalized jam_pulang in H:i:s format.
     */
    public function getNormalizedJamPulang(): string
    {
        return $this->normalizeTimeString($this->jam_pulang, '16:00:00');
    }

    /**
     * Compute effective batas_terlambat (jam_masuk + toleransi_menit).
     */
    public function getEffectiveBatasTerlambat(): string
    {
        $toleransi = max(0, (int) ($this->toleransi_menit ?? 15));

        return Carbon::createFromFormat('H:i:s', $this->getNormalizedJamMasuk())
            ->addMinutes($toleransi)
            ->format('H:i:s');
    }

    /**
     * Compute effective batas_sangat_terlambat (jam_masuk + max(60, toleransi_menit * 2)).
     */
    public function getEffectiveBatasSangatTerlambat(): string
    {
        $toleransi = max(0, (int) ($this->toleransi_menit ?? 15));
        $offsetMinutes = max(60, $toleransi * 2);

        return Carbon::createFromFormat('H:i:s', $this->getNormalizedJamMasuk())
            ->addMinutes($offsetMinutes)
            ->format('H:i:s');
    }

    private function normalizeTimeString(mixed $value, string $default): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('H:i:s');
        }

        $str = trim((string) $value);
        if ($str === '') {
            return $default;
        }

        if (preg_match('/^\d{2}:\d{2}$/', $str)) {
            return $str . ':00';
        }

        if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $str)) {
            return $str;
        }

        try {
            return Carbon::parse($str)->format('H:i:s');
        } catch (\Throwable) {
            return $default;
        }
    }
}
