@extends('layouts.app')

@section('title', 'Arsip Bulanan — ' . ($archive['period_label'] ?? ''))

@section('content')
@php
    $bulan = (int) ($archive['bulan'] ?? 12);
    $tahun = (int) ($archive['tahun'] ?? 2026);
    $rows = $archive['rows'] ?? [];
    $totals = $archive['totals'] ?? [];
    $isActivePeriod = (bool) ($archive['is_active_period'] ?? false);
    $months = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    $years = collect($periods)->pluck('tahun')->push($tahun)->unique()->sortDesc()->values();
@endphp

<div class="px-4 py-4 sm:px-6 sm:py-8 lg:px-8">
    <div class="mx-auto max-w-7xl space-y-6">
        {{-- Header --}}
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-blue-600">Arsip Bulanan • {{ $roleLabel }}</p>
                <h1 class="mt-1.5 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">
                    Arsip Periode {{ $archive['period_label'] }}
                </h1>
                <p class="mt-1 text-sm text-slate-500">
                    Arsip logis berbasis periode tanpa duplikasi atau penghapusan data. Periode aktif saat ini: <strong class="text-slate-700">{{ $activePeriod['label'] }}</strong>.
                </p>
            </div>
            @if ($reconcileRouteName)
                <a href="{{ route($reconcileRouteName, array_filter(['bulan' => $bulan, 'tahun' => $tahun, 'dudi_id' => $selectedDudiId])) }}"
                   class="inline-flex items-center justify-center gap-2 rounded-xl border border-indigo-200 bg-indigo-50 px-4 py-2.5 text-sm font-semibold text-indigo-700 transition hover:bg-indigo-100">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    Audit &amp; Rekonsiliasi {{ $archive['period_label'] }}
                </a>
            @endif
        </div>

        {{-- Filter Bar --}}
        <form method="GET" action="{{ route($routePrefix . '.index') }}"
              class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card-sm sm:p-5">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                <div>
                    <label for="bulan" class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Bulan</label>
                    <select id="bulan" name="bulan"
                            class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-500 focus:outline-none">
                        @foreach ($months as $num => $name)
                            <option value="{{ $num }}" @selected($bulan === $num)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="tahun" class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Tahun</label>
                    <select id="tahun" name="tahun"
                            class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-500 focus:outline-none">
                        @foreach ($years as $yr)
                            <option value="{{ $yr }}" @selected($tahun === (int) $yr)>{{ $yr }}</option>
                        @endforeach
                    </select>
                </div>

                @if ($dudis->count() > 1 || auth()->user()->hasRole('Super Admin') || auth()->user()->hasRole('Guru'))
                    <div>
                        <label for="dudi_id" class="block text-xs font-semibold uppercase tracking-wide text-slate-500">DUDI</label>
                        <select id="dudi_id" name="dudi_id"
                                class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-500 focus:outline-none">
                            <option value="">Semua DUDI</option>
                            @foreach ($dudis as $dudi)
                                <option value="{{ $dudi->id }}" @selected((int) $selectedDudiId === (int) $dudi->id)>
                                    {{ $dudi->nama_perusahaan }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                @endif

                <div class="{{ ($dudis->count() > 1 || auth()->user()->hasRole('Super Admin') || auth()->user()->hasRole('Guru')) ? '' : 'lg:col-span-2' }}">
                    <label for="search" class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Nama Siswa / NIS</label>
                    <input id="search" type="text" name="search" value="{{ $search ?? '' }}"
                           placeholder="Cari nama siswa atau NIS..."
                           class="mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm text-slate-800 placeholder:text-slate-400 focus:border-blue-500 focus:outline-none">
                </div>

                <div class="flex items-end gap-2">
                    <button type="submit"
                            class="inline-flex w-full items-center justify-center rounded-xl bg-blue-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-blue-700">
                        Tampilkan Arsip
                    </button>
                </div>
            </div>

            {{-- Quick Period Pills --}}
            @if (!empty($periods))
                <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-slate-100 pt-3">
                    <span class="text-xs font-semibold text-slate-400">Periode Tersedia:</span>
                    @foreach (array_slice($periods, 0, 6) as $p)
                        @php $isCurrentChip = ((int) $p['bulan'] === $bulan && (int) $p['tahun'] === $tahun); @endphp
                        <a href="{{ route($routePrefix . '.index', array_filter(['bulan' => $p['bulan'], 'tahun' => $p['tahun'], 'dudi_id' => $selectedDudiId, 'search' => $search])) }}"
                           class="rounded-full px-3 py-1 text-xs font-semibold transition {{ $isCurrentChip ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                            {{ $p['label'] }}
                        </a>
                    @endforeach
                </div>
            @endif
        </form>

        {{-- Summary Cards --}}
        <div class="grid gap-4 grid-cols-2 sm:grid-cols-3 lg:grid-cols-6">
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card-sm">
                <p class="text-xs font-semibold text-slate-500">Total Siswa</p>
                <p class="mt-2 text-2xl font-bold text-slate-900">{{ (int) ($totals['siswa'] ?? 0) }}</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card-sm">
                <p class="text-xs font-semibold text-slate-500">Total Hadir</p>
                <p class="mt-2 text-2xl font-bold text-emerald-600">{{ (int) ($totals['hadir'] ?? 0) }}</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card-sm">
                <p class="text-xs font-semibold text-slate-500">Terlambat</p>
                <p class="mt-2 text-2xl font-bold text-amber-600">{{ (int) ($totals['terlambat'] ?? 0) }}</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card-sm">
                <p class="text-xs font-semibold text-slate-500">Sakit / Izin</p>
                <p class="mt-2 text-2xl font-bold text-blue-600">{{ (int) ($totals['sakit'] ?? 0) + (int) ($totals['izin'] ?? 0) }}</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card-sm">
                <p class="text-xs font-semibold text-slate-500">Alfa</p>
                <p class="mt-2 text-2xl font-bold text-rose-600">{{ (int) ($totals['alfa'] ?? 0) }}</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card-sm">
                <p class="text-xs font-semibold text-slate-500">Jurnal / Foto</p>
                <p class="mt-2 text-2xl font-bold text-violet-600">
                    {{ (int) ($totals['jurnal'] ?? 0) }}
                    <span class="text-sm font-medium text-slate-400">/ {{ (int) ($totals['dokumentasi'] ?? 0) }}</span>
                </p>
            </div>
        </div>

        {{-- Archive Table --}}
        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card-sm">
            <div class="flex flex-col gap-2 border-b border-slate-100 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Daftar Arsip Siswa — {{ $archive['period_label'] }}</h2>
                    <p class="text-xs text-slate-500">
                        {{ $isActivePeriod ? 'Menampilkan periode bulan berjalan.' : 'Menampilkan arsip historis. Nilai valid tetap terjaga dan data masih dapat diaudit melalui Rekonsiliasi Absensi.' }}
                    </p>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Siswa</th>
                            <th class="px-4 py-3">DUDI</th>
                            <th class="px-4 py-3 text-center">Hadir</th>
                            <th class="px-4 py-3 text-center">Telat</th>
                            <th class="px-4 py-3 text-center">Sakit/Izin</th>
                            <th class="px-4 py-3 text-center">Alfa</th>
                            <th class="px-4 py-3 text-center">Jurnal &amp; Foto</th>
                            <th class="px-4 py-3 text-center">Nilai</th>
                            <th class="px-4 py-3 text-center">Rekonsiliasi</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($rows as $row)
                            @php
                                $penempatan = $row['penempatan'];
                                $att = $row['attendance'];
                                $nilai = $row['penilaian'];
                                $rec = $row['reconciliation'];
                            @endphp
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-4 py-3.5">
                                    <p class="font-semibold text-slate-900">{{ $penempatan->siswa->nama ?? '-' }}</p>
                                    <p class="text-xs text-slate-500">
                                        NIS {{ $penempatan->siswa->nis ?? '-' }} • {{ $penempatan->siswa->kelas->nama ?? '-' }}
                                    </p>
                                </td>
                                <td class="px-4 py-3.5">
                                    <p class="font-medium text-slate-800">{{ $penempatan->dudi->nama_perusahaan ?? '-' }}</p>
                                    <p class="text-xs text-slate-500">Pembimbing: {{ $penempatan->guru->nama ?? '-' }}</p>
                                </td>
                                <td class="px-4 py-3.5 text-center">
                                    <span class="font-semibold text-emerald-700">{{ (int) ($att['hadir'] ?? 0) }}</span>
                                    <span class="text-xs text-slate-400">/{{ (int) ($att['total_hari_wajib'] ?? 0) }}</span>
                                </td>
                                <td class="px-4 py-3.5 text-center font-medium text-amber-600">{{ (int) ($att['terlambat'] ?? 0) }}</td>
                                <td class="px-4 py-3.5 text-center text-blue-600">{{ (int) ($att['sakit'] ?? 0) }} / {{ (int) ($att['izin'] ?? 0) }}</td>
                                <td class="px-4 py-3.5 text-center font-semibold {{ ((int) ($att['alfa'] ?? 0)) > 0 ? 'text-rose-600' : 'text-slate-500' }}">
                                    {{ (int) ($att['alfa'] ?? 0) }}
                                </td>
                                <td class="px-4 py-3.5 text-center">
                                    <span class="font-semibold text-slate-800">{{ $row['total_jurnal'] }}</span>
                                    <span class="text-xs text-slate-500">jurnal</span>
                                    <span class="mx-1 text-slate-300">•</span>
                                    <span class="font-semibold text-violet-600">{{ $row['total_dokumentasi'] }}</span>
                                    <span class="text-xs text-slate-500">foto</span>
                                </td>
                                <td class="px-4 py-3.5 text-center">
                                    @if ($nilai && $nilai->nilai_akhir !== null)
                                        <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-bold text-emerald-700">
                                            {{ number_format((float) $nilai->nilai_akhir, 1) }} ({{ $nilai->predikat ?? '-' }})
                                        </span>
                                    @else
                                        <span class="text-xs text-slate-400">Belum dinilai</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 text-center">
                                    @if (($rec['menunggu_persetujuan'] ?? 0) > 0)
                                        <span class="inline-flex rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700">
                                            {{ $rec['menunggu_persetujuan'] }} Menunggu
                                        </span>
                                    @elseif (($rec['perlu_verifikasi'] ?? 0) > 0)
                                        <span class="inline-flex rounded-full bg-rose-50 px-2.5 py-0.5 text-xs font-semibold text-rose-700">
                                            {{ $rec['perlu_verifikasi'] }} Perlu Verifikasi
                                        </span>
                                    @elseif (($rec['terverifikasi'] ?? 0) > 0)
                                        <span class="inline-flex rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700">
                                            {{ $rec['terverifikasi'] }} Terverifikasi
                                        </span>
                                    @else
                                        <span class="text-xs text-slate-400">-</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 text-right">
                                    <a href="{{ route($routePrefix . '.show', ['penempatan' => $penempatan->id, 'bulan' => $bulan, 'tahun' => $tahun]) }}"
                                       class="inline-flex items-center rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-blue-600">
                                        Detail Arsip
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="px-4 py-10 text-center text-sm text-slate-500">
                                    Tidak ada data penempatan yang cocok dengan filter arsip pada periode ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
