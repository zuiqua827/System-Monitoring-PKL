<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Enum for Absensi (Attendance) statuses.
 *
 * Matches the required statuses:
 * - Hadir (Present)
 * - Terlambat (Late)
 * - Izin (Permit)
 * - Sakit (Sick)
 * - Alpha (Absent without reason)
 */
enum AbsensiStatus: string
{
    case HADIR = 'hadir';
    case TERLAMBAT = 'terlambat';
    case IZIN = 'izin';
    case SAKIT = 'sakit';
    case ALPHA = 'alpha';

    /**
     * Get the human-readable label for the status.
     */
    public function label(): string
    {
        return match ($this) {
            self::HADIR => 'Tepat Waktu',
            self::TERLAMBAT => 'Terlambat',
            self::IZIN => 'Izin',
            self::SAKIT => 'Sakit',
            self::ALPHA => 'Tidak Hadir',
        };
    }

    /**
     * Get the color class for badge display.
     */
    public function color(): string
    {
        return match ($this) {
            self::HADIR => 'green',
            self::TERLAMBAT => 'yellow',
            self::IZIN => 'blue',
            self::SAKIT => 'orange',
            self::ALPHA => 'red',
        };
    }

    /**
     * Get all available status values.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $status) => $status->value, self::cases());
    }

    /**
     * Resolve consistent display label and Tailwind badge classes across Siswa, DUDI, Guru, and Admin dashboards.
     *
     * @return array{label: string, badge_color: string, dot_color: string}
     */
    public static function resolveDisplayBadge(?string $status, ?string $keterangan = null): array
    {
        $enum = $status !== null ? self::tryFrom($status) : null;

        if ($enum === self::TERLAMBAT && $keterangan === 'Sangat Terlambat') {
            return [
                'label' => 'Sangat Terlambat',
                'badge_color' => 'bg-red-100 text-red-800',
                'dot_color' => 'bg-red-500',
            ];
        }

        if ($enum === null) {
            return [
                'label' => $status !== null && $status !== '' ? ucfirst($status) : '-',
                'badge_color' => 'bg-slate-100 text-slate-800',
                'dot_color' => 'bg-slate-500',
            ];
        }

        return match ($enum) {
            self::HADIR => [
                'label' => $enum->label(),
                'badge_color' => 'bg-emerald-100 text-emerald-800',
                'dot_color' => 'bg-emerald-500',
            ],
            self::TERLAMBAT => [
                'label' => $enum->label(),
                'badge_color' => 'bg-amber-100 text-amber-800',
                'dot_color' => 'bg-amber-500',
            ],
            self::IZIN => [
                'label' => $enum->label(),
                'badge_color' => 'bg-blue-100 text-blue-800',
                'dot_color' => 'bg-blue-500',
            ],
            self::SAKIT => [
                'label' => $enum->label(),
                'badge_color' => 'bg-orange-100 text-orange-800',
                'dot_color' => 'bg-orange-500',
            ],
            self::ALPHA => [
                'label' => $enum->label(),
                'badge_color' => 'bg-red-100 text-red-800',
                'dot_color' => 'bg-red-500',
            ],
        };
    }
}
