<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validation rules for updating an existing Penempatan PKL.
 *
 * Ignores the current record for unique constraints.
 */
class UpdatePenempatanPKLRequest extends FormRequest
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
        /** @var \App\Models\PenempatanPKL|string|null $penempatanPkl */
        $penempatanPkl = $this->route('penempatan_pkl');

        $penempatanPklId = $penempatanPkl instanceof \App\Models\PenempatanPKL ? $penempatanPkl->id : $penempatanPkl;

        return [
            'periode_pkl_id' => ['required', 'integer', 'exists:periode_pkl,id'],
            'guru_id' => ['required', 'integer', 'exists:guru,id'],
            'dudi_id' => ['required', 'integer', 'exists:dudi,id'],
            'shift_id' => [
                'nullable',
                'integer',
                Rule::exists('dudi_shifts', 'id')->where(function ($q): void {
                    $q->where('dudi_id', $this->input('dudi_id'))->whereNull('deleted_at');
                }),
            ],
            'siswa_id' => [
                'required', 
                'integer', 
                'exists:siswa,id', 
                Rule::unique('penempatan_pkl', 'siswa_id')
                    ->where('periode_pkl_id', $this->periode_pkl_id)
                    ->ignore($penempatanPklId)
                    ->withoutTrashed(),
            ],
            'tanggal_mulai' => ['nullable', 'date'],
            'tanggal_selesai' => ['nullable', 'date', 'after_or_equal:tanggal_mulai'],
            'status' => ['required', 'string', 'in:pending,aktif,selesai,dibatalkan'],
            'catatan' => ['nullable', 'string'],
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
            'periode_pkl_id' => 'Periode PKL',
            'guru_id' => 'Guru Pembimbing',
            'dudi_id' => 'Perusahaan/DUDI',
            'siswa_id' => 'Siswa',
            'tanggal_mulai' => 'Tanggal Mulai',
            'tanggal_selesai' => 'Tanggal Selesai',
            'status' => 'Status',
            'catatan' => 'Catatan',
        ];
    }
}
