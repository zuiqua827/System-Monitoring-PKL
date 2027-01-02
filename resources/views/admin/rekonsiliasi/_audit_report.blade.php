@php
    $counts = $audit['report']['counts'] ?? [];
    $comparisons = $audit['report']['student_comparisons'] ?? [];
@endphp

{{-- Ringkasan Laporan Hasil Audit --}}
<div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
        <p class="text-xs font-semibold uppercase text-slate-500">Diperiksa</p>
        <p class="mt-1 text-2xl font-bold text-slate-900">{{ $counts['jumlah_diperiksa'] ?? 0 }}</p>
    </div>
    <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 shadow-sm">
        <p class="text-xs font-semibold uppercase text-amber-700">Perlu Verifikasi</p>
        <p class="mt-1 text-2xl font-bold text-amber-800">{{ $counts['jumlah_perlu_verifikasi'] ?? 0 }}</p>
    </div>
    <div class="rounded-2xl border border-blue-200 bg-blue-50 p-4 shadow-sm">
        <p class="text-xs font-semibold uppercase text-blue-700">Menunggu Persetujuan</p>
        <p class="mt-1 text-2xl font-bold text-blue-800">{{ $counts['jumlah_menunggu_persetujuan'] ?? 0 }}</p>
    </div>
    <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 shadow-sm">
        <p class="text-xs font-semibold uppercase text-emerald-700">Terverifikasi / Dikoreksi</p>
        <p class="mt-1 text-2xl font-bold text-emerald-800">{{ $counts['jumlah_terverifikasi'] ?? 0 }}</p>
    </div>
    <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4 shadow-sm">
        <p class="text-xs font-semibold uppercase text-slate-600">Hari Libur Bulan Ini</p>
        <p class="mt-1 text-2xl font-bold text-slate-800">{{ $audit['holidays']->count() }}</p>
    </div>
</div>

{{-- Perbandingan Rekap & Nilai Sebelum vs Sesudah --}}
<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
    <div class="border-b border-slate-200 px-6 py-4">
        <h2 class="text-base font-bold text-slate-900">Laporan Rekap & Nilai Sebelum vs Sesudah Rekonsiliasi</h2>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full divide-y divide-slate-200 text-xs">
            <thead class="bg-slate-50">
                <tr>
                    <th class="px-4 py-3 text-left font-bold uppercase text-slate-500">Siswa</th>
                    <th class="px-4 py-3 text-left font-bold uppercase text-slate-500">Sebelum (H/T/I/S/A · Nilai)</th>
                    <th class="px-4 py-3 text-left font-bold uppercase text-slate-500">Sesudah (H/T/I/S/A · Nilai)</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($comparisons as $comp)
                    @php
                        $b = $comp['before'];
                        $a = $comp['after'];
                    @endphp
                    <tr>
                        <td class="px-4 py-3 font-semibold text-slate-900">{{ $comp['siswa']?->nama ?? '-' }}</td>
                        <td class="px-4 py-3 text-slate-600">
                            {{ $b['hadir'] ?? 0 }}/{{ $b['terlambat'] ?? 0 }}/{{ $b['izin'] ?? 0 }}/{{ $b['sakit'] ?? 0 }}/{{ $b['alfa'] ?? 0 }}
                            · Skor Hadir: <span class="font-bold">{{ $b['nilai_kehadiran'] ?? 0 }}</span>
                            @if(($b['nilai_akhir'] ?? null) !== null) · Akhir: {{ $b['nilai_akhir'] }} @endif
                        </td>
                        <td class="px-4 py-3 text-emerald-700 font-medium">
                            {{ $a['hadir'] ?? 0 }}/{{ $a['terlambat'] ?? 0 }}/{{ $a['izin'] ?? 0 }}/{{ $a['sakit'] ?? 0 }}/{{ $a['alfa'] ?? 0 }}
                            · Skor Hadir: <span class="font-bold">{{ $a['nilai_kehadiran'] ?? 0 }}</span>
                            @if(($a['nilai_akhir'] ?? null) !== null) · Akhir: {{ $a['nilai_akhir'] }} @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="px-4 py-6 text-center text-slate-500">Belum ada data siswa pada DUDI ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
