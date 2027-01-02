<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validation rules for updating DUDI Operational Settings.
 */
class UpdateOperasionalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $requireDefault = ! $this->boolean('_daily_only');

        return [
            '_daily_only'                      => ['nullable', 'boolean'],
            'retroactive_confirm'              => ['nullable', 'boolean'],
            'alasan_perubahan'                 => ['nullable', 'string', 'max:500'],
            'jam_masuk'                        => [$requireDefault ? 'required' : 'nullable', 'date_format:H:i'],
            'batas_terlambat'                  => [$requireDefault ? 'required' : 'nullable', 'date_format:H:i', 'after_or_equal:jam_masuk'],
            'batas_sangat_terlambat'           => [$requireDefault ? 'required' : 'nullable', 'date_format:H:i', 'after_or_equal:batas_terlambat'],
            'jam_pulang'                       => [$requireDefault ? 'required' : 'nullable', 'date_format:H:i', 'after:batas_sangat_terlambat'],
            'hari_operasional'                 => [$requireDefault && ! $this->has('daily_hours') ? 'required' : 'nullable', 'array'],
            'hari_operasional.*'               => ['string', 'in:senin,selasa,rabu,kamis,jumat,sabtu,minggu'],
            'daily_hours'                      => ['nullable', 'array'],
            'daily_hours.*.is_libur'           => ['nullable', 'boolean'],
            'daily_hours.*.jam_masuk'          => ['nullable', 'date_format:H:i'],
            'daily_hours.*.jam_pulang'         => ['nullable', 'date_format:H:i'],
            'daily_hours.*.toleransi_menit'    => ['nullable', 'integer', 'min:0', 'max:180'],
        ];
    }

    public function withValidator(\Illuminate\Validation\Validator $validator): void
    {
        $validator->after(function (\Illuminate\Validation\Validator $validator): void {
            $dailyHours = $this->input('daily_hours');
            if (! is_array($dailyHours)) {
                return;
            }

            $hasActiveDay = false;
            foreach (\App\Models\DudiOperationalHour::DAY_LABELS as $dayOfWeek => $dayLabel) {
                $row = $dailyHours[$dayOfWeek] ?? $dailyHours[(string) $dayOfWeek] ?? null;
                if (! is_array($row)) {
                    continue;
                }

                $isLibur = filter_var($row['is_libur'] ?? false, FILTER_VALIDATE_BOOLEAN);
                if ($isLibur) {
                    continue;
                }

                $hasActiveDay = true;
                $masuk = $row['jam_masuk'] ?? null;
                $pulang = $row['jam_pulang'] ?? null;

                if (empty($masuk)) {
                    $validator->errors()->add("daily_hours.{$dayOfWeek}.jam_masuk", "Jam masuk hari {$dayLabel} wajib diisi jika tidak libur.");
                }
                if (empty($pulang)) {
                    $validator->errors()->add("daily_hours.{$dayOfWeek}.jam_pulang", "Jam pulang hari {$dayLabel} wajib diisi jika tidak libur.");
                }
                if (! empty($masuk) && ! empty($pulang) && $pulang <= $masuk) {
                    $validator->errors()->add("daily_hours.{$dayOfWeek}.jam_pulang", "Jam pulang hari {$dayLabel} harus lebih akhir dari jam masuk.");
                }
            }

            if (! $hasActiveDay) {
                $validator->errors()->add('daily_hours', 'Minimal satu hari dalam seminggu harus aktif (tidak semua libur).');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'jam_masuk'              => 'Jam Masuk',
            'batas_terlambat'        => 'Batas Terlambat',
            'batas_sangat_terlambat' => 'Batas Sangat Terlambat',
            'jam_pulang'             => 'Jam Pulang',
            'hari_operasional'       => 'Hari Operasional',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'hari_operasional.required' => 'Pilih minimal satu hari operasional.',
            'hari_operasional.min'      => 'Pilih minimal satu hari operasional.',
            'batas_terlambat.after_or_equal' => 'Batas Terlambat harus sama atau setelah Jam Masuk.',
            'batas_sangat_terlambat.after_or_equal' => 'Batas Sangat Terlambat harus sama atau setelah Batas Terlambat.',
            'jam_pulang.after' => 'Jam Pulang harus setelah Batas Sangat Terlambat.',
        ];
    }
}
