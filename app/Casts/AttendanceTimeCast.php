<?php

declare(strict_types=1);

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\SerializesCastableAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Cast SQL TIME columns (jam_masuk, jam_keluar) safely:
 * - Database storage: normalized 'H:i:s' string (never embeds today's date on write).
 * - Model retrieval: Carbon anchored to the record's 'tanggal' (never today's date),
 *   with default string formatting set to 'H:i:s' so unformatted output never leaks dates.
 *
 * @implements CastsAttributes<Carbon, mixed>
 */
class AttendanceTimeCast implements CastsAttributes, SerializesCastableAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Carbon
    {
        $timeStr = $this->extractTimeString($value);
        if ($timeStr === null) {
            return null;
        }

        $timezone = (string) config('pkl.absensi.timezone', config('app.timezone', 'Asia/Jakarta'));
        $dateStr = $this->resolveAnchorDate($attributes['tanggal'] ?? null, $timezone);

        $carbon = Carbon::createFromFormat('Y-m-d H:i:s', $dateStr . ' ' . $timeStr, $timezone);

        return $carbon instanceof Carbon
            ? $carbon->settings(['toStringFormat' => 'H:i:s'])
            : null;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $this->extractTimeString($value);
    }

    public function serialize(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $this->extractTimeString($value);
    }

    private function extractTimeString(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('H:i:s');
        }

        $str = trim((string) $value);
        if ($str === '') {
            return null;
        }

        if (preg_match('/(\d{2}:\d{2}:\d{2})/', $str, $matches)) {
            return $matches[1];
        }

        if (preg_match('/^(\d{2}:\d{2})$/', $str, $matches)) {
            return $matches[1] . ':00';
        }

        try {
            return Carbon::parse($str)->format('H:i:s');
        } catch (\Throwable) {
            return null;
        }
    }

    private function resolveAnchorDate(mixed $rawTanggal, string $timezone): string
    {
        if ($rawTanggal instanceof \DateTimeInterface) {
            return $rawTanggal->format('Y-m-d');
        }

        if (is_string($rawTanggal) && trim($rawTanggal) !== '') {
            try {
                return Carbon::parse($rawTanggal, $timezone)->format('Y-m-d');
            } catch (\Throwable) {
                // Fall back to today below
            }
        }

        return Carbon::today($timezone)->toDateString();
    }
}
