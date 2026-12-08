@extends('layouts.app')

@section('title', 'Detail Siswa PKL')

@section('content')
<div class="px-4 py-4 sm:px-6 sm:py-8 lg:px-8">
    <div class="mx-auto max-w-7xl space-y-6">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-blue-600">Data Siswa PKL</p>
                <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Detail Siswa: {{ $penempatan->siswa?->nama }}</h1>
            </div>
            <a href="{{ route('dudi.siswa.index') }}" class="inline-flex items-center justify-center gap-2 rounded-xl bg-white px-5 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>
                Kembali
            </a>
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

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="lg:col-span-2 space-y-6">
                <div class="rounded-2xl border border-slate-200 bg-white shadow-card-sm overflow-hidden">
                    <div class="border-b border-slate-100 bg-slate-50/50 px-6 py-5">
                        <h3 class="text-base font-bold text-slate-900">Informasi Siswa</h3>
                    </div>
                    <div class="px-6 py-5">
                        <dl class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                            <div>
                                <dt class="text-sm font-medium text-slate-500">Nama Lengkap</dt>
                                <dd class="mt-1 text-sm font-semibold text-slate-900">{{ $penempatan->siswa?->nama }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-slate-500">NIS / NISN</dt>
                                <dd class="mt-1 text-sm text-slate-900">{{ $penempatan->siswa?->nis }} / {{ $penempatan->siswa?->nisn }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-slate-500">Kelas</dt>
                                <dd class="mt-1 text-sm text-slate-900">{{ $penempatan->siswa?->kelas?->nama }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-slate-500">Jurusan</dt>
                                <dd class="mt-1 text-sm text-slate-900">{{ $penempatan->siswa?->kelas?->jurusan?->nama }}</dd>
                            </div>
                            <div class="sm:col-span-2">
                                <dt class="text-sm font-medium text-slate-500">Alamat Siswa</dt>
                                <dd class="mt-1 text-sm text-slate-900">{{ $penempatan->siswa?->alamat ?? '-' }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-slate-500">Telepon Siswa</dt>
                                <dd class="mt-1 text-sm text-slate-900">{{ $penempatan->siswa?->no_telepon ?: '-' }}</dd>
                            </div>
                        </dl>
                    </div>
                </div>

                <div class="rounded-2xl border border-slate-200 bg-white shadow-card-sm overflow-hidden">
                    <div class="border-b border-slate-100 bg-slate-50/50 px-6 py-5">
                        <h3 class="text-base font-bold text-slate-900">Informasi Pembimbing Sekolah</h3>
                    </div>
                    <div class="px-6 py-5">
                        <dl class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                            <div>
                                <dt class="text-sm font-medium text-slate-500">Nama Guru</dt>
                                <dd class="mt-1 text-sm font-semibold text-slate-900">{{ $penempatan->guru?->nama }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-slate-500">NIP</dt>
                                <dd class="mt-1 text-sm text-slate-900">{{ $penempatan->guru?->nip ?? '-' }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-slate-500">Telepon Guru</dt>
                                <dd class="mt-1 text-sm text-slate-900">{{ $penempatan->guru?->no_hp ?: '-' }}</dd>
                            </div>
                        </dl>
                    </div>
                </div>
            </div>

            <div class="space-y-6">
                <div class="rounded-2xl border border-slate-200 bg-white shadow-card-sm overflow-hidden">
                    <div class="border-b border-slate-100 bg-slate-50/50 px-6 py-5">
                        <h3 class="text-base font-bold text-slate-900">Penempatan PKL</h3>
                    </div>
                    <div class="px-6 py-5">
                        <dl class="space-y-6">
                            <div>
                                <dt class="text-sm font-medium text-slate-500">Periode</dt>
                                <dd class="mt-1 text-sm font-semibold text-slate-900">{{ $penempatan->periodePKL?->nama }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-slate-500">Tanggal Pelaksanaan</dt>
                                <dd class="mt-1 text-sm text-slate-900">
                                    @php
                                        $tglMulai = $penempatan->tanggal_mulai ?? $penempatan->periodePKL?->tanggal_mulai;
                                        $tglSelesai = $penempatan->tanggal_selesai ?? $penempatan->periodePKL?->tanggal_selesai;
                                    @endphp
                                    {{ $tglMulai ? \Carbon\Carbon::parse($tglMulai)->format('d M Y') : '-' }} -
                                    {{ $tglSelesai ? \Carbon\Carbon::parse($tglSelesai)->format('d M Y') : '-' }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-slate-500">Status</dt>
                                <dd class="mt-1">
                                    @if($penempatan->status === 'aktif')
                                        <span class="inline-flex items-center rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-bold text-emerald-800">Aktif</span>
                                    @elseif($penempatan->status === 'selesai')
                                        <span class="inline-flex items-center rounded-full bg-blue-100 px-2.5 py-1 text-xs font-bold text-blue-800">Selesai</span>
                                    @else
                                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-1 text-xs font-bold text-slate-800">{{ ucfirst($penempatan->status) }}</span>
                                    @endif
                                </dd>
                            </div>
                        </dl>
                    </div>
                </div>

                @if($penempatan->dudi?->is_shift)
                <div class="rounded-2xl border border-slate-200 bg-white shadow-card-sm overflow-hidden">
                    <div class="border-b border-slate-100 bg-slate-50/50 px-6 py-5">
                        <h3 class="text-base font-bold text-slate-900">Jadwal Shift Siswa</h3>
                    </div>
                    <form action="{{ route('dudi.siswa.shift.update', $penempatan->id) }}" method="POST" class="px-6 py-5 space-y-4">
                        @csrf
                        @method('PUT')
                        <div>
                            <label for="shift_id" class="block text-sm font-medium text-slate-700">Pilih Shift Kerja</label>
                            <select name="shift_id" id="shift_id" class="mt-1.5 block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">-- Jadwal Reguler DUDI --</option>
                                @foreach($penempatan->dudi->activeShifts as $shift)
                                    <option value="{{ $shift->id }}" @selected((int) old('shift_id', $penempatan->shift_id) === $shift->id)>
                                        {{ $shift->nama_shift }} ({{ substr((string) $shift->jam_masuk, 0, 5) }} - {{ substr((string) $shift->jam_pulang, 0, 5) }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <button type="submit" class="inline-flex w-full items-center justify-center rounded-xl bg-blue-600 px-4 py-2 text-xs font-bold text-white shadow-sm transition hover:bg-blue-700">
                            Simpan Shift Siswa
                        </button>
                    </form>
                </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
