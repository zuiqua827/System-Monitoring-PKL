<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property Carbon $tanggal
 * @property string $nama
 * @property string $kategori
 * @property string|null $keterangan
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $creator
 */
class HariLibur extends Model
{
    protected $table = 'hari_libur';

    public const KATEGORI_LABELS = [
        'nasional' => 'Libur Nasional',
        'sekolah' => 'Libur Sekolah',
        'kebijakan' => 'Kebijakan Umum PKL',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tanggal',
        'nama',
        'kategori',
        'keterangan',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'created_by' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Check whether a given date (YYYY-MM-DD) is configured as a holiday
     * either in the hari_libur table or config('pkl.hari_libur').
     */
    public static function isHoliday(string $date): bool
    {
        $configHolidays = config('pkl.hari_libur', []);
        if (is_array($configHolidays) && in_array($date, $configHolidays, true)) {
            return true;
        }

        return self::query()->whereDate('tanggal', $date)->exists();
    }
}
