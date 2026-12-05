<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validation rules for updating an existing Aktivitas.
 *
 * Only allowed when status is 'draft'.
 */
class UpdateAktivitasRequest extends FormRequest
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
        $isSuperAdmin = $this->user()?->hasRole('Super Admin') ?? false;

        $rules = [
            'jam_mulai' => ['nullable'],
            'jam_selesai' => ['nullable', 'after_or_equal:jam_mulai'],
            'judul' => ['required', 'string', 'max:255'],
            'deskripsi' => ['nullable', 'string'],
            'hasil' => ['nullable', 'string'],
            'kendala' => ['nullable', 'string'],
            'solusi' => ['nullable', 'string'],
            'alasan_terlambat' => ['nullable', 'string', 'max:1000'],
            'foto_kegiatan' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:8192'],
        ];

        if ($isSuperAdmin) {
            $rules['penempatan_pkl_id'] = ['sometimes', 'required', 'integer', 'exists:penempatan_pkl,id'];
            $rules['tanggal'] = ['sometimes', 'required', 'date'];
            $rules['status'] = ['nullable', 'string', 'in:draft,menunggu_validasi,disetujui,ditolak'];
            $rules['catatan_reviewer'] = ['nullable', 'string', 'max:1000'];
            $rules['catatan_guru'] = ['nullable', 'string', 'max:1000'];
        }

        return $rules;
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'tanggal' => 'Tanggal',
            'jam_mulai' => 'Jam Mulai',
            'jam_selesai' => 'Jam Selesai',
            'judul' => 'Judul Aktivitas',
            'deskripsi' => 'Deskripsi',
            'hasil' => 'Hasil',
            'kendala' => 'Kendala',
            'solusi' => 'Solusi',
            'foto_kegiatan' => 'Foto Kegiatan',
        ];
    }

    /**
     * Get the error messages for the defined validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'foto_kegiatan.image' => 'Foto kegiatan harus berupa file gambar yang valid.',
            'foto_kegiatan.mimes' => 'Format foto kegiatan harus JPEG, JPG, PNG, atau WEBP.',
            'foto_kegiatan.max' => 'Ukuran foto kegiatan maksimal 8 MB.',
        ];
    }
}

