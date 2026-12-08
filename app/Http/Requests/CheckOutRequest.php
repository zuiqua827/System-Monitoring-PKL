<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CheckOutRequest extends FormRequest
{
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
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $requirePhoto = (bool) config('pkl.absensi.require_photo', true);
        $allowGallery = (bool) config('pkl.absensi.allow_gallery_upload', false);
        $maxKb = (int) config('pkl.absensi.max_photo_size_kb', 5120);

        $fotoBase64Rules = [
            $requirePhoto ? ($allowGallery ? 'required_without:foto_pulang' : 'required') : 'nullable',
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

        $fotoPulangRules = $allowGallery
            ? [
                $requirePhoto ? 'required_without:foto_base64' : 'nullable',
                'nullable',
                'image',
                'mimes:jpeg,png,jpg',
                "max:{$maxKb}",
            ]
            : ['prohibited'];

        return [
            'foto_pulang' => $fotoPulangRules,
            'foto_base64' => $fotoBase64Rules,
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'lokasi_pulang' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'foto_pulang.required_without' => 'Foto Check Out wajib diambil melalui kamera atau diunggah.',
            'foto_pulang.prohibited' => 'Upload foto dari galeri tidak diizinkan. Silakan gunakan kamera langsung.',
            'foto_base64.required' => 'Foto Check Out wajib diambil langsung menggunakan kamera.',
            'foto_base64.required_without' => 'Foto Check Out wajib diambil melalui kamera atau diunggah.',
            'latitude.between' => 'Koordinat latitude tidak valid.',
            'longitude.between' => 'Koordinat longitude tidak valid.',
        ];
    }

    public function attributes(): array
    {
        return [
            'foto_pulang' => 'Foto Pulang',
            'foto_base64' => 'Foto Kamera',
            'latitude' => 'Latitude',
            'longitude' => 'Longitude',
            'accuracy' => 'Akurasi GPS',
            'lokasi_pulang' => 'Lokasi Pulang',
        ];
    }

    /**
     * @param string|null $key
     * @param mixed $default
     * @return array<string, mixed>
     */
    public function validated($key = null, $default = null): array
    {
        $data = parent::validated();

        // If base64 photo is provided, remove foto_pulang (file upload) validation
        if (!empty($data['foto_base64'])) {
            $data['foto_pulang'] = null;
        }

        return $data;
    }
}
