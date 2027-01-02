@extends('layouts.app', ['__pageTitle' => 'Rekonsiliasi Absensi Bulanan'])

@section('content')
<div class="px-4 py-4 sm:px-6 sm:py-8 lg:px-8">
    <div class="mx-auto max-w-7xl space-y-6">
        <div>
            <p class="text-xs font-bold uppercase tracking-[0.18em] text-blue-600">DUDI</p>
            <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900">Rekonsiliasi Absensi Bulanan ({{ $dudi->nama_perusahaan }})</h1>
            <p class="mt-1 text-sm text-slate-500">Konfirmasi ketidakhadiran/libur atau data hadir tidak lengkap untuk divalidasi Guru Pembimbing.</p>
        </div>

        @if(session('success'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">{{ session('success') }}</div>
        @endif

        @include('admin.rekonsiliasi._audit_report', ['audit' => $audit])

        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-200 px-6 py-4">
                <h2 class="text-base font-bold text-slate-900">Daftar Audit & Pengajuan Koreksi</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full divide-y divide-slate-200 text-xs">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="px-4 py-3 text-left font-bold uppercase text-slate-500">Tanggal</th>
                            <th class="px-4 py-3 text-left font-bold uppercase text-slate-500">Siswa</th>
                            <th class="px-4 py-3 text-left font-bold uppercase text-slate-500">Check-In/Out</th>
                            <th class="px-4 py-3 text-left font-bold uppercase text-slate-500">Status Verifikasi</th>
                            <th class="px-4 py-3 text-left font-bold uppercase text-slate-500">Ajukan Koreksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($audit['rows'] as $row)
                            @php $abs = $row['absensi']; @endphp
                            <tr>
                                <td class="whitespace-nowrap px-4 py-3 font-medium text-slate-900">{{ $row['tanggal'] }}</td>
                                <td class="px-4 py-3 font-semibold text-slate-800">{{ $row['siswa']?->nama ?? '-' }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-slate-600">
                                    {{ $abs?->jam_masuk ? \Carbon\Carbon::parse($abs->jam_masuk)->format('H:i') : '-' }}
                                    /
                                    {{ $abs?->jam_keluar ? \Carbon\Carbon::parse($abs->jam_keluar)->format('H:i') : '-' }}
                                </td>
                                <td class="px-4 py-3">
                                    <span class="rounded-full bg-slate-100 px-2.5 py-1 font-semibold text-slate-700">
                                        {{ \App\Models\AbsensiReconciliation::STATUS_LABELS[$row['status_verifikasi']] ?? $row['status_verifikasi'] }}
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    @if($row['status_verifikasi'] !== \App\Models\AbsensiReconciliation::STATUS_TERVERIFIKASI)
                                        <form method="POST" action="{{ route('dudi.rekonsiliasi.submit') }}" class="flex flex-wrap items-center gap-2">
                                            @csrf
                                            <input type="hidden" name="penempatan_pkl_id" value="{{ $row['penempatan']->id }}">
                                            <input type="hidden" name="tanggal" value="{{ $row['tanggal'] }}">
                                            <select name="proposed_action" class="rounded-lg border border-slate-200 px-2 py-1 text-xs">
                                                <option value="tandai_libur_dikecualikan">Konfirmasi Hari Libur</option>
                                                <option value="pertahankan_hadir">Pertahankan Hadir (Tanpa Ubah Jam)</option>
                                                <option value="pertahankan_alfa">Pertahankan Alfa</option>
                                            </select>
                                            <input type="text" name="alasan" required minlength="5" placeholder="Alasan koreksi..." class="rounded-lg border border-slate-200 px-2 py-1 text-xs">
                                            <button type="submit" class="rounded-lg bg-blue-600 px-2.5 py-1 font-semibold text-white hover:bg-blue-700">Ajukan</button>
                                        </form>
                                    @else
                                        <span class="text-emerald-700 font-semibold">Sudah Terverifikasi</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">Tidak ada catatan pada periode ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
