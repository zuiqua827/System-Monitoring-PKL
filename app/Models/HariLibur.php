<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property Carbon $tanggal
 * @property string $nama
 * @property string|null $keterangan
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class HariLibur extends Model
{
    protected $table = 'hari_libur';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tanggal',
        'nama',
        'keterangan',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
        ];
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
