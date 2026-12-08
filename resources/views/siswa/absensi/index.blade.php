@php
    /**
     * @var \Illuminate\Contracts\Pagination\LengthAwarePaginator $absensis
     * @var \App\Models\PenempatanPKL|null $penempatanAktif
     * @var \App\Models\Absensi|null $todayAbsensi
     * @var \App\Models\Siswa $siswa
     * @var array|null $watermarkData
     * @var bool $sudahCheckIn
     * @var bool $sudahCheckOut
     */
    use App\Enums\AbsensiStatus;
    use App\Enums\StatusValidasi;
@endphp

@extends('layouts.app')

@section('title', 'Presensi Saya')

@section('content')
<div class="px-4 py-4 sm:px-6 sm:py-8 lg:px-8">
    <div class="mx-auto max-w-7xl space-y-6">


        {{-- Header --}}
        <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-blue-600">Siswa</p>
                <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Presensi Saya</h1>
                <p class="mt-2 text-sm text-slate-500">Lakukan check-in dan check-out harian Anda</p>
            </div>
        </div>

        @if(session('success'))
            <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm font-medium text-emerald-800 shadow-card-sm">
                {{ session('success') }}
            </div>
        @endif

        @if(session('error'))
            <div class="rounded-2xl border border-red-200 bg-red-50 px-5 py-4 text-sm font-medium text-red-800 shadow-card-sm">
                {{ session('error') }}
            </div>
        @endif

        @if($errors->any())
            <div class="rounded-2xl border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-800 shadow-card-sm">
                <p class="font-bold">Gagal mengirim presensi:</p>
                <ul class="mt-1.5 list-disc space-y-1 pl-5 text-xs sm:text-sm">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{--
        ==================================================================
        FITUR INTERAKTIF PRESENSI SISWA (KAMERA SELFIE + GPS GEOFENCING)
        ==================================================================
        Alur Pengoperasian Siswa:
        1. Akses modul kamera real-time dengan tombol buka kamera.
        2. Sistem mengambil koordinat Latitude & Longitude perangkat siswa.
        3. Siswa membidik selfie; sistem menempelkan watermark identitas:
           - Nama Siswa & NIS
           - Nama Perusahaan DUDI
           - Waktu pengambilan presensi
        4. Sistem memverifikasi radius maksimal 100 meter ke titik DUDI.
        ==================================================================
        --}}
        @if($penempatanAktif)

            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card-sm">
                <div class="p-6">
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h3 class="text-lg font-bold text-slate-900">Status Hari Ini</h3>
                            <p class="mt-1 text-sm text-slate-500">
                                Penempatan: <span class="font-semibold text-slate-700">{{ $penempatanAktif->dudi?->nama_perusahaan ?? '-' }}</span>
                            </p>
                            @if($penempatanAktif->dudi?->is_shift && $penempatanAktif->shift)
                                <div class="mt-2">
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-indigo-50 px-2.5 py-0.5 text-xs font-semibold text-indigo-800 border border-indigo-200">
                                        Shift: {{ $penempatanAktif->shift->nama_shift }} ({{ substr((string) $penempatanAktif->shift->jam_masuk, 0, 5) }} - {{ substr((string) $penempatanAktif->shift->jam_pulang, 0, 5) }})
                                    </span>
                                </div>
                            @endif
                        </div>
                        <div class="flex flex-wrap items-center gap-3 sm:gap-4">
                            @if($todayAbsensi === null)
                                <div class="inline-flex items-center gap-2 rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2 text-sm font-semibold text-amber-800">
                                    <span class="h-2 w-2 rounded-full bg-amber-500"></span>
                                    Belum Presensi Hari Ini
                                </div>
                            @elseif($isNonAttendanceToday ?? false)
                                @php
                                    $nonAttendanceBadge = AbsensiStatus::resolveDisplayBadge($todayAbsensi->status, $todayAbsensi->keterangan);
                                @endphp
                                <span class="inline-flex items-center gap-2 rounded-xl px-3.5 py-2 text-sm font-bold {{ $nonAttendanceBadge['badge_color'] }}">
                                    <span class="h-2 w-2 rounded-full {{ $nonAttendanceBadge['dot_color'] }}"></span>
                                    Status Hari Ini: {{ $nonAttendanceBadge['label'] }}
                                </span>
                            @else
                                {{-- Check In Section --}}
                                <div class="flex items-center gap-2 rounded-xl bg-slate-50 px-3.5 py-2 border border-slate-200/80 shadow-sm">
                                    <div class="flex items-center gap-1.5">
                                        <span class="text-xs font-bold text-emerald-600">✓ Check In</span>
                                        <span class="text-xs font-semibold text-slate-700 font-mono">
                                            {{ $statusDetails['check_in']['time'] ?? ($todayAbsensi->jam_masuk ? \Illuminate\Support\Carbon::parse($todayAbsensi->jam_masuk)->format('H:i') : '-') }}
                                        </span>
                                    </div>
                                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-bold {{ $statusDetails['check_in']['badge_color'] }}">
                                        {{ $statusDetails['check_in']['status'] }}
                                    </span>
                                </div>

                                {{-- Separator --}}
                                <div class="text-slate-300 font-light select-none text-base">|</div>

                                {{-- Check Out Section --}}
                                <div class="flex items-center gap-2 rounded-xl bg-slate-50 px-3.5 py-2 border border-slate-200/80 shadow-sm">
                                    <div class="flex items-center gap-1.5">
                                        <span class="text-xs font-bold text-orange-600">✓ Check Out</span>
                                        @if($todayAbsensi->jam_keluar)
                                            <span class="text-xs font-semibold text-slate-700 font-mono">
                                                {{ $statusDetails['check_out']['time'] ?? \Illuminate\Support\Carbon::parse($todayAbsensi->jam_keluar)->format('H:i') }}
                                            </span>
                                        @endif
                                    </div>
                                    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-bold {{ $statusDetails['check_out']['badge_color'] }}">
                                        @if(!$todayAbsensi->jam_keluar)
                                            <span class="h-1.5 w-1.5 rounded-full bg-blue-500"></span>
                                        @endif
                                        {{ $statusDetails['check_out']['status'] }}
                                    </span>
                                </div>
                            @endif
                        </div>
                    </div>

                    {{-- Pilih jenis Presensi sebelum membuka kamera --}}
                    @if(!($isNonAttendanceToday ?? false) && !($isApprovedLockedCheckOut ?? false) && ($todayAbsensi === null || ($sudahCheckIn && !$sudahCheckOut)))
                        <div class="mt-6 border-t border-slate-100 pt-6">
                            <div id="presensi-type-selection" class="rounded-2xl bg-slate-50 p-5">
                                <h4 class="text-sm font-bold text-slate-700">Pilih Jenis Presensi</h4>

                                @if(!$sudahCheckIn && $penempatanAktif->dudi?->is_shift && $penempatanAktif->dudi?->activeShifts?->isNotEmpty())
                                    <div class="mt-3 max-w-sm">
                                        <label for="shift-selector" class="block text-xs font-semibold text-slate-600">Pilih Shift Aktif</label>
                                        <select id="shift-selector" class="mt-1 block w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500">
                                            @foreach($penempatanAktif->dudi->activeShifts as $shiftOption)
                                                <option value="{{ $shiftOption->id }}" @selected((int) ($penempatanAktif->shift_id ?? 0) === (int) $shiftOption->id)>
                                                    {{ $shiftOption->nama_shift }} ({{ substr((string) $shiftOption->jam_masuk, 0, 5) }} - {{ substr((string) $shiftOption->jam_pulang, 0, 5) }}{{ $shiftOption->is_overnight ? ' · Lintas Hari' : '' }})
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                @endif

                                <div class="mt-3 flex flex-wrap gap-2">
                                    <button type="button" id="select-checkin" class="inline-flex items-center rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50" @disabled($sudahCheckIn)>Check In</button>
                                    <button type="button" id="select-checkout" class="inline-flex items-center rounded-xl bg-orange-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-orange-700 disabled:cursor-not-allowed disabled:opacity-50" @disabled(!$sudahCheckIn || $sudahCheckOut)>Check Out</button>
                                </div>
                                @if(!$sudahCheckIn)
                                    <p class="mt-3 text-xs text-slate-500">Silakan lakukan Check In terlebih dahulu sebelum Check Out.</p>
                                @else
                                    <p class="mt-3 text-xs text-slate-500">Anda sudah melakukan Check In. Pilih Check Out untuk melanjutkan.</p>
                                @endif
                            </div>

                            <div id="camera-workspace" class="mt-6" style="display: none;">
                            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                                {{-- Left: Camera Preview --}}
                                <div>
                                    <div class="relative overflow-hidden rounded-2xl bg-slate-900" style="min-height: 300px;">
                                        <video id="camera-preview" class="h-full w-full object-cover" style="display: none;" autoplay playsinline muted></video>
                                        <canvas id="camera-canvas" class="w-full" style="display: none;"></canvas>
                                        <img id="photo-preview" class="h-full w-full object-cover" style="display: none;" alt="Preview Foto">

                                        <div id="camera-placeholder" class="flex h-64 items-center justify-center" style="display: none;">
                                            <div class="text-center text-gray-400">
                                                <svg class="mx-auto h-12 w-12" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/>
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/>
                                                </svg>
                                                <p class="mt-2 text-sm">Mengakses kamera...</p>
                                            </div>
                                        </div>
                                    </div>

                                    <div id="camera-status" class="mt-2 text-sm" style="display: none;"></div>
                                    <div id="network-warning" class="mt-2 hidden rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs font-medium text-amber-800"></div>
                                    <div id="https-warning" class="mt-2 hidden rounded-xl border border-red-200 bg-red-50 p-3 text-xs font-medium text-red-800">
                                        Kamera dan GPS memerlukan koneksi HTTPS yang aman. Pastikan aplikasi diakses melalui <strong>https://</strong>.
                                    </div>

                                    <div class="mt-3 flex flex-wrap items-center gap-2">
                                        <button type="button" id="btn-capture" class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-700" style="display: none;">
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/></svg>
                                            Ambil Foto
                                        </button>
                                        <button type="button" id="btn-switch-camera" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50" style="display: none;">
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                            Ganti Kamera
                                        </button>
                                        <button type="button" id="btn-retake" class="inline-flex items-center gap-2 rounded-xl bg-amber-500 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-amber-600" style="display: none;">
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 12a9 9 0 1 1 9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path stroke-linecap="round" stroke-linejoin="round" d="M3 16v-4h4"/></svg>
                                            Ulang
                                        </button>
                                        <button type="button" id="btn-confirm" class="inline-flex items-center gap-2 rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50" style="display: none;">
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/></svg>
                                            Konfirmasi & {{ $todayAbsensi === null ? 'Check In' : 'Check Out' }}
                                        </button>
                                        <button type="button" id="btn-cancel-camera" class="inline-flex items-center rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50">Batal</button>
                                    </div>
                                </div>

                                {{-- Right: GPS Location Status & Fallback Upload --}}
                                <div class="space-y-4">
                                    <div class="space-y-3 rounded-2xl border border-slate-200 bg-slate-50 p-5">
                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                            <h4 class="text-sm font-bold text-slate-800">Status Lokasi GPS</h4>
                                            <button type="button" id="btn-retry-gps" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50">
                                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182"/></svg>
                                                Coba Lagi GPS
                                            </button>
                                        </div>

                                        <div>
                                            <span id="gps-status" class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-bold text-amber-800">
                                                Mencari lokasi...
                                            </span>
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

                                        <div class="border-t border-slate-200 pt-3 text-xs text-slate-600">
                                            @php
                                                $hasDudiCoords = $penempatanAktif->dudi
                                                    && $penempatanAktif->dudi->latitude !== null
                                                    && $penempatanAktif->dudi->longitude !== null
                                                    && ((float) $penempatanAktif->dudi->latitude !== 0.0 || (float) $penempatanAktif->dudi->longitude !== 0.0);
                                                $maxRadiusDisplay = config('pkl.absensi.max_radius_meters', 100);
                                            @endphp
                                            @if($hasDudiCoords)
                                                <p class="font-semibold text-slate-700">Titik DUDI: {{ number_format((float) $penempatanAktif->dudi->latitude, 5) }}, {{ number_format((float) $penempatanAktif->dudi->longitude, 5) }}</p>
                                                <p class="mt-0.5 text-slate-500">Batas radius geofencing: <strong>{{ $maxRadiusDisplay }} meter</strong></p>
                                            @else
                                                <p class="text-slate-500">Koordinat lokasi DUDI belum diatur. Presensi tetap mencatat koordinat GPS perangkat Anda.</p>
                                            @endif
                                        </div>
                                    </div>

                                    {{-- Fallback File Upload when Camera unavailable --}}
                                    <div id="camera-fallback-container" style="display: none;">
                                        <div class="space-y-3 rounded-2xl bg-slate-50 p-5 border border-slate-200">
                                            <div id="file-upload-fallback" style="display: none;">
                                                <p class="mb-2 text-xs font-medium text-red-500">Kamera tidak tersedia. Upload foto manual:</p>
                                                <form id="fallback-upload-form" method="POST" action="{{ $todayAbsensi === null ? route('siswa.absensi.check-in') : route('siswa.absensi.check-out') }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2">
                                                    @csrf
                                                    <input type="hidden" name="latitude" id="fallback_latitude" value="">
                                                    <input type="hidden" name="longitude" id="fallback_longitude" value="">
                                                    <input type="hidden" name="accuracy" id="fallback_accuracy" value="">
                                                    <input type="hidden" name="shift_id" id="fallback_shift_id" value="{{ $penempatanAktif->shift_id ?? '' }}">
                                                    <input type="file" id="fallback-photo-input" name="{{ $todayAbsensi === null ? 'foto_masuk' : 'foto_pulang' }}" accept="image/*" class="text-sm text-slate-500 file:mr-2 file:rounded-lg file:border-0 file:bg-blue-50 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-blue-700 hover:file:bg-blue-100" />
                                                    <button type="submit" id="fallback-submit-btn" class="inline-flex items-center rounded-lg px-3 py-1.5 text-xs font-bold text-white transition {{ $todayAbsensi === null ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-orange-600 hover:bg-orange-700' }}">
                                                        {{ $todayAbsensi === null ? 'Check In' : 'Check Out' }}
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- Hidden form for camera capture submission --}}
                            <form id="camera-form" method="POST" action="{{ $todayAbsensi === null ? route('siswa.absensi.check-in') : route('siswa.absensi.check-out') }}" enctype="multipart/form-data" class="hidden">
                                @csrf
                                <input type="hidden" name="foto_base64" id="foto_base64" value="">
                                <input type="hidden" name="latitude" id="latitude" value="">
                                <input type="hidden" name="longitude" id="longitude" value="">
                                <input type="hidden" name="accuracy" id="accuracy" value="">
                                <input type="hidden" name="shift_id" id="shift_id" value="{{ $penempatanAktif->shift_id ?? '' }}">
                                <input type="hidden" name="lokasi_masuk" id="lokasi_masuk" value="">
                                <input type="hidden" name="lokasi_pulang" id="lokasi_pulang" value="">
                            </form>
                            </div>
                        </div>
                    @elseif($isNonAttendanceToday ?? false)
                        @php
                            $nonAttendanceBadge = AbsensiStatus::resolveDisplayBadge($todayAbsensi->status, $todayAbsensi->keterangan);
                        @endphp
                        <div class="mt-6 border-t border-slate-100 pt-6">
                            <div class="rounded-2xl border border-slate-200 bg-slate-50 p-5 text-sm text-slate-700">
                                <p class="font-bold text-slate-900">Status Kehadiran Hari Ini: {{ $nonAttendanceBadge['label'] }}</p>
                                @if($todayAbsensi->keterangan)
                                    <p class="mt-1 text-xs text-slate-600">Keterangan: {{ $todayAbsensi->keterangan }}</p>
                                @endif
                                <p class="mt-1 text-xs text-slate-500">Check-in dan check-out tidak diperlukan untuk tanggal ini.</p>
                            </div>
                        </div>
                    @elseif($isApprovedLockedCheckOut ?? false)
                        <div class="mt-6 border-t border-slate-100 pt-6">
                            <div class="rounded-2xl border border-blue-200 bg-blue-50 p-5 text-sm text-blue-900">
                                <p class="font-bold">Presensi Check-In Sudah Divalidasi DUDI</p>
                                <p class="mt-1 text-xs text-blue-800">
                                    Catatan check-in Anda sudah berstatus <strong>Disetujui</strong> oleh pembimbing DUDI sehingga sesi hari ini telah terkunci. Hubungi pembimbing DUDI jika diperlukan penyesuaian Check-Out.
                                </p>
                                <a href="{{ route('siswa.absensi.show', $todayAbsensi->id) }}" class="mt-3 inline-flex items-center rounded-xl bg-blue-600 px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-blue-700">Lihat Detail Presensi</a>
                            </div>
                        </div>
                    @elseif($sudahCheckIn && $sudahCheckOut)
                        <div class="mt-6 border-t border-slate-100 pt-6">
                            <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-6 text-center">
                                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-emerald-100">
                                    <svg class="h-7 w-7 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.5 12.75l6 6 9-13.5"/>
                                    </svg>
                                </div>
                                <p class="mt-3 text-sm font-bold text-emerald-800">Presensi Hari Ini Sudah Lengkap</p>
                                <div class="mt-2 flex flex-wrap items-center justify-center gap-2 sm:gap-3 text-xs">
                                    <span class="inline-flex items-center gap-1.5 text-slate-700">
                                        <strong class="text-emerald-700">✓ Check In:</strong> {{ $statusDetails['check_in']['time'] ?? \Illuminate\Support\Carbon::parse($todayAbsensi->jam_masuk)->format('H:i') }}
                                        <span class="rounded-full px-2 py-0.5 text-[11px] font-bold {{ $statusDetails['check_in']['badge_color'] }}">{{ $statusDetails['check_in']['status'] }}</span>
                                    </span>
                                    <span class="text-slate-300">|</span>
                                    <span class="inline-flex items-center gap-1.5 text-slate-700">
                                        <strong class="text-orange-700">✓ Check Out:</strong> {{ $statusDetails['check_out']['time'] ?? \Illuminate\Support\Carbon::parse($todayAbsensi->jam_keluar)->format('H:i') }}
                                        <span class="rounded-full px-2 py-0.5 text-[11px] font-bold {{ $statusDetails['check_out']['badge_color'] }}">{{ $statusDetails['check_out']['status'] }}</span>
                                    </span>
                                </div>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        @else
            <div class="rounded-2xl border border-amber-200 bg-amber-50 px-5 py-4 shadow-card-sm">
                <div class="flex items-center gap-3">
                    <svg class="h-5 w-5 shrink-0 text-amber-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                    </svg>
                    <p class="text-sm font-medium text-amber-800">Anda belum memiliki penempatan PKL yang aktif. Silahkan hubungi admin.</p>
                </div>
            </div>
        @endif

        {{-- Rekap Presensi PKL --}}
        @if(isset($rekapPresensi))
        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card-sm">
            <div class="border-b border-slate-100 px-5 py-4">
                <h3 class="text-base font-bold text-slate-900">Rekap Presensi Selama Periode PKL</h3>
                <p class="mt-1 text-sm text-slate-500">Masa PKL: {{ $rekapPresensi['hari_berjalan'] }} hari berjalan dari total {{ $rekapPresensi['total_hari'] }} hari wajib.</p>
            </div>
            <div class="p-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-6">
                <div class="rounded-xl bg-emerald-50 p-4 border border-emerald-100">
                    <p class="text-sm font-semibold text-emerald-800">Hadir</p>
                    <p class="mt-1 text-2xl font-bold text-emerald-600">{{ count($rekapPresensi['hadir']) }}</p>
                    <div class="mt-2 space-y-1 text-xs text-emerald-700 max-h-32 overflow-y-auto">
                        @forelse($rekapPresensi['hadir'] as $ab)
                            <div>• {{ \Carbon\Carbon::parse($ab->tanggal)->format('d M Y') }}</div>
                        @empty
                            <div class="text-emerald-600/50 italic">-</div>
                        @endforelse
                    </div>
                </div>
                <div class="rounded-xl bg-amber-50 p-4 border border-amber-100">
                    <p class="text-sm font-semibold text-amber-800">Terlambat</p>
                    <p class="mt-1 text-2xl font-bold text-amber-600">{{ count($rekapPresensi['terlambat']) }}</p>
                    <div class="mt-2 space-y-1 text-xs text-amber-700 max-h-32 overflow-y-auto">
                        @forelse($rekapPresensi['terlambat'] as $ab)
                            <div>• {{ \Carbon\Carbon::parse($ab->tanggal)->format('d M Y') }}</div>
                        @empty
                            <div class="text-amber-600/50 italic">-</div>
                        @endforelse
                    </div>
                </div>
                <div class="rounded-xl bg-red-50 p-4 border border-red-100">
                    <p class="text-sm font-semibold text-red-800">Sangat Terlambat</p>
                    <p class="mt-1 text-2xl font-bold text-red-600">{{ count($rekapPresensi['sangat_terlambat']) }}</p>
                    <div class="mt-2 space-y-1 text-xs text-red-700 max-h-32 overflow-y-auto">
                        @forelse($rekapPresensi['sangat_terlambat'] as $ab)
                            <div>• {{ \Carbon\Carbon::parse($ab->tanggal)->format('d M Y') }}</div>
                        @empty
                            <div class="text-red-600/50 italic">-</div>
                        @endforelse
                    </div>
                </div>
                <div class="rounded-xl bg-slate-50 p-4 border border-slate-200">
                    <p class="text-sm font-semibold text-slate-800">Tidak Hadir (Bolos)</p>
                    <p class="mt-1 text-2xl font-bold text-slate-600">{{ count($rekapPresensi['bolos']) }}</p>
                    <div class="mt-2 space-y-1 text-xs text-slate-600 max-h-32 overflow-y-auto">
                        @forelse($rekapPresensi['bolos'] as $date)
                            <div>• {{ \Carbon\Carbon::parse($date)->format('d M Y') }}</div>
                        @empty
                            <div class="text-slate-500/50 italic">-</div>
                        @endforelse
                    </div>
                </div>
                <div class="rounded-xl bg-orange-50 p-4 border border-orange-100">
                    <p class="text-sm font-semibold text-orange-800">Sakit</p>
                    <p class="mt-1 text-2xl font-bold text-orange-600">{{ count($rekapPresensi['sakit']) }}</p>
                    <div class="mt-2 space-y-1 text-xs text-orange-700 max-h-32 overflow-y-auto">
                        @forelse($rekapPresensi['sakit'] as $ab)
                            <div>• {{ \Carbon\Carbon::parse(is_object($ab) ? $ab->tanggal : $ab)->format('d M Y') }}</div>
                        @empty
                            <div class="text-orange-600/50 italic">-</div>
                        @endforelse
                    </div>
                </div>
                <div class="rounded-xl bg-blue-50 p-4 border border-blue-100">
                    <p class="text-sm font-semibold text-blue-800">Izin</p>
                    <p class="mt-1 text-2xl font-bold text-blue-600">{{ count($rekapPresensi['izin']) }}</p>
                    <div class="mt-2 space-y-1 text-xs text-blue-700 max-h-32 overflow-y-auto">
                        @forelse($rekapPresensi['izin'] as $ab)
                            <div>• {{ \Carbon\Carbon::parse(is_object($ab) ? $ab->tanggal : $ab)->format('d M Y') }}</div>
                        @empty
                            <div class="text-blue-600/50 italic">-</div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
        @endif

        {{-- Riwayat Presensi --}}
        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card-sm">
            <div class="border-b border-slate-100 px-5 py-4">
                <h3 class="text-base font-bold text-slate-900">Riwayat Presensi</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[800px] divide-y divide-slate-200">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="w-14 px-4 py-3.5 text-left text-xs font-bold uppercase tracking-wide text-slate-500">No</th>
                            <th class="px-4 py-3.5 text-left text-xs font-bold uppercase tracking-wide text-slate-500">Tanggal</th>
                            <th class="px-4 py-3.5 text-left text-xs font-bold uppercase tracking-wide text-slate-500">Jam Masuk</th>
                            <th class="px-4 py-3.5 text-left text-xs font-bold uppercase tracking-wide text-slate-500">Jam Pulang</th>
                            <th class="px-4 py-3.5 text-left text-xs font-bold uppercase tracking-wide text-slate-500">Status</th>
                            <th class="px-4 py-3.5 text-left text-xs font-bold uppercase tracking-wide text-slate-500">Lokasi</th>
                            <th class="px-4 py-3.5 text-center text-xs font-bold uppercase tracking-wide text-slate-500">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($absensis as $index => $absensi)
                            <tr class="transition hover:bg-slate-50">
                                <td class="px-4 py-3.5 text-sm text-slate-500">{{ $absensis->firstItem() + $index }}</td>
                                <td class="px-4 py-3.5 text-sm text-slate-800">{{ $absensi->tanggal ? $absensi->tanggal->format('d/m/Y') : '-' }}</td>
                                <td class="px-4 py-3.5 text-sm text-slate-600">{{ $absensi->jam_masuk ? $absensi->jam_masuk->format('H:i') : '-' }}</td>
                                <td class="px-4 py-3.5 text-sm text-slate-600">{{ $absensi->jam_keluar ? $absensi->jam_keluar->format('H:i') : '-' }}</td>
                                <td class="px-4 py-3.5">
                                    @php
                                        $badge = $absensi->getResolvedStatusBadge($penempatanAktif?->dudi);
                                        $validasiEnum = StatusValidasi::tryFrom((string) ($absensi->status_validasi ?? ''));
                                    @endphp
                                    <div class="flex flex-col items-start gap-1">
                                        <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-bold {{ $badge['badge_color'] }}">
                                            <span class="h-1.5 w-1.5 rounded-full {{ $badge['dot_color'] }}"></span>
                                            {{ $badge['label'] }}
                                        </span>
                                        @if($validasiEnum && in_array($absensi->status, ['hadir', 'terlambat'], true))
                                            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $validasiEnum->badgeClasses() }}">
                                                {{ $validasiEnum->label() }}
                                            </span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-xs text-slate-500">
                                    @if($absensi->latitude_masuk !== null && $absensi->longitude_masuk !== null)
                                        <span title="Lat: {{ $absensi->latitude_masuk }}, Lng: {{ $absensi->longitude_masuk }}">
                                            {{ number_format((float) $absensi->latitude_masuk, 5) }}, {{ number_format((float) $absensi->longitude_masuk, 5) }}
                                        </span>
                                    @else
                                        <span class="text-slate-400">-</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 text-center">
                                    <a href="{{ route('siswa.absensi.show', $absensi->id) }}" class="inline-flex items-center rounded-lg bg-blue-50 px-2.5 py-1.5 text-xs font-semibold text-blue-700 transition hover:bg-blue-100">Detail</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7">
                                    <div class="flex flex-col items-center justify-center gap-3 px-6 py-14 text-center">
                                        <div class="flex h-14 w-14 items-center justify-center rounded-2xl bg-slate-100 text-slate-400">
                                            <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V4m8 3V4M5.5 9.5h13M7 20h10a2.5 2.5 0 0 0 2.5-2.5v-10A2.5 2.5 0 0 0 17 5H7a2.5 2.5 0 0 0-2.5 2.5v10A2.5 2.5 0 0 0 7 20Z" />
                                            </svg>
                                        </div>
                                        <p class="text-sm font-semibold text-slate-700">
                                            Belum ada data Presensi.
                                        </p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($absensis->hasPages())
                <div class="border-t border-slate-200 px-5 py-4">
                    {{ $absensis->appends(request()->query())->links() }}
                </div>
            @endif
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const typeSelection = document.getElementById('presensi-type-selection');
        const cameraWorkspace = document.getElementById('camera-workspace');
        if (!typeSelection || !cameraWorkspace) return;

        let camera = null;
        const routesByMode = {
            checkin: @json(route('siswa.absensi.check-in')),
            checkout: @json(route('siswa.absensi.check-out')),
        };
        const shiftSelector = document.getElementById('shift-selector');
        const syncShiftSelection = function() {
            if (!shiftSelector) return;
            const shiftVal = shiftSelector.value || '';
            const shiftInput = document.getElementById('shift_id');
            const fbShiftInput = document.getElementById('fallback_shift_id');
            if (shiftInput) shiftInput.value = shiftVal;
            if (fbShiftInput) fbShiftInput.value = shiftVal;
        };
        if (shiftSelector) {
            syncShiftSelection();
            shiftSelector.addEventListener('change', syncShiftSelection);
        }

        const startCamera = function(mode) {
            syncShiftSelection();

            const targetAction = routesByMode[mode] || routesByMode.checkin;
            const cameraForm = document.getElementById('camera-form');
            const fallbackForm = document.getElementById('fallback-upload-form');
            const fallbackPhotoInput = document.getElementById('fallback-photo-input');
            const fallbackSubmitBtn = document.getElementById('fallback-submit-btn');
            const confirmBtn = document.getElementById('btn-confirm');

            if (cameraForm) cameraForm.action = targetAction;
            if (fallbackForm) fallbackForm.action = targetAction;
            if (fallbackPhotoInput) fallbackPhotoInput.name = mode === 'checkin' ? 'foto_masuk' : 'foto_pulang';
            if (fallbackSubmitBtn) {
                fallbackSubmitBtn.textContent = mode === 'checkin' ? 'Check In' : 'Check Out';
                fallbackSubmitBtn.className = mode === 'checkin'
                    ? 'inline-flex items-center rounded-lg px-3 py-1.5 text-xs font-bold text-white transition bg-emerald-600 hover:bg-emerald-700'
                    : 'inline-flex items-center rounded-lg px-3 py-1.5 text-xs font-bold text-white transition bg-orange-600 hover:bg-orange-700';
            }
            if (confirmBtn) {
                confirmBtn.disabled = false;
                confirmBtn.innerHTML = `<svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/></svg> Konfirmasi &amp; ${mode === 'checkin' ? 'Check In' : 'Check Out'}`;
            }

            typeSelection.style.display = 'none';
            cameraWorkspace.style.display = 'block';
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
                mode: mode,
                watermarkData: @json($watermarkData ?? []),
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
                        camera?.showStatus('Lokasi GPS belum terkunci. Pastikan GPS aktif lalu klik Coba Lagi GPS sebelum mengirim presensi.', 'error');
                        return false;
                    }
                    syncShiftSelection();
                    document.getElementById('foto_base64').value = data.foto_base64;
                    document.getElementById('latitude').value = data.latitude;
                    document.getElementById('longitude').value = data.longitude;
                    document.getElementById('accuracy').value = data.accuracy ?? '';

                    const lokasiField = mode === 'checkin' ? 'lokasi_masuk' : 'lokasi_pulang';
                    const lokasiEl = document.getElementById(lokasiField);
                    if (lokasiEl) {
                        lokasiEl.value = `${data.latitude}, ${data.longitude}`;
                    }

                    document.getElementById('camera-form').submit();
                    return true;
                }
            });

            const httpsWarn = document.getElementById('https-warning');
            if (httpsWarn && location.protocol !== 'https:' && location.hostname !== 'localhost' && location.hostname !== '127.0.0.1') {
                httpsWarn.classList.remove('hidden');
            }

            const retryGpsBtn = document.getElementById('btn-retry-gps');
            if (retryGpsBtn) {
                retryGpsBtn.onclick = function() {
                    if (camera && typeof camera.getLocation === 'function') {
                        camera.getLocation().catch(function() {});
                    }
                };
            }
        };

        const fallbackForm = document.getElementById('fallback-upload-form');
        if (fallbackForm) {
            fallbackForm.addEventListener('submit', function(e) {
                const fbLat = document.getElementById('fallback_latitude');
                const fbLng = document.getElementById('fallback_longitude');
                if (!fbLat || !fbLng || fbLat.value.trim() === '' || fbLng.value.trim() === '') {
                    e.preventDefault();
                    if (camera) {
                        camera.showStatus('Lokasi GPS belum terkunci. Pastikan GPS aktif lalu klik Coba Lagi GPS sebelum mengirim presensi.', 'error');
                        camera.getLocation().catch(function() {});
                    }
                }
            });
        }

        const netWarn = document.getElementById('network-warning');
        window.addEventListener('offline', function() {
            if (netWarn) {
                netWarn.textContent = 'Koneksi internet terputus. Foto Anda tetap tersimpan di layar, silakan kirim saat koneksi kembali.';
                netWarn.classList.remove('hidden');
            }
        });
        window.addEventListener('online', function() {
            if (netWarn) netWarn.classList.add('hidden');
        });

        function closeCamera() {
            if (camera) {
                camera.destroy();
                camera = null;
            }

            ['foto_base64', 'latitude', 'longitude', 'accuracy', 'lokasi_masuk', 'lokasi_pulang', 'fallback_latitude', 'fallback_longitude', 'fallback_accuracy'].forEach(function(id) {
                const el = document.getElementById(id);
                if (el) el.value = '';
            });

            document.getElementById('photo-preview').style.display = 'none';
            document.getElementById('camera-preview').style.display = 'none';
            document.getElementById('camera-canvas').style.display = 'none';
            document.getElementById('btn-capture').style.display = 'none';
            const switchBtn = document.getElementById('btn-switch-camera');
            if (switchBtn) switchBtn.style.display = 'none';
            document.getElementById('btn-retake').style.display = 'none';
            document.getElementById('btn-confirm').style.display = 'none';
            document.getElementById('file-upload-fallback').style.display = 'none';
            document.getElementById('camera-fallback-container').style.display = 'none';
        }

        document.getElementById('select-checkin').addEventListener('click', function() {
            startCamera('checkin');
        });
        document.getElementById('select-checkout').addEventListener('click', function() {
            startCamera('checkout');
        });
        document.getElementById('btn-cancel-camera').addEventListener('click', function() {
            closeCamera();
            cameraWorkspace.style.display = 'none';
            typeSelection.style.display = 'block';
        });
        window.addEventListener('pagehide', closeCamera);
        window.addEventListener('pageshow', function() {
            if (camera && typeof camera.resetSubmitState === 'function') {
                camera.resetSubmitState();
            }
        });
    });
</script>
@endpush
