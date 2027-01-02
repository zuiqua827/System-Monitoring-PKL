@extends('layouts.app', ['__pageTitle' => 'Validasi Rekonsiliasi Absensi'])

@section('content')
<div class="px-4 py-4 sm:px-6 sm:py-8 lg:px-8">
    <div class="mx-auto max-w-7xl space-y-6">
        <div>
            <p class="text-xs font-bold uppercase tracking-[0.18em] text-blue-600">Guru Pembimbing</p>
            <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900">Validasi Koreksi & Rekonsiliasi Absensi</h1>
            <p class="mt-1 text-sm text-slate-500">Tinjau pengajuan koreksi dari DUDI sebelum memperbarui rekap dan menghitung ulang nilai siswa.</p>
        </div>

        @if(session('success'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">{{ session('success') }}</div>
        @endif

        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full divide-y divide-slate-200 text-xs">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="px-4 py-3 text-left font-bold uppercase text-slate-500">Tanggal</th>
                            <th class="px-4 py-3 text-left font-bold uppercase text-slate-500">Siswa / DUDI</th>
                            <th class="px-4 py-3 text-left font-bold uppercase text-slate-500">Usulan & Alasan</th>
                            <th class="px-4 py-3 text-left font-bold uppercase text-slate-500">Status</th>
                            <th class="px-4 py-3 text-left font-bold uppercase text-slate-500">Validasi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($reconciliations as $item)
                            <tr>
                                <td class="whitespace-nowrap px-4 py-3 font-semibold text-slate-900">{{ $item->tanggal->format('d M Y') }}</td>
                                <td class="px-4 py-3">
                                    <p class="font-semibold text-slate-900">{{ $item->penempatanPKL?->siswa?->nama ?? '-' }}</p>
                                    <p class="text-slate-500">{{ $item->dudi?->nama_perusahaan ?? '-' }}</p>
                                </td>
                                <td class="px-4 py-3">
                                    <p class="font-medium text-slate-800">{{ $item->proposed_action ?? $item->kategori_temuan }}</p>
                                    <p class="text-slate-500">{{ $item->alasan ?? '-' }}</p>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="rounded-full bg-slate-100 px-2.5 py-1 font-semibold text-slate-700">
                                        {{ \App\Models\AbsensiReconciliation::STATUS_LABELS[$item->status_verifikasi] ?? $item->status_verifikasi }}
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    @if($item->status_verifikasi === \App\Models\AbsensiReconciliation::STATUS_MENUNGGU_PERSETUJUAN)
                                        <form method="POST" action="{{ route('guru.rekonsiliasi.validate', $item->id) }}" class="flex flex-wrap items-center gap-2">
                                            @csrf
                                            <input type="text" name="catatan_guru" placeholder="Catatan guru (opsional)" class="rounded-lg border border-slate-200 px-2 py-1 text-xs">
                                            <button type="submit" name="decision" value="approve" class="rounded-lg bg-emerald-600 px-2.5 py-1 font-semibold text-white hover:bg-emerald-700">Setujui</button>
                                            <button type="submit" name="decision" value="reject" class="rounded-lg bg-red-50 px-2.5 py-1 font-semibold text-red-700 hover:bg-red-100">Tolak</button>
                                        </form>
                                    @else
                                        <span class="text-slate-500">{{ $item->catatan_guru ?: '-' }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">Belum ada pengajuan rekonsiliasi pada periode ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
