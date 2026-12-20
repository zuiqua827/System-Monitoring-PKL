<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StorePengajuanKetidakhadiranRequest extends FormRequest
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
            'tanggal' => ['required', 'date'],
            'jenis' => ['required', 'in:izin,sakit'],
            'alasan' => ['required', 'string', 'min:5', 'max:500'],
            'lampiran' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'mimetypes:image/jpeg,image/png,image/webp,application/pdf', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tanggal.required' => 'Tanggal ketidakhadiran wajib diisi.',
            'tanggal.date' => 'Format tanggal ketidakhadiran tidak valid.',
            'jenis.required' => 'Jenis ketidakhadiran (Izin atau Sakit) wajib dipilih.',
            'jenis.in' => 'Jenis ketidakhadiran harus berupa Izin atau Sakit.',
            'alasan.required' => 'Alasan ketidakhadiran wajib diisi.',
            'alasan.min' => 'Alasan ketidakhadiran minimal 5 karakter.',
            'alasan.max' => 'Alasan ketidakhadiran maksimal 500 karakter.',
            'lampiran.file' => 'Lampiran harus berupa berkas yang valid.',
            'lampiran.mimes' => 'Format lampiran hanya mendukung JPG, JPEG, PNG, WEBP, atau PDF.',
            'lampiran.max' => 'Ukuran file lampiran maksimal 5 MB.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'tanggal' => 'Tanggal',
            'jenis' => 'Jenis Ketidakhadiran',
            'alasan' => 'Alasan',
            'lampiran' => 'Lampiran',
        ];
    }
}
