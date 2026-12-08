<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validation rules for Check In.
 *
 * Supports:
 * - Camera capture (foto_base64) or file upload (foto_masuk)
 */
class CheckInRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merged = [];
        foreach (['latitude', 'longitude', 'accuracy'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $trimmed = trim((string) $this->input($field));
                $merged[$field] = $trimmed === '' ? null : str_replace(',', '.', $trimmed);
            }
        }
        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $requirePhoto = (bool) config('pkl.absensi.require_photo', true);
        $allowGallery = (bool) config('pkl.absensi.allow_gallery_upload', false);
        $maxKb = (int) config('pkl.absensi.max_photo_size_kb', 5120);

        $fotoBase64Rules = [
            $requirePhoto ? ($allowGallery ? 'required_without:foto_masuk' : 'required') : 'nullable',
            'nullable',
            'string',
            function (string $attribute, mixed $value, \Closure $fail) use ($maxKb): void {
                if (!is_string($value) || $value === '') {
                    return;
                }
                if (str_contains($value, 'base64,')) {
                    if (!preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,/i', $value)) {
                        $fail('Format foto kamera harus berupa gambar JPEG, PNG, atau WEBP.');
                        return;
                    }
                    $value = substr($value, strpos($value, 'base64,') + 7);
                }
                $decoded = base64_decode($value, true);
                if ($decoded === false || @getimagesizefromstring($decoded) === false) {
                    $fail('Data foto kamera tidak valid.');
                    return;
                }
                if (strlen($decoded) > $maxKb * 1024) {
                    $fail("Ukuran foto kamera maksimal {$maxKb} KB.");
                }
            },
        ];

        $fotoMasukRules = $allowGallery
            ? [
                $requirePhoto ? 'required_without:foto_base64' : 'nullable',
                'nullable',
                'image',
                'mimes:jpeg,png,jpg',
                "max:{$maxKb}",
            ]
            : ['prohibited'];

        return [
            'shift_id' => ['nullable', 'integer', 'exists:dudi_shifts,id'],
            'foto_masuk' => $fotoMasukRules,
            'foto_base64' => $fotoBase64Rules,
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'lokasi_masuk' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'foto_masuk.required_without' => 'Foto Check In wajib diambil melalui kamera atau diunggah.',
            'foto_masuk.prohibited' => 'Upload foto dari galeri tidak diizinkan. Silakan gunakan kamera langsung.',
            'foto_base64.required' => 'Foto Check In wajib diambil langsung menggunakan kamera.',
            'foto_base64.required_without' => 'Foto Check In wajib diambil melalui kamera atau diunggah.',
            'latitude.between' => 'Koordinat latitude tidak valid.',
            'longitude.between' => 'Koordinat longitude tidak valid.',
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
            'foto_masuk' => 'Foto Masuk',
            'foto_base64' => 'Foto Kamera',
            'latitude' => 'Latitude',
            'longitude' => 'Longitude',
            'accuracy' => 'Akurasi GPS',
            'lokasi_masuk' => 'Lokasi Masuk',
        ];
    }

    /**
     * Get the validated data with proper handling of base64 photo.
     *
     * @return array<string, mixed>
     */
    public function validated($key = null, $default = null): array
    {
        $data = parent::validated();

        // If base64 photo is provided, remove foto_masuk (file upload) validation
        if (!empty($data['foto_base64'])) {
            $data['foto_masuk'] = null;
        }

        return $data;
    }
}
