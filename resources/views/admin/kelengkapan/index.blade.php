@extends('layouts.app')

@section('title', 'Kelengkapan Data Master PKL')

@section('content')
<div class="px-4 py-4 sm:px-6 sm:py-8 lg:px-8">
    <div class="mx-auto max-w-7xl space-y-6">
        @if (session('success'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm font-medium text-emerald-800 shadow-sm">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="rounded-xl border border-red-200 bg-red-50 px-5 py-4 text-sm font-medium text-red-800 shadow-sm">{{ session('error') }}</div>
        @endif

        <div>
            <p class="text-xs font-bold uppercase tracking-[0.18em] text-blue-600">Operasional Admin</p>
            <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Kelengkapan Data &amp; Import Massal</h1>
            <p class="mt-2 text-sm text-slate-500">Pantau kesiapan data siswa, akun DUDI, koordinat GPS, serta import massal CSV/Excel.</p>
        </div>

        {{-- Ringkasan --}}
        <div class="grid gap-4 sm:grid-cols-3">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card-sm">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Siswa Tanpa Penempatan Aktif</p>
                <p class="mt-2 text-3xl font-bold text-slate-900">{{ $siswaTanpaPenempatan->count() }}</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card-sm">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">DUDI Tanpa Akun</p>
                <p class="mt-2 text-3xl font-bold text-slate-900">{{ $dudiTanpaAkun->count() }}</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card-sm">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">DUDI Tanpa Koordinat GPS</p>
                <p class="mt-2 text-3xl font-bold text-slate-900">{{ $dudiTanpaKoordinat->count() }}</p>
            </div>
        </div>

        {{-- Form Import Massal --}}
        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-card-sm space-y-4">
            <h2 class="text-base font-bold text-slate-900">Import Massal (Excel / CSV)</h2>
            <form method="POST" action="{{ route('admin.kelengkapan.import') }}" enctype="multipart/form-data" class="grid gap-4 sm:grid-cols-3 sm:items-end">
                @csrf
                <div>
                    <label for="type" class="block text-sm font-medium text-slate-700">Jenis Data</label>
                    <select name="type" id="type" class="mt-1 block w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" required>
                        <option value="siswa">Siswa + Kelas</option>
                        <option value="dudi">DUDI + Akun + Koordinat</option>
                        <option value="penempatan">Penempatan PKL Aktif</option>
                    </select>
                </div>
                <div>
                    <label for="file" class="block text-sm font-medium text-slate-700">File (.xlsx / .csv)</label>
                    <input type="file" name="file" id="file" accept=".xlsx,.csv,.txt" class="mt-1 block w-full text-sm text-slate-600" required>
                </div>
                <div>
                    <button type="submit" class="w-full rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-blue-700">
                        Import Sekarang
                    </button>
                </div>
            </form>

            @if(session('import_failures') && count(session('import_failures')) > 0)
                <div class="rounded-xl border border-amber-200 bg-amber-50 p-4">
                    <p class="text-sm font-semibold text-amber-800">Baris Gagal:</p>
                    <ul class="mt-2 list-disc list-inside text-xs text-amber-700 space-y-1">
                        @foreach(session('import_failures') as $fail)
                            <li>Baris {{ $fail['row'] }}: {{ implode('; ', $fail['errors']) }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>

        {{-- Tabel Siswa Tanpa Penempatan Aktif --}}
        <div class="rounded-2xl border border-slate-200 bg-white shadow-card-sm overflow-hidden">
            <div class="border-b border-slate-100 px-6 py-4">
                <h3 class="text-base font-bold text-slate-900">Siswa Tanpa Penempatan Aktif</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="px-4 py-3 text-left font-semibold text-slate-600">NIS</th>
                            <th class="px-4 py-3 text-left font-semibold text-slate-600">Nama</th>
                            <th class="px-4 py-3 text-left font-semibold text-slate-600">Kelas</th>
                            <th class="px-4 py-3 text-left font-semibold text-slate-600">Jurusan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($siswaTanpaPenempatan as $s)
                            <tr>
                                <td class="px-4 py-3">{{ $s->nis }}</td>
                                <td class="px-4 py-3 font-medium text-slate-900">{{ $s->nama }}</td>
                                <td class="px-4 py-3">{{ $s->kelas?->nama ?? '-' }}</td>
                                <td class="px-4 py-3">{{ $s->kelas?->jurusan?->kode ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-6 text-center text-slate-500">Semua siswa sudah memiliki penempatan PKL aktif.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Tabel DUDI Tanpa Akun / Koordinat --}}
        <div class="grid gap-6 lg:grid-cols-2">
            <div class="rounded-2xl border border-slate-200 bg-white shadow-card-sm overflow-hidden">
                <div class="border-b border-slate-100 px-6 py-4">
                    <h3 class="text-base font-bold text-slate-900">DUDI Tanpa Akun</h3>
                </div>
                <div class="p-4">
                    @forelse($dudiTanpaAkun as $d)
                        <div class="py-2 border-b border-slate-100 last:border-0 text-sm">{{ $d->nama_perusahaan }}</div>
                    @empty
                        <p class="text-sm text-slate-500">Semua DUDI memiliki akun user.</p>
                    @endforelse
                </div>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white shadow-card-sm overflow-hidden">
                <div class="border-b border-slate-100 px-6 py-4">
                    <h3 class="text-base font-bold text-slate-900">DUDI Tanpa Koordinat GPS</h3>
                </div>
                <div class="p-4">
                    @forelse($dudiTanpaKoordinat as $d)
                        <div class="py-2 border-b border-slate-100 last:border-0 text-sm">{{ $d->nama_perusahaan }}</div>
                    @empty
                        <p class="text-sm text-slate-500">Semua DUDI sudah memiliki koordinat GPS.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
