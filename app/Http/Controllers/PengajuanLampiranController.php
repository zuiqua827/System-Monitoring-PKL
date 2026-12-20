<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\PengajuanKetidakhadiran;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serve absence attachment documents (surat dokter/izin) from private storage
 * with strict role & placement ownership checks.
 */
class PengajuanLampiranController extends Controller
{
    public function __invoke(Request $request, int $pengajuan): StreamedResponse
    {
        /** @var User|null $user */
        $user = $request->user();
        if (! $user) {
            abort(403);
        }

        $record = PengajuanKetidakhadiran::with('penempatanPKL')->findOrFail($pengajuan);
        $penempatan = $record->penempatanPKL;

        $authorized = false;
        if ($user->hasRole(UserRole::SUPER_ADMIN->value)) {
            $authorized = true;
        } elseif ($user->hasRole(UserRole::SISWA->value)) {
            $authorized = $penempatan !== null && $user->siswa !== null && (int) $penempatan->siswa_id === (int) $user->siswa->id;
        } elseif ($user->hasRole(UserRole::DUDI->value)) {
            $dudi = $user->getEffectiveDudi() ?? $user->dudi;
            $authorized = $penempatan !== null && $dudi !== null && (int) $penempatan->dudi_id === (int) $dudi->id;
        } elseif ($user->hasRole(UserRole::GURU->value)) {
            $authorized = $penempatan !== null && $user->guru !== null && (int) $penempatan->guru_id === (int) $user->guru->id;
        }

        if (! $authorized) {
            abort(403, 'Anda tidak memiliki akses ke lampiran ini.');
        }

        $path = ltrim((string) $record->lampiran, '/');
        if ($path === '' || str_contains($path, '..')) {
            abort(404, 'Lampiran tidak ditemukan.');
        }

        if (Storage::disk('local')->exists($path)) {
            return Storage::disk('local')->response($path);
        }

        // Fallback for legacy files stored on public disk
        if (Storage::disk('public')->exists($path)) {
            return Storage::disk('public')->response($path);
        }

        abort(404, 'File lampiran tidak ditemukan.');
    }
}
