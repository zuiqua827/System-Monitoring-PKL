@extends('layouts.app')

@section('title', 'Detail Penilaian')

@section('content')
<div class="px-4 py-4 sm:px-6 sm:py-8 lg:px-8">
    <div class="mx-auto max-w-4xl space-y-6">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-blue-600">Penilaian</p>
                <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Hasil Penilaian PKL</h1>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('siswa.penilaian.index') }}" class="inline-flex items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-5 py-2.5 text-sm font-semibold text-slate-700 shadow-card-sm transition hover:bg-slate-50">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" /></svg>
                    Kembali
                </a>
            </div>
        </div>

        {{-- Informasi Penilaian --}}
        <div class="rounded-2xl border border-slate-200 bg-white shadow-card-sm">
            <div class="border-b border-slate-100 px-6 py-5">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <h3 class="text-base font-bold text-slate-900">Informasi Penilaian PKL</h3>
                        <p class="mt-1 text-sm text-slate-500">Detail hasil penilaian PKL Anda</p>
                    </div>
                    <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-bold
                        @if($penilaian->status === 'final') bg-emerald-100 text-emerald-700
                        @else bg-amber-100 text-amber-700 @endif">
                        <span class="h-1.5 w-1.5 rounded-full {{ $penilaian->status === 'final' ? 'bg-emerald-500' : 'bg-amber-500' }}"></span>
                        {{ $penilaian->status === 'final' ? 'Final' : 'Draft' }}
                    </span>
                </div>
            </div>
            <div class="grid gap-px overflow-hidden rounded-b-2xl bg-slate-100 sm:grid-cols-2">
                <div class="bg-white px-6 py-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Periode PKL</p>
                    <p class="mt-1 text-sm font-semibold text-slate-900">{{ $penilaian->penempatanPKL?->periodePKL?->nama ?? '-' }}</p>
                </div>
                <div class="bg-white px-6 py-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Guru Pembimbing</p>
                    <p class="mt-1 text-sm font-medium text-slate-900">{{ $penilaian->penempatanPKL?->guru?->nama ?? '-' }}</p>
                </div>
                <div class="bg-white px-6 py-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Perusahaan (DUDI)</p>
                    <p class="mt-1 text-sm font-medium text-slate-900">{{ $penilaian->penempatanPKL?->dudi?->nama_perusahaan ?? '-' }}</p>
                </div>
                <div class="bg-white px-6 py-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Tanggal Penilaian</p>
                    <p class="mt-1 text-sm font-medium text-slate-900">{{ $penilaian->tanggal_penilaian ? $penilaian->tanggal_penilaian->format('d/m/Y') : '-' }}</p>
                </div>
                <div class="bg-white px-6 py-4 sm:col-span-2">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Dinilai Oleh</p>
                    <p class="mt-1 text-sm font-medium text-slate-900">{{ $penilaian->dinilaiOleh?->name ?? '-' }}</p>
                </div>
            </div>
        </div>

        {{-- Tabel Aspek Penilaian --}}
        <div class="rounded-2xl border border-slate-200 bg-white shadow-card-sm overflow-hidden">
            <div class="border-b border-slate-100 px-6 py-5">
                <h3 class="text-base font-bold text-slate-900">Penilaian Per Aspek</h3>
                <p class="mt-1 text-sm text-slate-500">Rincian nilai, predikat, dan deskripsi khusus per aspek</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="border-b border-slate-200 bg-slate-50 text-xs font-bold text-slate-500 uppercase tracking-wider">
                            <th class="px-4 py-3 text-center w-12">No</th>
                            <th class="px-4 py-3">Aspek Penilaian</th>
                            <th class="px-4 py-3 text-center w-20">Bobot</th>
                            <th class="px-4 py-3 text-center w-20">Nilai</th>
                            <th class="px-4 py-3 text-center w-24">Predikat</th>
                            <th class="px-4 py-3">Deskripsi Aspek</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-sm">
                        @php
                            $aspekList = [
                                ['no' => 1, 'key' => 'kehadiran', 'nama' => 'Kehadiran', 'bobot' => 4, 'nilai' => $penilaian->nilai_kehadiran],
                                ['no' => 2, 'key' => 'kerjasama', 'nama' => 'Kerja Sama', 'bobot' => 2, 'nilai' => $penilaian->nilai_kerjasama],
                                ['no' => 3, 'key' => 'komunikasi', 'nama' => 'Komunikasi', 'bobot' => 2, 'nilai' => $penilaian->nilai_komunikasi],
                                ['no' => 4, 'key' => 'problem_solving', 'nama' => 'Problem Solving', 'bobot' => 2, 'nilai' => $penilaian->nilai_problem_solving],
                                ['no' => 5, 'key' => 'teknis', 'nama' => 'Teknis', 'bobot' => 2, 'nilai' => $penilaian->nilai_teknis],
                                ['no' => 6, 'key' => 'inisiatif', 'nama' => 'Inisiatif', 'bobot' => 2, 'nilai' => $penilaian->nilai_inisiatif],
                            ];
                        @endphp
                        @foreach($aspekList as $asp)
                            @php
                                $pred = \App\Services\PenilaianService::calculatePredikatStatic($asp['nilai']) ?? '-';
                                $desk = \App\Services\PenilaianService::getDeskripsiAspek($asp['key'], $asp['nilai']);
                                $badgeClass = \App\Services\PenilaianService::getPredikatBadgeClasses($pred === '-' ? null : $pred);
                            @endphp
                            <tr class="hover:bg-slate-50/80 transition">
                                <td class="px-4 py-3.5 text-center text-slate-500 font-medium">{{ $asp['no'] }}</td>
                                <td class="px-4 py-3.5 font-bold text-slate-900">{{ $asp['nama'] }}</td>
                                <td class="px-4 py-3.5 text-center text-slate-600">{{ $asp['bobot'] }}</td>
                                <td class="px-4 py-3.5 text-center font-bold text-slate-900">{{ $asp['nilai'] ?? '-' }}</td>
                                <td class="px-4 py-3.5 text-center">
                                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-bold {{ $badgeClass }}">
                                        {{ $pred }}
                                    </span>
                                </td>
                                <td class="px-4 py-3.5 text-slate-600 text-xs leading-relaxed">{{ $desk }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Ringkasan Nilai --}}
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="rounded-2xl border border-blue-200 bg-blue-50 p-6 text-center">
                <p class="text-xs font-semibold uppercase tracking-wide text-blue-600">Nilai Akhir</p>
                <p class="mt-2 text-3xl font-bold text-blue-700">{{ $penilaian->nilai_akhir !== null ? number_format((float) $penilaian->nilai_akhir, 2) : '-' }}</p>
            </div>
            <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-6 text-center">
                <p class="text-xs font-semibold uppercase tracking-wide text-emerald-600">Predikat Nilai Akhir</p>
                <div class="mt-2">
                    @if($penilaian->predikat)
                        <span class="inline-flex items-center rounded-full px-4 py-1 text-2xl font-bold {{ \App\Services\PenilaianService::getPredikatBadgeClasses($penilaian->predikat) }}">
                            {{ $penilaian->predikat }}
                        </span>
                    @else
                        <p class="text-3xl font-bold text-slate-400">-</p>
                    @endif
                </div>
            </div>
        </div>

        {{-- Deskripsi Nilai Akhir & Catatan DUDI / Guru --}}
        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-card-sm space-y-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Deskripsi Nilai Akhir</p>
                <p class="mt-1 text-sm text-slate-700 leading-relaxed">
                    @if($penilaian->predikat)
                        {{ \App\Services\PenilaianService::getDeskripsiPredikat($penilaian->predikat) }}
                    @else
                        Deskripsi nilai akhir akan tersedia setelah seluruh aspek penilaian lengkap.
                    @endif
                </p>
            </div>
            <div class="border-t border-slate-100 pt-4">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Catatan DUDI</p>
                <p class="mt-1 text-sm text-slate-700">{{ $penilaian->catatan ?: 'Belum ada catatan dari DUDI.' }}</p>
            </div>
            @if($penilaian->catatan_guru)
                <div class="border-t border-slate-100 pt-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Catatan Guru Pembimbing</p>
                    <p class="mt-1 text-sm text-slate-700">{{ $penilaian->catatan_guru }}</p>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
