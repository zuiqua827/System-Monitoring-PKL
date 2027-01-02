@extends('layouts.app')

@section('title', 'Detail Arsip — ' . ($detail['penempatan']->siswa->nama ?? 'Siswa'))

@section('content')
@php
    $penempatan = $detail['penempatan'];
    $bulan = (int) $detail['bulan'];
    $tahun = (int) $detail['tahun'];
    $att = $detail['attendance_summary'];
    $absensis = $detail['absensis'];
    $ketidakhadiran = $detail['ketidakhadiran'];
    $aktivitas = $detail['aktivitas'];
    $dokumentasi = $detail['dokumentasi'];
    $reconciliations = $detail['reconciliations'];
    $holidays = $detail['holidays'];
    $auditLogs = $detail['audit_logs'];
    $penilaian = $detail['penilaian'];
@endphp

<div class="px-4 py-4 sm:px-6 sm:py-8 lg:px-8">
    <div class="mx-auto max-w-7xl space-y-6">
        {{-- Header --}}
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <a href="{{ route($routePrefix . '.index', ['bulan' => $bulan, 'tahun' => $tahun]) }}"
                   class="inline-flex items-center gap-1.5 text-xs font-semibold text-blue-600 hover:underline">
                    ← Kembali ke Arsip {{ $detail['period_label'] }}
                </a>
                <h1 class="mt-2 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">
                    {{ $penempatan->siswa->nama ?? '-' }}
                </h1>
                <p class="mt-1 text-sm text-slate-500">
                    NIS {{ $penempatan->siswa->nis ?? '-' }} • {{ $penempatan->siswa->kelas->nama ?? '-' }} •
                    DUDI: <strong class="text-slate-700">{{ $penempatan->dudi->nama_perusahaan ?? '-' }}</strong> •
                    Periode Arsip: <strong class="text-slate-700">{{ $detail['period_label'] }}</strong>
                </p>
            </div>

            @if ($reconcileRouteName)
                <a href="{{ route($reconcileRouteName, ['bulan' => $bulan, 'tahun' => $tahun, 'dudi_id' => $penempatan->dudi_id]) }}"
                   class="inline-flex items-center justify-center gap-2 rounded-xl border border-indigo-200 bg-indigo-50 px-4 py-2.5 text-sm font-semibold text-indigo-700 transition hover:bg-indigo-100">
                    Buka Audit &amp; Rekonsiliasi ({{ $detail['period_label'] }})
                </a>
            @endif
        </div>

        {{-- Attendance & Score Summary Cards --}}
        <div class="grid gap-4 grid-cols-2 sm:grid-cols-3 lg:grid-cols-6">
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card-sm">
                <p class="text-xs font-semibold text-slate-500">Hadir / Wajib</p>
                <p class="mt-2 text-2xl font-bold text-emerald-600">{{ (int) ($att['hadir'] ?? 0) }} <span class="text-sm font-normal text-slate-400">/ {{ (int) ($att['total_hari_wajib'] ?? 0) }}</span></p>
                <p class="mt-1 text-xs text-slate-400">Tepat waktu: {{ (int) ($att['tepat_waktu'] ?? 0) }}</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card-sm">
                <p class="text-xs font-semibold text-slate-500">Terlambat</p>
                <p class="mt-2 text-2xl font-bold text-amber-600">{{ (int) ($att['terlambat'] ?? 0) }}</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card-sm">
                <p class="text-xs font-semibold text-slate-500">Sakit / Izin</p>
                <p class="mt-2 text-2xl font-bold text-blue-600">{{ (int) ($att['sakit'] ?? 0) }} / {{ (int) ($att['izin'] ?? 0) }}</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card-sm">
                <p class="text-xs font-semibold text-slate-500">Alfa</p>
                <p class="mt-2 text-2xl font-bold text-rose-600">{{ (int) ($att['alfa'] ?? 0) }}</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card-sm">
                <p class="text-xs font-semibold text-slate-500">Kehadiran (%)</p>
                <p class="mt-2 text-2xl font-bold text-slate-900">{{ number_format((float) ($att['persentase_kehadiran'] ?? 0), 1) }}%</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card-sm">
                <p class="text-xs font-semibold text-slate-500">Nilai Akhir</p>
                @if ($penilaian && $penilaian->nilai_akhir !== null)
                    <p class="mt-2 text-2xl font-bold text-emerald-700">
                        {{ number_format((float) $penilaian->nilai_akhir, 1) }}
                        <span class="text-sm font-semibold">({{ $penilaian->predikat ?? '-' }})</span>
                    </p>
                    <p class="mt-1 text-xs text-slate-400">Status: {{ ucfirst($penilaian->status ?? 'draft') }}</p>
                @else
                    <p class="mt-2 text-sm font-semibold text-slate-400">Belum dinilai</p>
                @endif
            </div>
        </div>

        {{-- Presensi Harian --}}
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card-sm">
            <div class="border-b border-slate-100 px-5 py-4">
                <h2 class="text-base font-bold text-slate-900">Riwayat Presensi (Check-in / Check-out)</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Tanggal</th>
                            <th class="px-4 py-3">Check-in</th>
                            <th class="px-4 py-3">Check-out</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Validasi DUDI</th>
                            <th class="px-4 py-3">Foto</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($absensis as $abs)
                            <tr>
                                <td class="px-4 py-3 font-medium text-slate-800">{{ $abs->tanggal?->format('d M Y') }}</td>
                                <td class="px-4 py-3 text-slate-700">{{ $abs->jam_masuk ? $abs->jam_masuk->format('H:i:s') : '-' }}</td>
                                <td class="px-4 py-3 text-slate-700">
                                    {{ $abs->jam_keluar ? $abs->jam_keluar->format('H:i:s') : ($abs->lupa_checkout ? 'Lupa Check-out' : '-') }}
                                </td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700">
                                        {{ ucfirst(str_replace('_', ' ', (string) $abs->status)) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-xs text-slate-600">{{ ucfirst(str_replace('_', ' ', (string) $abs->status_validasi)) }}</td>
                                <td class="px-4 py-3 text-xs">
                                    @if ($abs->foto_masuk)
                                        <a href="{{ route('absensi.foto', ['id' => $abs->id, 'type' => 'masuk']) }}" target="_blank" class="text-blue-600 hover:underline">Masuk</a>
                                    @endif
                                    @if ($abs->foto_pulang)
                                        <span class="mx-1 text-slate-300">|</span>
                                        <a href="{{ route('absensi.foto', ['id' => $abs->id, 'type' => 'pulang']) }}" target="_blank" class="text-blue-600 hover:underline">Pulang</a>
                                    @endif
                                    @if (!$abs->foto_masuk && !$abs->foto_pulang)
                                        <span class="text-slate-400">-</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-6 text-center text-sm text-slate-500">Belum ada record presensi pada bulan ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Ketidakhadiran & Penilaian Grid --}}
        <div class="grid gap-6 lg:grid-cols-2">
            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card-sm">
                <div class="border-b border-slate-100 px-5 py-4">
                    <h2 class="text-base font-bold text-slate-900">Ketidakhadiran (Sakit / Izin)</h2>
                </div>
                <div class="divide-y divide-slate-100">
                    @forelse ($ketidakhadiran as $izin)
                        <div class="flex items-start justify-between gap-4 px-5 py-3.5 text-sm">
                            <div>
                                <p class="font-semibold text-slate-800">{{ $izin->tanggal?->format('d M Y') }} • {{ ucfirst((string) $izin->jenis) }}</p>
                                <p class="mt-0.5 text-xs text-slate-500">{{ $izin->alasan ?? '-' }}</p>
                            </div>
                            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700">
                                {{ ucfirst((string) $izin->status) }}
                            </span>
                        </div>
                    @empty
                        <p class="px-5 py-6 text-center text-sm text-slate-500">Tidak ada pengajuan sakit/izin pada periode ini.</p>
                    @endforelse
                </div>
            </section>

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card-sm">
                <div class="border-b border-slate-100 px-5 py-4">
                    <h2 class="text-base font-bold text-slate-900">Ringkasan Penilaian PKL</h2>
                </div>
                <div class="p-5 text-sm">
                    @if ($penilaian)
                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                            <div class="rounded-xl bg-slate-50 p-3">
                                <p class="text-xs text-slate-500">Kehadiran (Bobot 4)</p>
                                <p class="mt-1 text-lg font-bold text-slate-900">{{ $penilaian->nilai_kehadiran ?? '-' }}</p>
                            </div>
                            <div class="rounded-xl bg-slate-50 p-3">
                                <p class="text-xs text-slate-500">Kerja Sama</p>
                                <p class="mt-1 text-lg font-bold text-slate-900">{{ $penilaian->nilai_kerjasama ?? '-' }}</p>
                            </div>
                            <div class="rounded-xl bg-slate-50 p-3">
                                <p class="text-xs text-slate-500">Komunikasi</p>
                                <p class="mt-1 text-lg font-bold text-slate-900">{{ $penilaian->nilai_komunikasi ?? '-' }}</p>
                            </div>
                            <div class="rounded-xl bg-slate-50 p-3">
                                <p class="text-xs text-slate-500">Problem Solving</p>
                                <p class="mt-1 text-lg font-bold text-slate-900">{{ $penilaian->nilai_problem_solving ?? '-' }}</p>
                            </div>
                            <div class="rounded-xl bg-slate-50 p-3">
                                <p class="text-xs text-slate-500">Inisiatif</p>
                                <p class="mt-1 text-lg font-bold text-slate-900">{{ $penilaian->nilai_inisiatif ?? '-' }}</p>
                            </div>
                            <div class="rounded-xl bg-slate-50 p-3">
                                <p class="text-xs text-slate-500">Teknis</p>
                                <p class="mt-1 text-lg font-bold text-slate-900">{{ $penilaian->nilai_teknis ?? '-' }}</p>
                            </div>
                        </div>
                    @else
                        <p class="py-4 text-center text-slate-500">Penilaian PKL belum tersedia untuk penempatan ini.</p>
                    @endif
                </div>
            </section>
        </div>

        {{-- Jurnal & Dokumentasi --}}
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card-sm">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                <h2 class="text-base font-bold text-slate-900">Jurnal Harian &amp; Dokumentasi ({{ $aktivitas->count() }} Jurnal, {{ $dokumentasi->count() }} Foto)</h2>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse ($aktivitas as $akt)
                    <div class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-start sm:justify-between">
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-xs font-semibold text-blue-600">{{ $akt->tanggal?->format('d M Y') }}</span>
                                <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700">
                                    {{ ucfirst(str_replace('_', ' ', (string) $akt->status)) }}
                                </span>
                            </div>
                            <p class="font-semibold text-slate-900">{{ $akt->judul }}</p>
                            <p class="text-sm text-slate-600">{{ $akt->deskripsi }}</p>
                        </div>
                        @if ($akt->foto_kegiatan)
                            <a href="{{ \Illuminate\Support\Facades\Storage::url($akt->foto_kegiatan) }}" target="_blank"
                               class="shrink-0 overflow-hidden rounded-xl border border-slate-200">
                                <img src="{{ \Illuminate\Support\Facades\Storage::url($akt->foto_kegiatan) }}"
                                     alt="Dokumentasi {{ $akt->judul }}"
                                     class="h-20 w-28 object-cover transition hover:scale-105">
                            </a>
                        @endif
                    </div>
                @empty
                    <p class="px-5 py-6 text-center text-sm text-slate-500">Belum ada jurnal aktivitas pada bulan ini.</p>
                @endforelse
            </div>
        </section>

        {{-- Riwayat Rekonsiliasi & Audit Log --}}
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card-sm">
            <div class="border-b border-slate-100 px-5 py-4">
                <h2 class="text-base font-bold text-slate-900">Riwayat Rekonsiliasi &amp; Audit Perubahan ({{ $detail['period_label'] }})</h2>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse ($reconciliations as $rec)
                    <div class="px-5 py-4 text-sm">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="font-semibold text-slate-900">
                                {{ $rec->tanggal?->format('d M Y') }} — {{ ucfirst(str_replace('_', ' ', (string) $rec->proposed_action)) }}
                            </p>
                            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700">
                                {{ ucfirst(str_replace('_', ' ', (string) $rec->status_verifikasi)) }}
                            </span>
                        </div>
                        @if ($rec->alasan)
                            <p class="mt-1 text-xs text-slate-600">Alasan: {{ $rec->alasan }}</p>
                        @endif
                        <p class="mt-1 text-xs text-slate-400">
                            Diajukan: {{ $rec->requester->name ?? '-' }} ({{ $rec->requested_at?->format('d M Y H:i') ?? '-' }})
                            @if ($rec->approver)
                                • Divalidasi: {{ $rec->approver->name }} ({{ $rec->approved_at?->format('d M Y H:i') ?? '-' }})
                            @endif
                        </p>
                    </div>
                @empty
                    <p class="px-5 py-6 text-center text-sm text-slate-500">Belum ada pengajuan koreksi atau rekonsiliasi pada bulan ini.</p>
                @endforelse
            </div>
        </section>
    </div>
</div>
@endsection
