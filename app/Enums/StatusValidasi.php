<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Enum for Absensi validation statuses by DUDI.
 */
enum StatusValidasi: string
{
    case MENUNGGU_VALIDASI = 'menunggu_validasi';
    case DISETUJUI = 'disetujui';
    case DITOLAK = 'ditolak';

    public function label(): string
    {
        return match ($this) {
            self::MENUNGGU_VALIDASI => 'Menunggu Validasi',
            self::DISETUJUI => 'Disetujui',
            self::DITOLAK => 'Ditolak',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::MENUNGGU_VALIDASI => 'yellow',
            self::DISETUJUI => 'green',
            self::DITOLAK => 'red',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::MENUNGGU_VALIDASI => 'bg-amber-100 text-amber-800',
            self::DISETUJUI => 'bg-emerald-100 text-emerald-800',
            self::DITOLAK => 'bg-red-100 text-red-800',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $s) => $s->value, self::cases());
    }
}
