<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreDudiShiftRequest extends FormRequest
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
        return [
            'nama_shift' => ['required', 'string', 'max:100'],
            'jam_masuk' => ['required', 'date_format:H:i'],
            'jam_pulang' => ['required', 'date_format:H:i'],
            'toleransi_menit' => ['nullable', 'integer', 'min:0', 'max:180'],
            'is_overnight' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator(\Illuminate\Validation\Validator $validator): void
    {
        $validator->after(function (\Illuminate\Validation\Validator $v): void {
            $jamMasuk = (string) $this->input('jam_masuk', '');
            $jamPulang = (string) $this->input('jam_pulang', '');
            $isOvernight = $this->boolean('is_overnight');

            if ($jamMasuk !== '' && $jamPulang !== '' && ! $isOvernight && $jamPulang <= $jamMasuk) {
                $v->errors()->add('jam_pulang', 'Jam Pulang harus setelah Jam Masuk, kecuali Shift Malam (Melewati Tengah Malam / Overnight).');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'nama_shift' => 'Nama Shift',
            'jam_masuk' => 'Jam Masuk',
            'jam_pulang' => 'Jam Pulang',
            'toleransi_menit' => 'Toleransi Keterlambatan (Menit)',
            'is_overnight' => 'Melewati Tengah Malam',
            'is_active' => 'Status Aktif',
        ];
    }
}
