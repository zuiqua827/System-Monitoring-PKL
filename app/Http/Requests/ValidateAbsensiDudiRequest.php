<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ValidateAbsensiDudiRequest extends FormRequest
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
            'status_validasi' => ['required', 'string', 'in:disetujui,ditolak'],
            'catatan_validasi' => ['nullable', 'required_if:status_validasi,ditolak', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'status_validasi' => 'Status Validasi',
            'catatan_validasi' => 'Catatan Validasi',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status_validasi.required' => 'Tindakan validasi wajib dipilih.',
            'status_validasi.in' => 'Status validasi harus Disetujui atau Ditolak.',
            'catatan_validasi.required_if' => 'Catatan wajib diisi apabila kehadiran ditolak.',
        ];
    }
}
