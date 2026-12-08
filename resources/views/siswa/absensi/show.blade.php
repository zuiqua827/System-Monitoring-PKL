@php
    /**
     * @var \App\Models\Absensi $absensi
     * @var array|null $statusDetails
     */
    use App\Enums\AbsensiStatus;
    use App\Enums\StatusValidasi;
    $resolvedDetails = $statusDetails ?? $absensi->getPresensiStatusDetails($absensi->penempatanPKL?->dudi);
    $statusBadge = $resolvedDetails['overall'] ?? $absensi->getResolvedStatusBadge($absensi->penempatanPKL?->dudi);
@endphp

@extends('layouts.app')

@section('title', 'Detail Presensi')

@section('content')
<div class="px-4 py-4 sm:px-6 sm:py-8 lg:px-8">
    <div class="mx-auto max-w-4xl">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-blue-600">Presensi</p>
                <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Detail Presensi</h1>
            </div>
            <a href="{{ route('siswa.absensi.index') }}" class="inline-flex items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-5 py-2.5 text-sm font-semibold text-slate-700 shadow-card-sm transition hover:bg-slate-50">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" /></svg>
                Kembali
            </a>
        </div>

        @if(session('success'))
            <div class="mt-4 rounded-2xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm font-medium text-emerald-800 shadow-card-sm">
                {{ session('success') }}
            </div>
        @endif

        @if(session('error'))
            <div class="mt-4 rounded-2xl border border-red-200 bg-red-50 px-5 py-4 text-sm font-medium text-red-800 shadow-card-sm">
                {{ session('error') }}
            </div>
        @endif

        @if($errors->any())
            <div class="mt-4 rounded-2xl border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-800 shadow-card-sm">
                <p class="font-bold">Gagal mengirim ulang bukti kehadiran:</p>
                <ul class="mt-1.5 list-disc space-y-1 pl-5 text-xs sm:text-sm">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="mt-6 rounded-2xl border border-slate-200 bg-white shadow-card-sm">
            <div class="border-b border-slate-100 px-6 py-5">
                <h3 class="text-base font-bold text-slate-900">Detail Presensi</h3>
            </div>
            <div class="grid gap-px overflow-hidden rounded-b-2xl bg-slate-100 sm:grid-cols-1 sm:grid-cols-2">
                <div class="bg-white px-6 py-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Tanggal</p>
                    <p class="mt-1 text-sm font-medium text-slate-900">{{ $absensi->tanggal ? $absensi->tanggal->format('d/m/Y') : '-' }}</p>
                </div>
                <div class="bg-white px-6 py-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Status</p>
                    <div class="mt-1">
                        <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-bold {{ $statusBadge['badge_color'] }}">
                            <span class="h-1.5 w-1.5 rounded-full {{ $statusBadge['dot_color'] }}"></span>
                            {{ $statusBadge['label'] }}
                        </span>
                    </div>
                </div>
                <div class="bg-white px-6 py-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Jam Masuk</p>
                    <div class="mt-1 flex flex-wrap items-center gap-2">
                        <p class="text-sm font-medium text-slate-900">{{ $absensi->jam_masuk ? $absensi->jam_masuk->format('H:i') : '-' }}</p>
                        @if($absensi->jam_masuk)
                            <span class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-bold {{ $resolvedDetails['check_in']['badge_color'] }}">
                                <span class="h-1.5 w-1.5 rounded-full {{ $resolvedDetails['check_in']['dot_color'] ?? $statusBadge['dot_color'] }}"></span>
                                {{ $resolvedDetails['check_in']['status'] }}
                            </span>
                        @endif
                    </div>
                </div>
                <div class="bg-white px-6 py-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Jam Pulang</p>
                    <div class="mt-1 flex flex-wrap items-center gap-2">
                        <p class="text-sm font-medium text-slate-900">{{ $absensi->jam_keluar ? $absensi->jam_keluar->format('H:i') : '-' }}</p>
                        <span class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-bold {{ $resolvedDetails['check_out']['badge_color'] }}">
                            {{ $resolvedDetails['check_out']['status'] }}
                        </span>
                    </div>
                </div>
                @if(!empty($resolvedDetails['schedule']))
                <div class="bg-white px-6 py-4 sm:col-span-2">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Jadwal Acuan ({{ $resolvedDetails['schedule']['timezone'] }})</p>
                    <p class="mt-1 text-sm text-slate-700">
                        @if(!empty($resolvedDetails['schedule']['shift_name']))
                            <span class="font-semibold text-indigo-700">{{ $resolvedDetails['schedule']['shift_name'] }}</span> ·
                        @endif
                        Masuk {{ $resolvedDetails['schedule']['jam_masuk'] }} (Batas Tepat Waktu: {{ $resolvedDetails['schedule']['batas_terlambat'] }}) · Pulang {{ $resolvedDetails['schedule']['jam_pulang'] }}
                    </p>
                </div>
                @endif
                @php
                    $validasiEnum = StatusValidasi::tryFrom((string) ($absensi->status_validasi ?? ''));
                @endphp
                @if($validasiEnum)
                <div class="bg-white px-6 py-4 sm:col-span-2">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Validasi DUDI</p>
                    <div class="mt-1 flex flex-wrap items-center gap-2">
                        <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-bold {{ $validasiEnum->badgeClasses() }}">
                            {{ $validasiEnum->label() }}
                        </span>
                        @if($absensi->validated_at)
                            <span class="text-xs text-slate-500">
                                Divalidasi oleh {{ $absensi->validatedBy?->name ?? 'DUDI' }} pada {{ $absensi->validated_at->translatedFormat('d M Y H:i') }}
                            </span>
                        @endif
                    </div>
                    @if($absensi->catatan_validasi)
                        <p class="mt-2 text-xs text-slate-600">{{ $absensi->catatan_validasi }}</p>
                    @endif
                    @if(!empty($absensi->riwayat_penolakan) && is_array($absensi->riwayat_penolakan))
                        <div class="mt-2 rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs text-slate-600">
                            <p class="font-semibold text-slate-700">Riwayat Catatan Sebelumnya:</p>
                            <ul class="mt-1 list-disc space-y-1 pl-4">
                                @foreach($absensi->riwayat_penolakan as $riwayat)
                                    <li>{{ is_array($riwayat) ? ($riwayat['catatan'] ?? json_encode($riwayat)) : $riwayat }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>
                @endif
                <div class="bg-white px-6 py-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Koordinat Masuk</p>
                    <p class="mt-1 text-sm font-medium text-slate-900">
                        @if($absensi->latitude_masuk !== null && $absensi->longitude_masuk !== null)
                            {{ number_format((float) $absensi->latitude_masuk, 6) }}, {{ number_format((float) $absensi->longitude_masuk, 6) }}
                        @else
                            {{ $absensi->lokasi_masuk ?? '-' }}
                        @endif
                    </p>
                </div>
                <div class="bg-white px-6 py-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Koordinat Pulang</p>
                    <p class="mt-1 text-sm font-medium text-slate-900">
                        @if($absensi->latitude_keluar !== null && $absensi->longitude_keluar !== null)
                            {{ number_format((float) $absensi->latitude_keluar, 6) }}, {{ number_format((float) $absensi->longitude_keluar, 6) }}
                        @else
                            {{ $absensi->lokasi_pulang ?? '-' }}
                        @endif
                    </p>
                </div>
                @if($absensi->jarak !== null)
                <div class="bg-white px-6 py-4 sm:col-span-2">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Jarak ke Titik PKL</p>
                    <p class="mt-1 text-sm font-medium text-slate-900">
                        {{ number_format((float) $absensi->jarak, 1) }} meter
                        @if($absensi->radius !== null)
                            <span class="text-xs text-slate-500">(Batas radius: {{ $absensi->radius }} m)</span>
                        @endif
                    </p>
                </div>
                @endif
                @if($absensi->foto_masuk)
                <div class="bg-white px-6 py-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Foto Masuk</p>
                    <img src="{{ route('absensi.foto', [$absensi->id, 'masuk']) }}" alt="Foto Masuk" class="mt-1 max-w-xs rounded-xl shadow-sm ring-1 ring-slate-200">
                </div>
                @endif
                @if($absensi->foto_pulang)
                <div class="bg-white px-6 py-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Foto Pulang</p>
                    <img src="{{ route('absensi.foto', [$absensi->id, 'pulang']) }}" alt="Foto Pulang" class="mt-1 max-w-xs rounded-xl shadow-sm ring-1 ring-slate-200">
                </div>
                @endif
                <div class="bg-white px-6 py-4 sm:col-span-2">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Keterangan</p>
                    <p class="mt-1 text-sm font-medium text-slate-900">{{ $absensi->keterangan ?: '-' }}</p>
                </div>
                <div class="bg-white px-6 py-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Guru Pembimbing</p>
                    <p class="mt-1 text-sm font-medium text-slate-900">{{ $absensi->penempatanPKL?->guru?->nama ?? '-' }}</p>
                </div>
                <div class="bg-white px-6 py-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Perusahaan</p>
                    <p class="mt-1 text-sm font-medium text-slate-900">{{ $absensi->penempatanPKL?->dudi?->nama_perusahaan ?? '-' }}</p>
                </div>
            </div>
        </div>

        @if($absensi->status_validasi === StatusValidasi::DITOLAK->value)
            <div class="mt-6 rounded-2xl border border-red-200 bg-white p-6 shadow-card-sm">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h3 class="text-base font-bold text-slate-900">Kirim Ulang Bukti Kehadiran (Revisi)</h3>
                        <p class="mt-1 text-sm text-slate-600">
                            Validasi DUDI sebelumnya berstatus <strong>Ditolak</strong>{{ $absensi->catatan_validasi ? ': ' . $absensi->catatan_validasi : '.' }} Silakan ambil ulang foto selfie beserta lokasi GPS untuk mengirim revisi ke DUDI.
                        </p>
                    </div>
                    <button type="button" id="btn-open-resubmit" class="inline-flex shrink-0 items-center justify-center rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700">
                        Kirim Ulang Kehadiran
                    </button>
                </div>

                <div id="resubmit-camera-workspace" class="mt-6 border-t border-slate-100 pt-6" style="display: none;">
                    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                        <div>
                            <div class="relative overflow-hidden rounded-2xl bg-slate-900" style="min-height: 280px;">
                                <video id="camera-preview" class="h-full w-full object-cover" style="display: none;" autoplay playsinline muted></video>
                                <canvas id="camera-canvas" class="w-full" style="display: none;"></canvas>
                                <img id="photo-preview" class="h-full w-full object-cover" style="display: none;" alt="Preview Foto Revisi">
                            </div>

                            <div id="camera-status" class="mt-2 text-sm" style="display: none;"></div>

                            <div class="mt-3 flex flex-wrap items-center gap-2">
                                <button type="button" id="btn-capture" class="inline-flex items-center rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-700" style="display: none;">Ambil Foto</button>
                                <button type="button" id="btn-switch-camera" class="inline-flex items-center rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50" style="display: none;">Ganti Kamera</button>
                                <button type="button" id="btn-retake" class="inline-flex items-center rounded-xl bg-amber-500 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-amber-600" style="display: none;">Ulang</button>
                                <button type="button" id="btn-confirm" class="inline-flex items-center rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50" style="display: none;">Konfirmasi &amp; Kirim Revisi</button>
                                <button type="button" id="btn-cancel-resubmit" class="inline-flex items-center rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50">Batal</button>
                            </div>
                        </div>

                        <div class="space-y-4">
                            <div class="space-y-3 rounded-2xl border border-slate-200 bg-slate-50 p-5">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <h4 class="text-sm font-bold text-slate-800">Status Lokasi GPS</h4>
                                    <button type="button" id="btn-retry-gps" class="inline-flex items-center rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50">Coba Lagi GPS</button>
                                </div>
                                <div>
                                    <span id="gps-status" class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-bold text-amber-800">Mencari lokasi...</span>
                                </div>
                                <div class="grid grid-cols-1 gap-2 sm:grid-cols-3 text-xs">
                                    <div class="rounded-xl border border-slate-200 bg-white p-3">
                                        <span class="text-slate-500">Latitude</span>
                                        <p id="gps-lat" class="mt-1 font-mono font-semibold text-slate-800">-</p>
                                    </div>
                                    <div class="rounded-xl border border-slate-200 bg-white p-3">
                                        <span class="text-slate-500">Longitude</span>
                                        <p id="gps-lng" class="mt-1 font-mono font-semibold text-slate-800">-</p>
                                    </div>
                                    <div class="rounded-xl border border-slate-200 bg-white p-3">
                                        <span class="text-slate-500">Akurasi</span>
                                        <p id="gps-accuracy" class="mt-1 font-mono font-semibold text-slate-800">-</p>
                                    </div>
                                </div>
                            </div>

                            <div id="camera-fallback-container" style="display: none;">
                                <div class="space-y-3 rounded-2xl border border-slate-200 bg-slate-50 p-5">
                                    <div id="file-upload-fallback" style="display: none;">
                                        <p class="mb-2 text-xs font-medium text-red-500">Kamera tidak tersedia. Upload foto manual:</p>
                                        <form id="fallback-upload-form" method="POST" action="{{ route('siswa.absensi.resubmit', $absensi->id) }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2">
                                            @csrf
                                            <input type="hidden" name="latitude" id="fallback_latitude" value="">
                                            <input type="hidden" name="longitude" id="fallback_longitude" value="">
                                            <input type="hidden" name="accuracy" id="fallback_accuracy" value="">
                                            <input type="hidden" name="shift_id" value="{{ $absensi->shift_id }}">
                                            <input type="file" name="foto_masuk" accept="image/*" class="text-sm text-slate-500 file:mr-2 file:rounded-lg file:border-0 file:bg-blue-50 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-blue-700 hover:file:bg-blue-100" />
                                            <button type="submit" class="inline-flex items-center rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-bold text-white transition hover:bg-blue-700">Kirim Revisi</button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <form id="resubmit-camera-form" method="POST" action="{{ route('siswa.absensi.resubmit', $absensi->id) }}" enctype="multipart/form-data" class="hidden">
                        @csrf
                        <input type="hidden" name="foto_base64" id="foto_base64" value="">
                        <input type="hidden" name="latitude" id="latitude" value="">
                        <input type="hidden" name="longitude" id="longitude" value="">
                        <input type="hidden" name="accuracy" id="accuracy" value="">
                        <input type="hidden" name="shift_id" value="{{ $absensi->shift_id }}">
                        <input type="hidden" name="lokasi_masuk" id="lokasi_masuk" value="">
                    </form>
                </div>
            </div>
        @endif
    </div>
</div>
@endsection

@if($absensi->status_validasi === StatusValidasi::DITOLAK->value)
@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const openBtn = document.getElementById('btn-open-resubmit');
        const cancelBtn = document.getElementById('btn-cancel-resubmit');
        const workspace = document.getElementById('resubmit-camera-workspace');
        if (!openBtn || !workspace) return;

        @php
            $resubmitWatermarkData = [
                'nama_siswa' => $absensi->penempatanPKL?->siswa?->nama,
                'nama_dudi' => $absensi->penempatanPKL?->dudi?->nama_perusahaan,
                'nis' => $absensi->penempatanPKL?->siswa?->nis,
            ];
        @endphp
        let camera = null;
        const watermarkData = @json($resubmitWatermarkData);

        function closeCamera() {
            if (camera) {
                camera.destroy();
                camera = null;
            }
            workspace.style.display = 'none';
            openBtn.style.display = 'inline-flex';
        }

        openBtn.addEventListener('click', function() {
            openBtn.style.display = 'none';
            workspace.style.display = 'block';
            camera = new AbsensiCamera({
                videoId: 'camera-preview',
                canvasId: 'camera-canvas',
                photoInputId: 'foto_base64',
                latInputId: 'latitude',
                lngInputId: 'longitude',
                accuracyInputId: 'accuracy',
                statusId: 'camera-status',
                gpsStatusId: 'gps-status',
                gpsLatId: 'gps-lat',
                gpsLngId: 'gps-lng',
                gpsAccuracyId: 'gps-accuracy',
                captureBtnId: 'btn-capture',
                switchCameraBtnId: 'btn-switch-camera',
                retakeBtnId: 'btn-retake',
                confirmBtnId: 'btn-confirm',
                photoPreviewId: 'photo-preview',
                fileUploadId: 'file-upload-fallback',
                fileUploadContainerId: 'camera-fallback-container',
                mode: 'checkin',
                watermarkData: watermarkData,
                onLocationUpdate: function(coords) {
                    const fbLat = document.getElementById('fallback_latitude');
                    const fbLng = document.getElementById('fallback_longitude');
                    const fbAcc = document.getElementById('fallback_accuracy');
                    if (fbLat) fbLat.value = coords.latitude ?? '';
                    if (fbLng) fbLng.value = coords.longitude ?? '';
                    if (fbAcc) fbAcc.value = coords.accuracy ?? '';
                },
                onComplete: function(data) {
                    if (data.latitude === null || data.latitude === undefined || data.latitude === '' ||
                        data.longitude === null || data.longitude === undefined || data.longitude === '') {
                        camera?.showStatus('Lokasi GPS belum terkunci. Pastikan GPS aktif lalu klik Coba Lagi GPS sebelum mengirim revisi.', 'error');
                        return false;
                    }
                    document.getElementById('foto_base64').value = data.foto_base64;
                    document.getElementById('latitude').value = data.latitude;
                    document.getElementById('longitude').value = data.longitude;
                    document.getElementById('accuracy').value = data.accuracy ?? '';
                    document.getElementById('lokasi_masuk').value = `${data.latitude}, ${data.longitude}`;
                    document.getElementById('resubmit-camera-form').submit();
                    return true;
                }
            });

            const retryBtn = document.getElementById('btn-retry-gps');
            if (retryBtn) {
                retryBtn.onclick = function() {
                    camera?.getLocation().catch(function() {});
                };
            }
        });

        const fallbackForm = document.getElementById('fallback-upload-form');
        if (fallbackForm) {
            fallbackForm.addEventListener('submit', function(e) {
                const fbLat = document.getElementById('fallback_latitude');
                const fbLng = document.getElementById('fallback_longitude');
                if (!fbLat || !fbLng || fbLat.value.trim() === '' || fbLng.value.trim() === '') {
                    e.preventDefault();
                    camera?.showStatus('Lokasi GPS belum terkunci. Pastikan GPS aktif lalu klik Coba Lagi GPS sebelum mengirim revisi.', 'error');
                    camera?.getLocation().catch(function() {});
                }
            });
        }

        if (cancelBtn) {
            cancelBtn.addEventListener('click', closeCamera);
        }
        window.addEventListener('pagehide', closeCamera);
        window.addEventListener('pageshow', function() {
            camera?.resetSubmitState();
        });
    });
</script>
@endpush
@endif
