<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Validation rules for creating a new Aktivitas.
 */
class StoreAktivitasRequest extends FormRequest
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
        $timezone = (string) config('pkl.absensi.timezone', 'Asia/Jakarta');
        $maxBackdateDays = max(0, (int) config('pkl.aktivitas.max_backdate_days', 2));
        $today = Carbon::today($timezone)->toDateString();
        $minDate = Carbon::today($timezone)->subDays($maxBackdateDays)->toDateString();

        $tanggalRules = $isSuperAdmin
            ? ['required', 'date']
            : ['required', 'date', "after_or_equal:{$minDate}", "before_or_equal:{$today}"];

        return [
            'penempatan_pkl_id' => ['required', 'integer', 'exists:penempatan_pkl,id'],
            'tanggal' => $tanggalRules,
            'alasan_terlambat' => [
                Rule::requiredIf(function () use ($today, $isSuperAdmin): bool {
                    if ($isSuperAdmin) {
                        return false;
                    }
                    $tanggalInput = $this->input('tanggal');
                    return is_string($tanggalInput) && $tanggalInput !== '' && $tanggalInput < $today;
                }),
                'nullable',
                'string',
                'max:1000',
            ],
            'jam_mulai' => ['nullable'],
            'jam_selesai' => ['nullable', 'after_or_equal:jam_mulai'],
            'judul' => ['required', 'string', 'max:255'],
            'deskripsi' => ['nullable', 'string'],
            'hasil' => ['nullable', 'string'],
            'kendala' => ['nullable', 'string'],
            'solusi' => ['nullable', 'string'],
            'status' => $isSuperAdmin
                ? ['nullable', 'string', 'in:draft,menunggu_validasi,disetujui,ditolak']
                : ['prohibited'],
            'foto_kegiatan' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:8192'],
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
            'penempatan_pkl_id' => 'Penempatan PKL',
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
            'tanggal.after_or_equal' => 'Tanggal pengisian kegiatan maksimal mundur ' . max(0, (int) config('pkl.aktivitas.max_backdate_days', 2)) . ' hari dari hari ini.',
            'tanggal.before_or_equal' => 'Tanggal kegiatan tidak boleh melebihi hari ini.',
            'alasan_terlambat.required' => 'Alasan keterlambatan wajib diisi untuk pengisian kegiatan di luar hari ini.',
        ];
    }
}

