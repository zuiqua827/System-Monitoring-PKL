<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validation rules for updating an existing Periode PKL.
 */
class UpdatePeriodePKLRequest extends FormRequest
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
        $periodePkl = $this->route('periode_pkl');
        $periodePklId = $periodePkl instanceof \App\Models\PeriodePKL ? $periodePkl->id : $periodePkl;

        return [
            'nama' => ['required', 'string', 'max:255', Rule::unique('periode_pkl', 'nama')->ignore($periodePklId)->withoutTrashed()],
            'tahun_ajaran' => ['required', 'string', 'max:9', 'regex:/^\d{4}\/\d{4}$/'],
            'tanggal_mulai' => ['required', 'date'],
            'tanggal_selesai' => ['required', 'date', 'after_or_equal:tanggal_mulai'],
            'status' => ['required', 'string', 'in:Persiapan,Aktif,Selesai,Ditutup'],
            'tanggal_efektif_penilaian' => ['nullable', 'date'],
            'keterangan' => ['nullable', 'string'],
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
            'nama' => 'Nama Periode',
            'tahun_ajaran' => 'Tahun Ajaran',
            'tanggal_mulai' => 'Tanggal Mulai',
            'tanggal_selesai' => 'Tanggal Selesai',
            'status' => 'Status',
            'tanggal_efektif_penilaian' => 'Tanggal Efektif Penilaian Keterlambatan',
            'keterangan' => 'Keterangan',
        ];
    }

    /**
     * Get the validation messages that apply to the request.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tahun_ajaran.regex' => 'Format Tahun Ajaran harus seperti 2026/2027.',
            'tanggal_selesai.after_or_equal' => 'Tanggal selesai harus setelah atau sama dengan tanggal mulai.',
        ];
    }
}
