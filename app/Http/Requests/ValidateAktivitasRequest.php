<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validation rules for guru validation of an Aktivitas.
 *
 * Guru can only approve or reject, not edit content.
 */
class ValidateAktivitasRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', 'in:disetujui,ditolak'],
            'catatan_reviewer' => ['nullable', 'string', 'max:1000'],
            'catatan_guru' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'status' => 'Status Validasi',
            'catatan_reviewer' => 'Catatan DUDI',
            'catatan_guru' => 'Catatan Guru',
        ];
    }
}

