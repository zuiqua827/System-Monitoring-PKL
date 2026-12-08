@extends('layouts.app')

@section('title', 'Detail Absensi Siswa')

@section('content')
<div class="px-4 py-4 sm:px-6 sm:py-8 lg:px-8">
    <div class="mx-auto max-w-7xl space-y-6">
        @if (session('success'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm font-medium text-emerald-800 shadow-sm">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="rounded-xl border border-red-200 bg-red-50 px-5 py-4 text-sm font-medium text-red-800 shadow-sm">{{ session('error') }}</div>
        @endif

        <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-blue-600">Data Absensi</p>
                <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Detail Absensi: {{ $absensi->penempatanPKL?->siswa?->nama }}</h1>
                <p class="mt-2 text-sm text-slate-500">Tanggal: {{ \Carbon\Carbon::parse($absensi->tanggal)->translatedFormat('l, d F Y') }}</p>
            </div>
            <a href="{{ route('dudi.absensi.index') }}" class="inline-flex items-center justify-center gap-2 rounded-xl bg-white px-5 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>
                Kembali
            </a>
        </div>

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="lg:col-span-2 space-y-6">
                <div class="grid gap-6 sm:grid-cols-2">
                    {{-- Check In Card --}}
                    <div class="rounded-2xl border border-slate-200 bg-white shadow-card-sm overflow-hidden">
                        <div class="border-b border-slate-100 bg-slate-50/50 px-6 py-5">
                            <h3 class="text-base font-bold text-slate-900">Data Check In</h3>
                        </div>
                        <div class="p-6">
                            <dl class="grid grid-cols-1 gap-6 sm:grid-cols-2">
                                <div>
                                    <dt class="text-sm font-medium text-slate-500">Jam Masuk</dt>
                                    <dd class="mt-1 text-sm font-semibold text-slate-900">{{ $absensi->jam_masuk ? \Carbon\Carbon::parse($absensi->jam_masuk)->format('H:i') : '-' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-sm font-medium text-slate-500">Status Kehadiran</dt>
                                    @php
                                        $badge = \App\Enums\AbsensiStatus::resolveDisplayBadge($absensi->status, $absensi->keterangan);
                                    @endphp
                                    <dd class="mt-1">
                                        <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-bold {{ $badge['badge_color'] }}">
                                            <span class="h-1.5 w-1.5 rounded-full {{ $badge['dot_color'] }}"></span>
                                            {{ $badge['label'] }}
                                        </span>
                                    </dd>
                                </div>
                                <div class="sm:col-span-2">
                                    <dt class="text-sm font-medium text-slate-500">Lokasi / Jarak GPS</dt>
                                    <dd class="mt-1 text-sm text-slate-900">
                                        {{ $absensi->lokasi_masuk ?? '-' }}
                                        @if($absensi->jarak !== null)
                                            <span class="block text-xs text-slate-500 mt-1">Jarak dari titik DUDI: {{ number_format((float) $absensi->jarak, 0, ',', '.') }} meter</span>
                                        @endif
                                    </dd>
                                </div>
                                <div class="sm:col-span-2">
                                    <dt class="text-sm font-medium text-slate-500">Foto Check In</dt>
                                    <dd class="mt-2">
                                        @if($absensi->foto_masuk)
                                            <img src="{{ route('absensi.foto', [$absensi->id, 'masuk']) }}" alt="Foto Check In" class="rounded-xl border border-slate-200 w-full max-w-sm object-cover">
                                        @else
                                            <div class="flex h-32 w-full max-w-sm items-center justify-center rounded-xl border border-dashed border-slate-300 bg-slate-50">
                                                <p class="text-sm text-slate-500">Tidak ada foto</p>
                                            </div>
                                        @endif
                                    </dd>
                                </div>
                            </dl>
                        </div>
                    </div>

                    {{-- Check Out Card --}}
                    <div class="rounded-2xl border border-slate-200 bg-white shadow-card-sm overflow-hidden">
                        <div class="border-b border-slate-100 bg-slate-50/50 px-6 py-5">
                            <h3 class="text-base font-bold text-slate-900">Data Check Out</h3>
                        </div>
                        <div class="p-6">
                            <dl class="grid grid-cols-1 gap-6 sm:grid-cols-2">
                                <div>
                                    <dt class="text-sm font-medium text-slate-500">Jam Keluar</dt>
                                    <dd class="mt-1 text-sm font-semibold text-slate-900">{{ $absensi->jam_keluar ? \Carbon\Carbon::parse($absensi->jam_keluar)->format('H:i') : '-' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-sm font-medium text-slate-500">Lokasi Check Out</dt>
                                    <dd class="mt-1 text-sm text-slate-900">{{ $absensi->lokasi_pulang ?? '-' }}</dd>
                                </div>
                                <div class="sm:col-span-2">
                                    <dt class="text-sm font-medium text-slate-500">Foto Check Out</dt>
                                    <dd class="mt-2">
                                        @if($absensi->foto_pulang)
                                            <img src="{{ route('absensi.foto', [$absensi->id, 'pulang']) }}" alt="Foto Check Out" class="rounded-xl border border-slate-200 w-full max-w-sm object-cover">
                                        @else
                                            <div class="flex h-32 w-full max-w-sm items-center justify-center rounded-xl border border-dashed border-slate-300 bg-slate-50">
                                                <p class="text-sm text-slate-500">Tidak ada foto</p>
                                            </div>
                                        @endif
                                    </dd>
                                </div>
                            </dl>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Validasi Kehadiran oleh DUDI --}}
            <div class="space-y-6">
                <div class="rounded-2xl border border-slate-200 bg-white shadow-card-sm overflow-hidden">
                    <div class="border-b border-slate-100 bg-slate-50/50 px-6 py-5">
                        <h3 class="text-base font-bold text-slate-900">Validasi Kehadiran</h3>
                    </div>
                    <div class="p-6 space-y-5">
                        <div>
                            <p class="text-sm font-medium text-slate-500">Status Validasi Saat Ini</p>
                            <div class="mt-2">
                                @php
                                    $validasiEnum = \App\Enums\ValidasiStatus::tryFrom($absensi->status_validasi ?? 'menunggu_validasi');
                                @endphp
                                <span class="inline-flex items-center rounded-full px-3 py-1 text-sm font-bold {{ $validasiEnum?->badgeClasses() ?? 'bg-slate-100 text-slate-800' }}">
                                    {{ $validasiEnum?->label() ?? 'Menunggu Validasi' }}
                                </span>
                            </div>
                            @if($absensi->validated_at)
                                <p class="mt-2 text-xs text-slate-500">
                                    Divalidasi oleh {{ $absensi->validatedBy?->name ?? 'DUDI' }} pada {{ $absensi->validated_at->translatedFormat('d M Y H:i') }}
                                </p>
                            @endif
                            @if($absensi->di_luar_radius || $absensi->gps_tidak_tersedia || $absensi->foto_mencurigakan)
                                <div class="rounded-xl border border-amber-200 bg-amber-50 p-3 space-y-1.5">
                                    <p class="text-xs font-bold uppercase tracking-wide text-amber-800">Peringatan Anomali</p>
                                    <div class="flex flex-wrap gap-1.5">
                                        @if($absensi->di_luar_radius)
                                            <span class="inline-flex items-center rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-semibold text-red-800">Di Luar Radius</span>
                                        @endif
                                        @if($absensi->gps_tidak_tersedia)
                                            <span class="inline-flex items-center rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-800">GPS Tidak Tersedia</span>
                                        @endif
                                        @if($absensi->foto_mencurigakan)
                                            <span class="inline-flex items-center rounded-full bg-orange-100 px-2.5 py-0.5 text-xs font-semibold text-orange-800">Foto Mencurigakan</span>
                                        @endif
                                    </div>
                                    @if($absensi->catatan_keamanan)
                                        <p class="text-xs text-amber-700">{{ $absensi->catatan_keamanan }}</p>
                                    @endif
                                </div>
                            @endif
                        </div>

                        <form action="{{ route('dudi.absensi.verify', $absensi->id) }}" method="POST" class="space-y-4">
                            @csrf
                            <div>
                                <label for="status_validasi" class="block text-sm font-medium text-slate-700">Tindakan</label>
                                <select name="status_validasi" id="status_validasi" class="mt-1 block w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500" required>
                                    <option value="">Pilih tindakan...</option>
                                    <option value="disetujui" {{ old('status_validasi', $absensi->status_validasi) === 'disetujui' ? 'selected' : '' }}>Setujui Kehadiran</option>
                                    <option value="ditolak" {{ old('status_validasi', $absensi->status_validasi) === 'ditolak' ? 'selected' : '' }}>Tolak Kehadiran</option>
                                </select>
                                @error('status_validasi')
                                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label for="catatan_validasi" class="block text-sm font-medium text-slate-700">Catatan (Wajib jika ditolak)</label>
                                <textarea name="catatan_validasi" id="catatan_validasi" rows="3" class="mt-1 block w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500" placeholder="Berikan catatan atau alasan jika menolak...">{{ old('catatan_validasi', $absensi->catatan_validasi) }}</textarea>
                                @error('catatan_validasi')
                                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <button type="submit" class="w-full flex justify-center py-2.5 px-4 border border-transparent rounded-xl shadow-sm text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                                Simpan Validasi
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
