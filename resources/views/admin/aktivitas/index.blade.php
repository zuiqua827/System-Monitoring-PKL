@php
    /**
     * @var \Illuminate\Contracts\Pagination\LengthAwarePaginator $aktivitasList
     */
@endphp

@extends('layouts.app')

@section('title', 'Aktivitas Harian PKL')

@section('content')
<div
    x-data="{
        rejectModal: {
            open: false,
            actionUrl: '',
            judul: '',
            catatan: ''
        },
        openRejectModal(url, judul) {
            this.rejectModal.actionUrl = url;
            this.rejectModal.judul = judul || '-';
            this.rejectModal.catatan = '';
            this.rejectModal.open = true;
        },
        closeRejectModal() {
            this.rejectModal.open = false;
        }
    }"
    class="px-4 py-4 sm:px-6 sm:py-8 lg:px-8"
>
    <div class="mx-auto max-w-7xl space-y-6">

        {{-- Header & Tombol Tambah --}}
        <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-blue-600">Monitoring</p>
                <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Aktivitas Harian PKL</h1>
                <p class="mt-2 text-sm text-slate-500">Kelola dan verifikasi aktivitas harian PKL siswa</p>
            </div>
            @can('create', App\Models\Aktivitas::class)
                <a href="{{ route('admin.aktivitas.create') }}" class="inline-flex items-center justify-center gap-2 rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                    </svg>
                    Tambah Aktivitas
                </a>
            @endcan
        </div>

        {{-- Search & Filters --}}
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card-sm">
            <form method="GET" action="{{ route('admin.aktivitas.index') }}" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center ps-3.5 text-slate-400">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </span>
                    <input type="text" name="search" placeholder="Cari siswa, judul..." value="{{ request('search') }}"
                           class="block w-full rounded-xl border border-slate-200 bg-white py-2.5 ps-10 pe-4 text-sm text-slate-900 shadow-sm placeholder-slate-400 transition focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                </div>
                <div>
                    <input type="date" name="tanggal" value="{{ request('tanggal') }}"
                           class="block w-full rounded-xl border border-slate-200 bg-white py-2.5 px-4 text-sm text-slate-900 shadow-sm transition focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                </div>
                <div>
                    <select name="status" class="block w-full rounded-xl border border-slate-200 bg-white py-2.5 px-4 text-sm text-slate-900 shadow-sm transition focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                        <option value="">Semua Status</option>
                        @foreach(App\Enums\AktivitasStatus::cases() as $s)
                            <option value="{{ $s->value }}" {{ request('status') === $s->value ? 'selected' : '' }}>{{ $s->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <select name="periode_id" class="block w-full rounded-xl border border-slate-200 bg-white py-2.5 px-4 text-sm text-slate-900 shadow-sm transition focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                        <option value="">Semua Periode</option>
                        @foreach(\App\Models\PeriodePKL::withTrashed()->orderBy('created_at','desc')->get() as $p)
                            <option value="{{ $p->id }}" {{ (string) request('periode_id') === (string) $p->id ? 'selected' : '' }}>{{ $p->nama }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex items-center gap-2">
                    <button type="submit" class="inline-flex items-center rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700">Filter</button>
                    @if(request()->anyFilled(['search','tanggal','status','periode_id']))
                        <a href="{{ route('admin.aktivitas.index') }}" class="inline-flex items-center rounded-xl border border-slate-200 bg-white px-5 py-2.5 text-sm font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50">Reset</a>
                    @endif
                </div>
            </form>
        </div>

        {{-- Table --}}
        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card-sm">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[860px] divide-y divide-slate-200">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="w-14 px-4 py-3.5 text-left text-xs font-bold uppercase tracking-wide text-slate-500">No</th>
                            <th class="px-4 py-3.5 text-left text-xs font-bold uppercase tracking-wide text-slate-500">Siswa</th>
                            <th class="px-4 py-3.5 text-left text-xs font-bold uppercase tracking-wide text-slate-500">Tanggal</th>
                            <th class="px-4 py-3.5 text-left text-xs font-bold uppercase tracking-wide text-slate-500">Judul</th>
                            <th class="px-4 py-3.5 text-left text-xs font-bold uppercase tracking-wide text-slate-500">DUDI / Guru</th>
                            <th class="px-4 py-3.5 text-left text-xs font-bold uppercase tracking-wide text-slate-500">
                                <a href="{{ route('admin.aktivitas.index', array_merge(request()->query(), ['sort' => 'status', 'direction' => request('sort') === 'status' && request('direction') === 'asc' ? 'desc' : 'asc'])) }}" class="inline-flex items-center gap-1 hover:text-slate-700">
                                    Status
                                    <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 9l4-4 4 4m0 6l-4 4-4-4" /></svg>
                                </a>
                            </th>
                            <th class="px-4 py-3.5 text-center text-xs font-bold uppercase tracking-wide text-slate-500">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($aktivitasList as $index => $aktivitas)
                            @php
                                $siswa = $aktivitas->penempatanPKL?->siswa;
                                $dudi = $aktivitas->penempatanPKL?->dudi;
                                $guru = $aktivitas->penempatanPKL?->guru;
                                $rawStatus = (string) ($aktivitas->status ?? '');
                                $statusClasses = [
                                    'draft' => 'bg-slate-100 text-slate-700',
                                    'menunggu_validasi' => 'bg-amber-100 text-amber-800',
                                    'disetujui' => 'bg-emerald-100 text-emerald-800',
                                    'ditolak' => 'bg-red-100 text-red-800',
                                ];
                                $statusClass = $statusClasses[$rawStatus] ?? 'bg-slate-100 text-slate-700';
                                $statusLabel = App\Enums\AktivitasStatus::tryFrom($rawStatus)?->label() ?? ($rawStatus !== '' ? $rawStatus : '-');
                            @endphp
                            <tr class="transition hover:bg-slate-50">
                                <td class="px-4 py-3.5 text-sm text-slate-500">{{ ($aktivitasList->firstItem() ?? 0) + $index }}</td>
                                <td class="px-4 py-3.5 text-sm font-medium text-slate-900">
                                    <div>{{ $siswa?->nama ?? '-' }}</div>
                                    @if($siswa?->nis)
                                        <div class="text-xs text-slate-400">NIS: {{ $siswa->nis }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 text-sm text-slate-600">{{ $aktivitas->tanggal?->format('d/m/Y') ?? '-' }}</td>
                                <td class="px-4 py-3.5 text-sm text-slate-600">
                                    <span class="block max-w-[220px] truncate font-medium text-slate-800" title="{{ $aktivitas->judul ?? '-' }}">{{ $aktivitas->judul ?? '-' }}</span>
                                </td>
                                <td class="px-4 py-3.5 text-sm text-slate-600">
                                    <div class="font-medium text-slate-700">{{ $dudi?->nama_perusahaan ?? '-' }}</div>
                                    <div class="text-xs text-slate-400">Guru: {{ $guru?->nama ?? '-' }}</div>
                                </td>
                                <td class="px-4 py-3.5">
                                    <div class="flex flex-wrap items-center gap-1">
                                        <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-bold {{ $statusClass }}">
                                            {{ $statusLabel }}
                                        </span>
                                        @if($aktivitas->trashed())
                                            <span class="inline-flex items-center rounded-full bg-red-100 px-2.5 py-1 text-xs font-bold text-red-800">Dihapus</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    <div class="flex items-center justify-center gap-1.5" x-data="{ open: false }">
                                        @can('view', $aktivitas)
                                            <a href="{{ route('admin.aktivitas.show', $aktivitas->id) }}" class="inline-flex items-center rounded-lg bg-blue-50 px-2.5 py-1.5 text-xs font-semibold text-blue-700 transition hover:bg-blue-100">Detail</a>
                                        @endcan

                                        <div class="relative">
                                            <button type="button"
                                                    @click="open = !open"
                                                    @click.outside="open = false"
                                                    class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50">
                                                Aksi
                                                <svg class="h-3.5 w-3.5 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                                                </svg>
                                            </button>

                                            <div x-show="open"
                                                 x-cloak
                                                 x-transition
                                                 class="absolute right-0 z-20 mt-1.5 w-40 rounded-xl border border-slate-200 bg-white py-1.5 text-left shadow-lg">
                                                @unless($aktivitas->trashed())
                                                    @can('update', $aktivitas)
                                                        @if($rawStatus === 'menunggu_validasi')
                                                            <form method="POST" action="{{ route('admin.aktivitas.verify', $aktivitas->id) }}"
                                                                  data-confirm="Setujui aktivitas harian ini?"
                                                                  data-confirm-title="Setujui Aktivitas"
                                                                  data-confirm-type="success"
                                                                  data-confirm-btn="Ya, Setujui">
                                                                @csrf
                                                                @method('PATCH')
                                                                <input type="hidden" name="status" value="disetujui">
                                                                <button type="submit" class="block w-full px-3.5 py-2 text-left text-xs font-semibold text-emerald-700 transition hover:bg-emerald-50">Setujui</button>
                                                            </form>

                                                            <button type="button"
                                                                    @click="open = false; openRejectModal(@js(route('admin.aktivitas.verify', $aktivitas->id)), @js($aktivitas->judul ?? '-'))"
                                                                    class="block w-full px-3.5 py-2 text-left text-xs font-semibold text-rose-700 transition hover:bg-rose-50">
                                                                Tolak
                                                            </button>
                                                        @endif

                                                        <a href="{{ route('admin.aktivitas.edit', $aktivitas->id) }}" class="block px-3.5 py-2 text-xs font-semibold text-amber-700 transition hover:bg-amber-50">Edit</a>
                                                    @endcan

                                                    @can('delete', $aktivitas)
                                                        <form method="POST" action="{{ route('admin.aktivitas.destroy', $aktivitas->id) }}"
                                                              data-confirm="Apakah Anda yakin ingin menghapus data aktivitas ini?"
                                                              data-confirm-title="Hapus Aktivitas"
                                                              data-confirm-type="danger"
                                                              data-confirm-btn="Ya, Hapus">
                                                            @csrf
                                                            @method('DELETE')
                                                            <button type="submit" class="block w-full px-3.5 py-2 text-left text-xs font-semibold text-red-700 transition hover:bg-red-50">Hapus</button>
                                                        </form>
                                                    @endcan
                                                @else
                                                    @can('restore', $aktivitas)
                                                        <form method="POST" action="{{ route('admin.aktivitas.restore', $aktivitas->id) }}"
                                                              data-confirm="Pulihkan data aktivitas harian ini?"
                                                              data-confirm-title="Pulihkan Aktivitas"
                                                              data-confirm-type="info"
                                                              data-confirm-btn="Ya, Pulihkan">
                                                            @csrf
                                                            <button type="submit" class="block w-full px-3.5 py-2 text-left text-xs font-semibold text-emerald-700 transition hover:bg-emerald-50">Restore</button>
                                                        </form>
                                                    @endcan

                                                    @can('forceDelete', $aktivitas)
                                                        <form method="POST" action="{{ route('admin.aktivitas.force-delete', $aktivitas->id) }}"
                                                              data-confirm="Hapus permanen aktivitas ini? Tindakan ini tidak dapat dibatalkan!"
                                                              data-confirm-title="Hapus Permanen Aktivitas"
                                                              data-confirm-type="danger"
                                                              data-confirm-btn="Ya, Hapus Permanen">
                                                            @csrf
                                                            @method('DELETE')
                                                            <button type="submit" class="block w-full px-3.5 py-2 text-left text-xs font-semibold text-red-700 transition hover:bg-red-50">Force Delete</button>
                                                        </form>
                                                    @endcan
                                                @endunless
                                            </div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7">
                                    <div class="flex flex-col items-center justify-center gap-3 px-6 py-14 text-center">
                                        <div class="flex h-14 w-14 items-center justify-center rounded-2xl bg-slate-100 text-slate-400">
                                            <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 6h9M8 12h9M8 18h5M5 6h.01M5 12h.01M5 18h.01" />
                                            </svg>
                                        </div>
                                        <p class="text-sm font-semibold text-slate-700">
                                            @if(request('search'))
                                                Tidak ada hasil untuk pencarian "{{ request('search') }}"
                                            @else
                                                Belum ada data aktivitas harian.
                                            @endif
                                        </p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($aktivitasList->hasPages())
                <div class="border-t border-slate-200 px-5 py-4">
                    {{ $aktivitasList->appends(request()->query())->links() }}
                </div>
            @endif
        </div>
    </div>

    {{-- Modal Tolak Aktivitas --}}
    <div
        x-show="rejectModal.open"
        x-cloak
        class="fixed inset-0 z-[9995] flex items-center justify-center overflow-y-auto p-4 sm:p-6"
        role="dialog"
        aria-modal="true"
    >
        <div
            x-show="rejectModal.open"
            x-transition.opacity
            @click="closeRejectModal()"
            class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm"
        ></div>

        <div
            x-show="rejectModal.open"
            x-transition
            class="relative z-10 w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-2xl"
        >
            <h3 class="text-lg font-bold text-slate-900">Tolak Aktivitas Harian</h3>
            <p class="mt-1 text-sm text-slate-500">
                Aktivitas: <span class="font-semibold text-slate-700" x-text="rejectModal.judul"></span>
            </p>

            <form method="POST" :action="rejectModal.actionUrl" class="mt-4 space-y-4">
                @csrf
                @method('PATCH')
                <input type="hidden" name="status" value="ditolak">

                <div>
                    <label for="reject_catatan" class="block text-sm font-semibold text-slate-700">Alasan Penolakan / Catatan</label>
                    <textarea id="reject_catatan" name="catatan" rows="3" x-model="rejectModal.catatan"
                              placeholder="Tuliskan alasan penolakan agar siswa dapat memperbaiki..."
                              class="mt-1.5 block w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm text-slate-900 shadow-sm placeholder-slate-400 focus:border-rose-500 focus:outline-none focus:ring-2 focus:ring-rose-200"></textarea>
                </div>

                <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <button type="button" @click="closeRejectModal()" class="inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                        Batal
                    </button>
                    <button type="submit" class="inline-flex items-center justify-center rounded-xl bg-rose-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-rose-700">
                        Tolak Aktivitas
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
