<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\PenempatanPKL;
use App\Models\Penilaian;
use App\Services\PenilaianService;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Penilaian>
 */
class PenilaianFactory extends Factory
{
    protected $model = Penilaian::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $kehadiran = fake()->numberBetween(70, 100);
        $kerjasama = fake()->numberBetween(70, 100);
        $komunikasi = fake()->numberBetween(70, 100);
        $problemSolving = fake()->numberBetween(70, 100);
        $teknis = fake()->numberBetween(70, 100);
        $inisiatif = fake()->numberBetween(70, 100);

        $nilaiAkhir = round((
            ($kehadiran * 4)
            + ($kerjasama * 2)
            + ($komunikasi * 2)
            + ($problemSolving * 2)
            + ($teknis * 2)
            + ($inisiatif * 2)
        ) / 14, 2);

        return [
            'penempatan_pkl_id' => PenempatanPKL::factory(),
            'dinilai_oleh' => null,
            'nilai_kehadiran' => $kehadiran,
            'nilai_kerjasama' => $kerjasama,
            'nilai_komunikasi' => $komunikasi,
            'nilai_problem_solving' => $problemSolving,
            'nilai_teknis' => $teknis,
            'nilai_inisiatif' => $inisiatif,
            'nilai_akhir' => $nilaiAkhir,
            'predikat' => PenilaianService::calculatePredikatStatic($nilaiAkhir),
            'status' => fake()->randomElement(['draft', 'final']),
            'tanggal_penilaian' => fake()->optional()->date(),
            'catatan' => fake()->optional()->sentence(),
            'catatan_guru' => null,
        ];
    }
}
