<?php

declare(strict_types=1);

namespace App\Http\Controllers\Dudi;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateOperasionalRequest;
use App\Models\Absensi;
use App\Models\Dudi;
use App\Models\HariLibur;
use App\Services\Interfaces\PenilaianServiceInterface;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * DUDI Operational Settings Controller.
 *
 * Allows DUDI users to configure their working hours and operational days.
 * The authenticated DUDI user can only edit their own settings.
 */
class OperasionalController extends Controller
{
    public function __construct(
        private readonly PenilaianServiceInterface $penilaianService,
    ) {}
    /**
     * Show the operational settings form.
     */
    public function edit(): View
    {
        $dudi = $this->getAuthenticatedDudi();

        // Format time values for the form inputs (H:i format)
        $jamMasuk = $this->formatTimeForInput($dudi->jam_masuk, '08:00');
        $batasTerlambat = $this->formatTimeForInput($dudi->batas_terlambat, '08:15');
        $batasSangatTerlambat = $this->formatTimeForInput($dudi->batas_sangat_terlambat, '09:00');
        $jamPulang = $this->formatTimeForInput($dudi->jam_pulang, '16:00');
        $hariOperasional = $dudi->getEffectiveHariOperasional();
        $shifts = $dudi->shifts()->get();
        $dailySchedules = $dudi->getDailyScheduleMatrix();
        $hasScheduleConfigured = $dudi->hasOperationalScheduleConfigured();

        return view('dudi.operasional.edit', compact(
            'dudi',
            'jamMasuk',
            'batasTerlambat',
            'batasSangatTerlambat',
            'jamPulang',
            'hariOperasional',
            'shifts',
            'dailySchedules',
            'hasScheduleConfigured',
        ));
    }

    /**
     * Update the operational settings.
     */
    public function update(UpdateOperasionalRequest $request): RedirectResponse
    {
        $dudi = $this->getAuthenticatedDudi();
        $data = $request->validated();

        $updatePayload = [];
        if (! empty($data['jam_masuk'])) {
            $updatePayload['jam_masuk'] = $data['jam_masuk'] . ':00';
        }
        if (! empty($data['batas_terlambat'])) {
            $updatePayload['batas_terlambat'] = $data['batas_terlambat'] . ':00';
        }
        if (! empty($data['batas_sangat_terlambat'])) {
            $updatePayload['batas_sangat_terlambat'] = $data['batas_sangat_terlambat'] . ':00';
        }
        if (! empty($data['jam_pulang'])) {
            $updatePayload['jam_pulang'] = $data['jam_pulang'] . ':00';
        }
        if (! empty($data['hari_operasional'])) {
            $updatePayload['hari_operasional'] = $data['hari_operasional'];
        }

        if ($updatePayload !== []) {
            $dudi->update($updatePayload);
        }

        if (! empty($data['daily_hours']) && is_array($data['daily_hours'])) {
            $dudi->syncDailyOperationalHours(
                $data['daily_hours'],
                $request->boolean('retroactive_confirm'),
                Auth::id() !== null ? (int) Auth::id() : null,
                $data['alasan_perubahan'] ?? null,
            );
        }

        // Sinkronisasi absensi khusus DUDI ini saja: koreksi alfa otomatis pada hari yang kini libur & hitung ulang nilai non-final
        $timezone = (string) config('pkl.absensi.timezone', 'Asia/Jakarta');
        $dudi->load('operationalHours');
        $staleAlphas = Absensi::query()
            ->whereHas('penempatanPKL', fn ($q) => $q->where('dudi_id', $dudi->id))
            ->whereIn('status', [\App\Enums\AbsensiStatus::ALPHA->value, 'alfa'])
            ->whereNull('jam_masuk')
            ->whereNull('jam_keluar')
            ->get();

        foreach ($staleAlphas as $alphaRow) {
            $tgl = $alphaRow->tanggal->format('Y-m-d');
            $c = Carbon::parse($tgl, $timezone);
            if (HariLibur::isHoliday($tgl) || ! $dudi->isHariOperasionalOnDate($c)) {
                $alphaRow->delete();
            }
        }

        $this->penilaianService->recalculateForScope(dudiId: $dudi->id);

        return redirect()
            ->route('dudi.operasional.edit')
            ->with('success', 'Pengaturan operasional berhasil disimpan.');
    }

    /**
     * Get the DUDI model for the currently authenticated user.
     */
    private function getAuthenticatedDudi(): Dudi
    {
        $dudi = Auth::user()?->getEffectiveDudi();

        if ($dudi === null) {
            abort(403, 'Data DUDI tidak ditemukan.');
        }

        return $dudi;
    }

    /**
     * Format a time value for HTML time input (H:i).
     */
    private function formatTimeForInput(mixed $value, string $default): string
    {
        if ($value === null) {
            return $default;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('H:i');
        }

        // Handle string like "08:15:00"
        $str = (string) $value;
        if (preg_match('/^(\d{2}:\d{2})/', $str, $matches)) {
            return $matches[1];
        }

        return $default;
    }
}
