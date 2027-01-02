@extends('layouts.app', ['__pageTitle' => 'Kalender Umum & Monitoring Jadwal DUDI'])

@section('content')
<div class="px-4 py-4 sm:px-6 sm:py-8 lg:px-8">
    <div class="mx-auto max-w-7xl space-y-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-blue-600">Kalender & Kepatuhan</p>
                <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900">Kalender Umum & Pantauan Jadwal DUDI</h1>
                <p class="mt-1 text-sm text-slate-500">Kelola libur nasional, libur sekolah, kebijakan umum, serta pantau jadwal dan riwayat perubahan seluruh DUDI.</p>
            </div>
        </div>

        @if(session('success'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">{{ session('success') }}</div>
        @endif
        @if($errors->any())
            <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800">
                <ul class="list-disc pl-5 space-y-1">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Form Tambah Kalender Umum / Hari Libur --}}
        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-base font-bold text-slate-900">Tambah Hari Libur Umum / Kebijakan</h2>
            <form action="{{ route('admin.hari-libur.store') }}" method="POST" class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                @csrf
                <div>
                    <label for="tanggal" class="block text-xs font-semibold text-slate-700">Tanggal <span class="text-red-500">*</span></label>
                    <input type="date" id="tanggal" name="tanggal" value="{{ old('tanggal') }}" required
                           class="mt-1 block w-full rounded-xl border border-slate-200 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none">
                </div>
                <div>
                    <label for="kategori" class="block text-xs font-semibold text-slate-700">Kategori <span class="text-red-500">*</span></label>
                    <select id="kategori" name="kategori" required
                            class="mt-1 block w-full rounded-xl border border-slate-200 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none">
                        @foreach($kategoriLabels as $val => $label)
                            <option value="{{ $val }}" @selected(old('kategori', 'nasional') === $val)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="lg:col-span-2">
                    <label for="nama" class="block text-xs font-semibold text-slate-700">Nama Hari Libur / Kebijakan <span class="text-red-500">*</span></label>
                    <input type="text" id="nama" name="nama" value="{{ old('nama') }}" placeholder="Contoh: Tahun Baru / Libur Semester Sekolah" required
                           class="mt-1 block w-full rounded-xl border border-slate-200 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none">
                </div>
                <div class="flex items-end">
                    <button type="submit" class="w-full rounded-xl bg-blue-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-blue-700">
                        + Tambah Libur
                    </button>
                </div>
                <div class="sm:col-span-2 lg:col-span-5">
                    <label for="keterangan" class="block text-xs font-semibold text-slate-700">Alasan / Keterangan</label>
                    <input type="text" id="keterangan" name="keterangan" value="{{ old('keterangan') }}" placeholder="Catatan kebijakan atau nomor surat edaran (opsional)"
                           class="mt-1 block w-full rounded-xl border border-slate-200 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none">
                </div>
            </form>
        </div>

        {{-- Daftar Kalender Umum --}}
        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-200 px-6 py-4">
                <h2 class="text-base font-bold text-slate-900">Daftar Kalender Umum (Libur Nasional, Sekolah, & Kebijakan)</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-bold uppercase text-slate-500">Tanggal</th>
                            <th class="px-6 py-3 text-left text-xs font-bold uppercase text-slate-500">Kategori</th>
                            <th class="px-6 py-3 text-left text-xs font-bold uppercase text-slate-500">Nama & Alasan</th>
                            <th class="px-6 py-3 text-left text-xs font-bold uppercase text-slate-500">Dibuat Oleh</th>
                            <th class="px-6 py-3 text-center text-xs font-bold uppercase text-slate-500">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($hariLiburs as $item)
                            <tr>
                                <td class="whitespace-nowrap px-6 py-3.5 font-semibold text-slate-900">{{ $item->tanggal->format('d M Y') }}</td>
                                <td class="whitespace-nowrap px-6 py-3.5">
                                    <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">
                                        {{ $kategoriLabels[$item->kategori] ?? ucfirst((string) $item->kategori) }}
                                    </span>
                                </td>
                                <td class="px-6 py-3.5">
                                    <p class="font-medium text-slate-900">{{ $item->nama }}</p>
                                    @if($item->keterangan)
                                        <p class="text-xs text-slate-500">{{ $item->keterangan }}</p>
                                    @endif
                                </td>
                                <td class="px-6 py-3.5 text-xs text-slate-600">{{ $item->creator?->name ?? 'Sistem' }}</td>
                                <td class="px-6 py-3.5 text-center">
                                    <form action="{{ route('admin.hari-libur.destroy', $item->id) }}" method="POST" onsubmit="return confirm('Kembalikan tanggal ini menjadi hari operasional normal?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="rounded-lg bg-red-50 px-3 py-1.5 text-xs font-semibold text-red-700 hover:bg-red-100">Hapus</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-6 py-8 text-center text-sm text-slate-500">Belum ada hari libur umum terdaftar.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($hariLiburs->hasPages())
                <div class="border-t border-slate-100 px-6 py-4">{{ $hariLiburs->links() }}</div>
            @endif
        </div>

        {{-- Pantauan Jadwal Operasional Seluruh DUDI --}}
        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-200 px-6 py-4">
                <h2 class="text-base font-bold text-slate-900">Pantauan Kalender Operasional Per DUDI</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-bold uppercase text-slate-500">Perusahaan / DUDI</th>
                            <th class="px-6 py-3 text-left text-xs font-bold uppercase text-slate-500">Hari Masuk</th>
                            <th class="px-6 py-3 text-left text-xs font-bold uppercase text-slate-500">Status Jadwal</th>
                            <th class="px-6 py-3 text-center text-xs font-bold uppercase text-slate-500">Detail</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($dudis as $d)
                            <tr>
                                <td class="px-6 py-3.5 font-semibold text-slate-900">{{ $d->nama_perusahaan }}</td>
                                <td class="px-6 py-3.5 text-xs text-slate-600">{{ implode(', ', array_map('ucfirst', $d->getEffectiveHariOperasional())) }}</td>
                                <td class="px-6 py-3.5">
                                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $d->hasOperationalScheduleConfigured() ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">
                                        {{ $d->hasOperationalScheduleConfigured() ? 'Terkonfigurasi' : 'Belum Diatur' }}
                                    </span>
                                </td>
                                <td class="px-6 py-3.5 text-center">
                                    <a href="{{ route('admin.dudi.show', $d->id) }}" class="text-xs font-semibold text-blue-600 hover:underline">Lihat DUDI</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Riwayat Perubahan Kalender --}}
        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-200 px-6 py-4">
                <h2 class="text-base font-bold text-slate-900">Riwayat Perubahan Kalender (Audit Log)</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full divide-y divide-slate-200 text-xs">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="px-6 py-3 text-left font-bold uppercase text-slate-500">Waktu</th>
                            <th class="px-6 py-3 text-left font-bold uppercase text-slate-500">Pengubah</th>
                            <th class="px-6 py-3 text-left font-bold uppercase text-slate-500">Aksi</th>
                            <th class="px-6 py-3 text-left font-bold uppercase text-slate-500">Detail Perubahan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($auditLogs as $log)
                            <tr>
                                <td class="whitespace-nowrap px-6 py-3 text-slate-600">{{ $log->created_at?->format('d M Y H:i') }}</td>
                                <td class="px-6 py-3 font-semibold text-slate-800">{{ $log->user?->name ?? 'Sistem' }}</td>
                                <td class="px-6 py-3"><span class="rounded bg-slate-100 px-2 py-0.5 font-mono text-[11px]">{{ $log->action }}</span></td>
                                <td class="px-6 py-3 text-slate-600">
                                    <span class="block max-w-xl truncate" title="{{ json_encode($log->new_values) }}">{{ json_encode($log->new_values) }}</span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-6 py-6 text-center text-slate-500">Belum ada riwayat perubahan kalender.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
