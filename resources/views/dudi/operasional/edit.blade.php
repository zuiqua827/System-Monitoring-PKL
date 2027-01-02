@extends('layouts.app', ['__pageTitle' => 'Pengaturan Operasional'])

@section('content')
<div class="px-4 py-4 sm:px-6 sm:py-8 lg:px-8">
<div class="mx-auto max-w-7xl space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">Pengaturan Operasional</h1>
            <p class="mt-1 text-sm text-slate-500">Atur jadwal operasional perusahaan sebagai acuan sistem presensi siswa PKL.</p>
        </div>
        @if(!($hasScheduleConfigured ?? true))
            <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-800">
                Jadwal Belum Diatur
            </span>
        @endif
    </div>

    @if(session('success'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
            {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800">
            {{ session('error') }}
        </div>
    @endif

    @if($errors->any())
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800">
            <ul class="list-disc pl-5 space-y-1">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
        <form action="{{ route('dudi.operasional.update') }}" method="POST">
            @csrf
            @method('PUT')
            
            <div class="p-6">
                <h2 class="text-lg font-bold text-slate-900">Jam Operasional</h2>
                <div class="mt-4 grid grid-cols-1 gap-6 sm:grid-cols-2">
                    
                    {{-- Jam Masuk --}}
                    <div>
                        <label for="jam_masuk" class="block text-sm font-semibold text-slate-700">Jam Masuk</label>
                        <input type="time" name="jam_masuk" id="jam_masuk" value="{{ old('jam_masuk', $jamMasuk) }}" required class="mt-2 block w-full rounded-xl border-slate-300 py-2.5 text-sm shadow-sm transition focus:border-blue-500 focus:ring-blue-500 @error('jam_masuk') border-red-300 focus:border-red-500 focus:ring-red-500 @enderror">
                        @error('jam_masuk')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Batas Terlambat --}}
                    <div>
                        <label for="batas_terlambat" class="block text-sm font-semibold text-slate-700">Batas Terlambat</label>
                        <input type="time" name="batas_terlambat" id="batas_terlambat" value="{{ old('batas_terlambat', $batasTerlambat) }}" required class="mt-2 block w-full rounded-xl border-slate-300 py-2.5 text-sm shadow-sm transition focus:border-blue-500 focus:ring-blue-500 @error('batas_terlambat') border-red-300 focus:border-red-500 focus:ring-red-500 @enderror">
                        @error('batas_terlambat')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Batas Sangat Terlambat --}}
                    <div>
                        <label for="batas_sangat_terlambat" class="block text-sm font-semibold text-slate-700">Batas Sangat Terlambat</label>
                        <input type="time" name="batas_sangat_terlambat" id="batas_sangat_terlambat" value="{{ old('batas_sangat_terlambat', $batasSangatTerlambat) }}" required class="mt-2 block w-full rounded-xl border-slate-300 py-2.5 text-sm shadow-sm transition focus:border-blue-500 focus:ring-blue-500 @error('batas_sangat_terlambat') border-red-300 focus:border-red-500 focus:ring-red-500 @enderror">
                        @error('batas_sangat_terlambat')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Jam Pulang --}}
                    <div>
                        <label for="jam_pulang" class="block text-sm font-semibold text-slate-700">Jam Pulang</label>
                        <input type="time" name="jam_pulang" id="jam_pulang" value="{{ old('jam_pulang', $jamPulang) }}" required class="mt-2 block w-full rounded-xl border-slate-300 py-2.5 text-sm shadow-sm transition focus:border-blue-500 focus:ring-blue-500 @error('jam_pulang') border-red-300 focus:border-red-500 focus:ring-red-500 @enderror">
                        @error('jam_pulang')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                </div>

                <hr class="my-8 border-slate-200">

                <h2 class="text-lg font-bold text-slate-900">Hari Operasional</h2>
                <div class="mt-4">
                    @php
                        $days = ['senin', 'selasa', 'rabu', 'kamis', 'jumat', 'sabtu', 'minggu'];
                        $oldHari = old('hari_operasional', $hariOperasional);
                    @endphp
                    <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap">
                        @foreach ($days as $day)
                            <label class="flex items-center gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 cursor-pointer transition hover:bg-slate-100">
                                <input type="checkbox" name="hari_operasional[]" value="{{ $day }}" class="h-5 w-5 rounded border-slate-300 text-blue-600 focus:ring-blue-600" @checked(in_array($day, $oldHari))>
                                <span class="text-sm font-semibold text-slate-700 capitalize">{{ $day }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('hari_operasional')
                        <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <hr class="my-8 border-slate-200">

                @include('dudi.operasional._daily-hours-table', ['dailySchedules' => $dailySchedules])

                <div class="mt-6">
                    <label for="alasan_perubahan" class="block text-sm font-semibold text-slate-700">Alasan Perubahan Jadwal (Opsional)</label>
                    <input type="text" name="alasan_perubahan" id="alasan_perubahan" value="{{ old('alasan_perubahan') }}"
                           placeholder="Contoh: Penyesuaian jam kerja bulan Januari / Sabtu masuk setengah hari"
                           class="mt-1.5 block w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                </div>
            </div>
            
            <div class="flex justify-end gap-3 rounded-b-2xl bg-slate-50 px-6 py-4">
                <button type="submit" class="inline-flex items-center justify-center rounded-xl bg-blue-600 px-6 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2">
                    Simpan Pengaturan
                </button>
            </div>
        </form>
    </div>

    {{-- Sistem Jadwal Shift (SRS FR-05) --}}
    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-col gap-4 border-b border-slate-200 px-6 py-5 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-lg font-bold text-slate-900">Sistem Jadwal Shift</h2>
                <p class="mt-1 text-sm text-slate-500">Aktifkan jika perusahaan menerapkan pembagian shift kerja (mis. Shift Pagi, Siang, Malam / Overnight).</p>
            </div>
            <form action="{{ route('dudi.shifts.toggle') }}" method="POST" class="shrink-0">
                @csrf
                @method('PUT')
                <input type="hidden" name="is_shift" value="{{ $dudi->is_shift ? '0' : '1' }}">
                <button type="submit" class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-sm font-semibold shadow-sm transition {{ $dudi->is_shift ? 'bg-emerald-100 text-emerald-800 hover:bg-emerald-200' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}">
                    <span class="h-2.5 w-2.5 rounded-full {{ $dudi->is_shift ? 'bg-emerald-600' : 'bg-slate-400' }}"></span>
                    {{ $dudi->is_shift ? 'Sistem Shift: Aktif (Klik untuk Nonaktifkan)' : 'Sistem Shift: Nonaktif (Klik untuk Aktifkan)' }}
                </button>
            </form>
        </div>

        <div class="p-6 space-y-6">
            {{-- Form Tambah Shift --}}
            <form action="{{ route('dudi.shifts.store') }}" method="POST" class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                @csrf
                <h3 class="text-sm font-bold text-slate-800">Tambah Jadwal Shift Baru</h3>
                @php
                    $isShiftOld = old('_shift_form') !== null;
                @endphp
                <input type="hidden" name="_shift_form" value="1">
                <div class="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
                    <div class="lg:col-span-2">
                        <label for="nama_shift" class="block text-xs font-semibold text-slate-600">Nama Shift</label>
                        <input type="text" name="nama_shift" id="nama_shift" value="{{ $isShiftOld ? old('nama_shift') : '' }}" required placeholder="Contoh: Shift Pagi / Shift Malam" class="mt-1 block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                        @if($isShiftOld)
                            @error('nama_shift')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        @endif
                    </div>
                    <div>
                        <label for="shift_jam_masuk" class="block text-xs font-semibold text-slate-600">Jam Masuk</label>
                        <input type="time" name="jam_masuk" id="shift_jam_masuk" required value="{{ $isShiftOld ? old('jam_masuk', '08:00') : '08:00' }}" class="mt-1 block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                        @if($isShiftOld)
                            @error('jam_masuk')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        @endif
                    </div>
                    <div>
                        <label for="shift_jam_pulang" class="block text-xs font-semibold text-slate-600">Jam Pulang</label>
                        <input type="time" name="jam_pulang" id="shift_jam_pulang" required value="{{ $isShiftOld ? old('jam_pulang', '16:00') : '16:00' }}" class="mt-1 block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                        @if($isShiftOld)
                            @error('jam_pulang')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        @endif
                    </div>
                    <div>
                        <label for="toleransi_menit" class="block text-xs font-semibold text-slate-600">Toleransi (Menit)</label>
                        <input type="number" name="toleransi_menit" id="toleransi_menit" min="0" max="180" value="{{ $isShiftOld ? old('toleransi_menit', 15) : 15 }}" class="mt-1 block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                        @if($isShiftOld)
                            @error('toleransi_menit')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        @endif
                    </div>
                </div>
                <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
                    <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-700 cursor-pointer">
                        <input type="checkbox" name="is_overnight" value="1" @checked($isShiftOld && old('is_overnight')) class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                        Shift melewati tengah malam (Overnight, mis. 22:00 – 06:00)
                    </label>
                    <button type="submit" class="inline-flex items-center rounded-xl bg-blue-600 px-4 py-2 text-xs font-bold text-white shadow-sm transition hover:bg-blue-700">
                        + Tambah Shift
                    </button>
                </div>
            </form>

            {{-- Daftar Shift --}}
            @if($shifts->isEmpty())
                <p class="text-sm text-slate-500 italic">Belum ada jadwal shift terdaftar. DUDI menggunakan jam operasional reguler di atas.</p>
            @else
                <div class="overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-bold uppercase text-slate-500">Nama Shift</th>
                                <th class="px-4 py-3 text-left text-xs font-bold uppercase text-slate-500">Jam Masuk</th>
                                <th class="px-4 py-3 text-left text-xs font-bold uppercase text-slate-500">Jam Pulang</th>
                                <th class="px-4 py-3 text-left text-xs font-bold uppercase text-slate-500">Toleransi</th>
                                <th class="px-4 py-3 text-left text-xs font-bold uppercase text-slate-500">Sifat</th>
                                <th class="px-4 py-3 text-right text-xs font-bold uppercase text-slate-500">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            @foreach($shifts as $shift)
                                <tr>
                                    <td class="px-4 py-3 font-semibold text-slate-900">{{ $shift->nama_shift }}</td>
                                    <td class="px-4 py-3 font-mono text-slate-700">{{ substr((string) $shift->jam_masuk, 0, 5) }}</td>
                                    <td class="px-4 py-3 font-mono text-slate-700">{{ substr((string) $shift->jam_pulang, 0, 5) }}</td>
                                    <td class="px-4 py-3 text-slate-600">{{ $shift->toleransi_menit }} menit</td>
                                    <td class="px-4 py-3">
                                        @if($shift->is_overnight)
                                            <span class="inline-flex items-center rounded-full bg-indigo-100 px-2.5 py-0.5 text-xs font-semibold text-indigo-800">Overnight</span>
                                        @else
                                            <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700">Normal</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <form action="{{ route('dudi.shifts.destroy', $shift->id) }}" method="POST" class="inline" data-confirm="Hapus jadwal shift ini?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="inline-flex items-center rounded-lg bg-red-50 px-2.5 py-1 text-xs font-semibold text-red-700 hover:bg-red-100">Hapus</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</div>
</div>
@endsection
