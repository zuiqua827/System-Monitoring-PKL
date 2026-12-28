<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $dudi_id
 * @property int $day_of_week
 * @property string|null $jam_masuk
 * @property string|null $jam_pulang
 * @property int|null $toleransi_menit
 * @property bool $is_libur
 * @property Carbon|null $effective_from
 * @property Carbon|null $schedule_updated_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Dudi $dudi
 */
class DudiOperationalHour extends Model
{
    /** @use HasFactory<\Illuminate\Database\Eloquent\Factories\Factory<self>> */
    use HasFactory;

    protected $table = 'dudi_operational_hours';

    /**
     * Ordered day-of-week keys from Monday (1) to Sunday (0).
     *
     * @var array<int, string>
     */
    public const DAY_SLUGS = [
        Carbon::MONDAY => 'senin',
        Carbon::TUESDAY => 'selasa',
        Carbon::WEDNESDAY => 'rabu',
        Carbon::THURSDAY => 'kamis',
        Carbon::FRIDAY => 'jumat',
        Carbon::SATURDAY => 'sabtu',
        Carbon::SUNDAY => 'minggu',
    ];

    /**
     * Human-readable Indonesian day labels ordered Senin–Minggu.
     *
     * @var array<int, string>
     */
    public const DAY_LABELS = [
        Carbon::MONDAY => 'Senin',
        Carbon::TUESDAY => 'Selasa',
        Carbon::WEDNESDAY => 'Rabu',
        Carbon::THURSDAY => 'Kamis',
        Carbon::FRIDAY => 'Jumat',
        Carbon::SATURDAY => 'Sabtu',
        Carbon::SUNDAY => 'Minggu',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'dudi_id',
        'day_of_week',
        'jam_masuk',
        'jam_pulang',
        'toleransi_menit',
        'is_libur',
        'effective_from',
        'schedule_updated_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dudi_id' => 'integer',
            'day_of_week' => 'integer',
            'toleransi_menit' => 'integer',
            'is_libur' => 'boolean',
            'effective_from' => 'date',
            'schedule_updated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Dudi, $this> */
    public function dudi(): BelongsTo
    {
        return $this->belongsTo(Dudi::class, 'dudi_id');
    }

    public function getNormalizedJamMasuk(): ?string
    {
        if ($this->jam_masuk === null || trim((string) $this->jam_masuk) === '') {
            return null;
        }

        return Carbon::parse((string) $this->jam_masuk)->format('H:i:s');
    }

    public function getNormalizedJamPulang(): ?string
    {
        if ($this->jam_pulang === null || trim((string) $this->jam_pulang) === '') {
            return null;
        }

        return Carbon::parse((string) $this->jam_pulang)->format('H:i:s');
    }

    public function getEffectiveBatasTerlambat(): ?string
    {
        $jamMasuk = $this->getNormalizedJamMasuk();
        if ($jamMasuk === null) {
            return null;
        }

        $toleransi = max(0, (int) ($this->toleransi_menit ?? 15));

        return Carbon::parse($jamMasuk)->addMinutes($toleransi)->format('H:i:s');
    }
}
