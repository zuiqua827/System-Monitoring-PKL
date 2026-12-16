@php
    /**
     * @var \Illuminate\Contracts\Pagination\LengthAwarePaginator $placements
     * @var array{total_siswa: int, sudah_dinilai: int, final: int, draft: int, belum_dinilai: int} $stats
     * @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\PeriodePKL> $periodes
     */
@endphp

@extends('layouts.app')

@section('title', 'Penilaian Siswa Bimbingan')

@section('content')
<div class="px-4 py-4 sm:px-6 sm:py-8 lg:px-8">
    <div class="mx-auto max-w-7xl space-y-6">

        {{-- Header --}}
        <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-blue-600">Guru Pembimbing</p>
                <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Penilaian Siswa Bimbingan</h1>
                <p class="mt-2 text-sm text-slate-500">Pantau status penilaian dari pembimbing DUDI dan cetak rapor PKL siswa bimbingan Anda</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <form method="POST" action="{{ route('guru.penilaian.recalculate') }}"
                      data-confirm="Hitung ulang nilai kehadiran dan nilai akhir siswa bimbingan berdasarkan data absensi terbaru?"
                      data-confirm-title="Hitung Ulang Nilai"
                      data-confirm-btn="Ya, Hitung Ulang">
                    @csrf
                    <button type="submit" class="inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-card-sm transition hover:bg-slate-50">
                        Hitung Ulang Nilai
                    </button>
                </form>
                <a href="{{ route('guru.laporan.penilaian') }}" class="inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-card-sm transition hover:bg-slate-50">
                    Buka Laporan Hasil Penilaian
                </a>
            </div>
        </div>

        {{-- Summary Cards --}}
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card-sm">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Total Siswa Bimbingan</p>
                <p class="mt-1.5 text-2xl font-bold text-slate-900">{{ number_format($stats['total_siswa'] ?? 0) }}</p>
            </div>
            <div class="rounded-2xl border border-emerald-200 bg-emerald-50/70 p-4 shadow-card-sm">
                <p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">Penilaian Final</p>
                <p class="mt-1.5 text-2xl font-bold text-emerald-800">{{ number_format($stats['final'] ?? 0) }}</p>
            </div>
            <div class="rounded-2xl border border-amber-200 bg-amber-50/70 p-4 shadow-card-sm">
                <p class="text-xs font-semibold uppercase tracking-wide text-amber-700">Draft DUDI</p>
                <p class="mt-1.5 text-2xl font-bold text-amber-800">{{ number_format($stats['draft'] ?? 0) }}</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4 shadow-card-sm">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-600">Belum Dinilai</p>
                <p class="mt-1.5 text-2xl font-bold text-slate-800">{{ number_format($stats['belum_dinilai'] ?? 0) }}</p>
            </div>
        </div>

        {{-- Filters --}}
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card-sm">
            <form method="GET" action="{{ route('guru.penilaian.index') }}" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center ps-3.5 text-slate-400">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </span>
                    <input type="text" name="search" placeholder="Cari siswa, NIS, atau DUDI..." value="{{ request('search') }}"
                           class="block w-full rounded-xl border border-slate-200 bg-white py-2.5 ps-10 pe-4 text-sm text-slate-900 shadow-sm placeholder-slate-400 transition focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                </div>
                <div>
                    <select name="status" class="block w-full rounded-xl border border-slate-200 bg-white py-2.5 px-4 text-sm text-slate-900 shadow-sm transition focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                        <option value="">Semua Status</option>
                        <option value="final" {{ request('status') === 'final' ? 'selected' : '' }}>Final</option>
                        <option value="draft" {{ request('status') === 'draft' ? 'selected' : '' }}>Draft</option>
                        <option value="belum_dinilai" {{ request('status') === 'belum_dinilai' ? 'selected' : '' }}>Belum Dinilai</option>
                    </select>
                </div>
                <div>
                    <select name="periode_id" class="block w-full rounded-xl border border-slate-200 bg-white py-2.5 px-4 text-sm text-slate-900 shadow-sm transition focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                        <option value="">Semua Periode</option>
                        @foreach($periodes as $p)
                            <option value="{{ $p->id }}" {{ (string) request('periode_id') === (string) $p->id ? 'selected' : '' }}>{{ $p->nama }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex items-center gap-2">
                    <button type="submit" class="inline-flex items-center rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700">Filter</button>
                    @if(request()->anyFilled(['search', 'status', 'periode_id']))
                        <a href="{{ route('guru.penilaian.index') }}" class="inline-flex items-center rounded-xl border border-slate-200 bg-white px-5 py-2.5 text-sm font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50">Reset</a>
                    @endif
                </div>
            </form>
        </div>

        {{-- Table --}}
        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card-sm">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[820px] divide-y divide-slate-200">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="w-14 px-4 py-3.5 text-left text-xs font-bold uppercase tracking-wide text-slate-500">No</th>
                            <th class="px-4 py-3.5 text-left text-xs font-bold uppercase tracking-wide text-slate-500">Siswa</th>
                            <th class="px-4 py-3.5 text-left text-xs font-bold uppercase tracking-wide text-slate-500">Perusahaan / Periode</th>
                            <th class="px-4 py-3.5 text-left text-xs font-bold uppercase tracking-wide text-slate-500">Nilai Akhir</th>
                            <th class="px-4 py-3.5 text-left text-xs font-bold uppercase tracking-wide text-slate-500">Predikat</th>
                            <th class="px-4 py-3.5 text-left text-xs font-bold uppercase tracking-wide text-slate-500">Status</th>
                            <th class="px-4 py-3.5 text-center text-xs font-bold uppercase tracking-wide text-slate-500">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($placements as $index => $placement)
                            @php
                                $penilaian = $placement->penilaian;
                                $kelasNama = $placement->siswa?->kelas?->nama;
                                $jurusanKode = $placement->siswa?->kelas?->jurusan?->kode ?: $placement->siswa?->kelas?->jurusan?->nama;
                            @endphp
                            <tr class="transition hover:bg-slate-50">
                                <td class="px-4 py-3.5 text-sm text-slate-500">{{ ($placements->firstItem() ?? 0) + $index }}</td>
                                <td class="px-4 py-3.5">
                                    <p class="text-sm font-semibold text-slate-900">{{ $placement->siswa?->nama ?? '-' }}</p>
                                    <p class="text-xs text-slate-500">
                                        NIS: {{ $placement->siswa?->nis ?: '-' }}
                                        @if($kelasNama)
                                            &bull; {{ $kelasNama }}@if($jurusanKode) ({{ $jurusanKode }})@endif
                                        @endif
                                    </p>
                                </td>
                                <td class="px-4 py-3.5">
                                    <p class="text-sm font-medium text-slate-700">{{ $placement->dudi?->nama_perusahaan ?? '-' }}</p>
                                    <p class="text-xs text-slate-500">{{ $placement->periodePKL?->nama ?? '-' }}</p>
                                </td>
                                <td class="px-4 py-3.5 text-sm font-bold text-slate-900">
                                    {{ $penilaian && $penilaian->nilai_akhir !== null ? number_format((float) $penilaian->nilai_akhir, 2) : '-' }}
                                </td>
                                <td class="px-4 py-3.5">
                                    @if($penilaian && $penilaian->predikat)
                                        <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-bold {{ \App\Services\PenilaianService::getPredikatBadgeClasses($penilaian->predikat) }}">
                                            {{ $penilaian->predikat }}
                                        </span>
                                    @else
                                        <span class="text-slate-400">-</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5">
                                    @if($penilaian === null)
                                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-1 text-xs font-bold text-slate-600">Belum Dinilai</span>
                                    @elseif($penilaian->status === 'final')
                                        <span class="inline-flex items-center rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-bold text-emerald-800">Final</span>
                                    @else
                                        <span class="inline-flex items-center rounded-full bg-amber-100 px-2.5 py-1 text-xs font-bold text-amber-800">Draft</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5">
                                    <div class="flex items-center justify-center gap-1.5">
                                        @if($penilaian !== null)
                                            <a href="{{ route('guru.penilaian.show', $penilaian->id) }}" class="inline-flex items-center rounded-lg bg-blue-50 px-2.5 py-1.5 text-xs font-semibold text-blue-700 transition hover:bg-blue-100">Lihat Nilai PKL</a>
                                            @if($penilaian->status === 'final')
                                                <a href="{{ route('guru.penilaian.print', $penilaian->id) }}" class="inline-flex items-center rounded-lg bg-emerald-50 px-2.5 py-1.5 text-xs font-semibold text-emerald-700 transition hover:bg-emerald-100">Cetak PDF</a>
                                            @endif
                                        @else
                                            <span class="text-xs italic text-slate-400">Menunggu Penilaian DUDI</span>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7">
                                    <div class="flex flex-col items-center justify-center gap-3 px-6 py-14 text-center">
                                        <div class="flex h-14 w-14 items-center justify-center rounded-2xl bg-slate-100 text-slate-400">
                                            <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M7 4.5h10A2.5 2.5 0 0 1 19.5 7v13l-3.75-2-3.75 2-3.75-2-3.75 2V7A2.5 2.5 0 0 1 7 4.5Z" />
                                            </svg>
                                        </div>
                                        <p class="text-sm font-semibold text-slate-700">
                                            @if(request()->anyFilled(['search', 'status', 'periode_id']))
                                                Tidak ada data penilaian yang sesuai dengan filter yang dipilih.
                                            @else
                                                Belum ada siswa bimbingan untuk ditampilkan pada menu penilaian.
                                            @endif
                                        </p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($placements->hasPages())
                <div class="border-t border-slate-200 px-5 py-4">
                    {{ $placements->appends(request()->query())->links() }}
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
