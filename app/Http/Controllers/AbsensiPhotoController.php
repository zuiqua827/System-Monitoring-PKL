<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Absensi;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serve sensitive attendance photos from private storage with Policy authorization.
 */
class AbsensiPhotoController extends Controller
{
    public function __invoke(int $id, string $type): StreamedResponse
    {
        $absensi = Absensi::with('penempatanPKL')->findOrFail($id);

        $this->authorize('view', $absensi);

        $path = $type === 'masuk' ? $absensi->foto_masuk : $absensi->foto_pulang;
        if (empty($path)) {
            abort(404, 'Foto tidak ditemukan.');
        }

        $primaryDisk = (string) config('pkl.absensi.photo_disk', 'local');
        if (Storage::disk($primaryDisk)->exists($path)) {
            return Storage::disk($primaryDisk)->response($path);
        }

        // Fallback for legacy photos previously stored on public disk
        if ($primaryDisk !== 'public' && Storage::disk('public')->exists($path)) {
            return Storage::disk('public')->response($path);
        }

        abort(404, 'File foto tidak ditemukan.');
    }
}
