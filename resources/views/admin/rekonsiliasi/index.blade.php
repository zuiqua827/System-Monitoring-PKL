@extends('layouts.app', ['__pageTitle' => 'Audit & Rekonsiliasi Absensi Bulanan'])

@section('content')
<div class="px-4 py-4 sm:px-6 sm:py-8 lg:px-8">
    <div class="mx-auto max-w-7xl space-y-6">
        <div>
            <p class="text-xs font-bold uppercase tracking-[0.18em] text-blue-600">Admin Monitoring</p>
            <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900">Audit & Rekonsiliasi Absensi Bulanan</h1>
            <p class="mt-1 text-sm text-slate-500">Pantau detail kehadiran, check-in/check-out, keterlambatan, izin/sakit, alfa, riwayat libur, serta hasil rekonsiliasi per DUDI.</p>
        </div>

        <form method="GET" action="{{ route('admin.rekonsiliasi.index') }}" class="grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-4">
            <div class="sm:col-span-2">
                <label for="dudi_id" class="block text-xs font-semibold text-slate-600">Perusahaan / DUDI</label>
                <select id="dudi_id" name="dudi_id" class="mt-1 block w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                    @foreach($dudis as $d)
                        <option value="{{ $d->id }}" @selected((int) $selectedDudiId === (int) $d->id)>{{ $d->nama_perusahaan }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="bulan" class="block text-xs font-semibold text-slate-600">Bulan</label>
                <select id="bulan" name="bulan" class="mt-1 block w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                    @foreach(range(1, 12) as $m)
                        <option value="{{ $m }}" @selected($bulan === $m)>{{ \Carbon\Carbon::createFromDate(2026, $m, 1)->locale('id')->translatedFormat('F') }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex items-end gap-2">
                <div class="flex-1">
                    <label for="tahun" class="block text-xs font-semibold text-slate-600">Tahun</label>
                    <input type="number" id="tahun" name="tahun" value="{{ $tahun }}" class="mt-1 block w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                </div>
                <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Tampilkan</button>
            </div>
        </form>

        @if($audit)
            @include('admin.rekonsiliasi._audit_report', ['audit' => $audit])

            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 px-6 py-4">
                    <h2 class="text-base font-bold text-slate-900">Detail Temuan & Status Verifikasi ({{ $audit['dudi']->nama_perusahaan }})</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full divide-y divide-slate-200 text-xs">
                        <thead class="bg-slate-50">
                            <tr>
                                <th class="px-4 py-3 text-left font-bold uppercase text-slate-500">Tanggal</th>
                                <th class="px-4 py-3 text-left font-bold uppercase text-slate-500">Siswa</th>
                                <th class="px-4 py-3 text-left font-bold uppercase text-slate-500">Check-In / Out</th>
                                <th class="px-4 py-3 text-left font-bold uppercase text-slate-500">Status Awal</th>
                                <th class="px-4 py-3 text-left font-bold uppercase text-slate-500">Status Verifikasi</th>
                                <th class="px-4 py-3 text-left font-bold uppercase text-slate-500">Alasan / Validasi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($audit['rows'] as $row)
                                @php
                                    $abs = $row['absensi'];
                                    $recon = $row['reconciliation'];
                                @endphp
                                <tr>
                                    <td class="whitespace-nowrap px-4 py-3 font-medium text-slate-900">{{ $row['tanggal'] }}</td>
                                    <td class="px-4 py-3 font-semibold text-slate-800">{{ $row['siswa']?->nama ?? '-' }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-slate-600">
                                        {{ $abs?->jam_masuk ? \Carbon\Carbon::parse($abs->jam_masuk)->format('H:i') : '-' }}
                                        /
                                        {{ $abs?->jam_keluar ? \Carbon\Carbon::parse($abs->jam_keluar)->format('H:i') : '-' }}
                                    </td>
                                    <td class="px-4 py-3">{{ $abs?->status ?? ($row['leave']?->jenis ?? 'alpha') }}</td>
                                    <td class="px-4 py-3">
                                        <span class="rounded-full bg-slate-100 px-2.5 py-1 font-semibold text-slate-700">
                                            {{ \App\Models\AbsensiReconciliation::STATUS_LABELS[$row['status_verifikasi']] ?? $row['status_verifikasi'] }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-slate-600">
                                        {{ $recon?->alasan ?? '-' }}
                                        @if($recon?->approver)
                                            <span class="block text-[11px] text-emerald-700">Disetujui: {{ $recon->approver->name }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">Tidak ada catatan pada periode ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
</div>
@endsection
