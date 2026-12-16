@extends('layouts.app')

@section('title', 'Validasi Massal & Rekap Mingguan Aktivitas')

@section('content')
<div class="px-4 py-4 sm:px-6 sm:py-8 lg:px-8">
    <div class="mx-auto max-w-7xl space-y-6">
        @if (session('success'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm font-medium text-emerald-800 shadow-sm">{{ session('success') }}</div>
        @endif
        @if (session('info'))
            <div class="rounded-xl border border-blue-200 bg-blue-50 px-5 py-4 text-sm font-medium text-blue-800 shadow-sm">{{ session('info') }}</div>
        @endif
        @if (session('error'))
            <div class="rounded-xl border border-red-200 bg-red-50 px-5 py-4 text-sm font-medium text-red-800 shadow-sm">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div class="rounded-xl border border-red-200 bg-red-50 px-5 py-4 text-sm font-medium text-red-800 shadow-sm">
                <ul class="list-disc pl-5 space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-blue-600">DUDI</p>
                <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Validasi Massal & Rekap Mingguan</h1>
                <p class="mt-2 text-sm text-slate-500">
                    Periode Minggu: <span class="font-semibold text-slate-800">{{ $weekStart->translatedFormat('d M Y') }} – {{ $weekEnd->translatedFormat('d M Y') }}</span>
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('dudi.aktivitas.weekly', array_filter(['minggu' => $prevWeek, 'siswa_id' => $selectedSiswaId, 'status' => $selectedStatus])) }}"
                   class="inline-flex items-center rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50">
                    ← Minggu Lalu
                </a>
                <a href="{{ route('dudi.aktivitas.weekly', array_filter(['minggu' => $nextWeek, 'siswa_id' => $selectedSiswaId, 'status' => $selectedStatus])) }}"
                   class="inline-flex items-center rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50">
                    Minggu Depan →
                </a>
            </div>
        </div>

        @include('dudi.aktivitas._tabs')

        {{-- Summary Cards --}}
        @php
            $summary = $weeklyData['summary'];
        @endphp
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card-sm">
                <p class="text-xs font-semibold uppercase text-slate-500">Siswa Aktif Minggu Ini</p>
                <p class="mt-1 text-2xl font-bold text-slate-900">{{ $summary['total_siswa'] }}</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card-sm">
                <p class="text-xs font-semibold uppercase text-slate-500">Total Aktivitas</p>
                <p class="mt-1 text-2xl font-bold text-slate-900">{{ $summary['total'] }}</p>
            </div>
            <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 shadow-card-sm">
                <p class="text-xs font-semibold uppercase text-amber-700">Menunggu Validasi</p>
                <p class="mt-1 text-2xl font-bold text-amber-800">{{ $summary['menunggu_validasi'] }}</p>
            </div>
            <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 shadow-card-sm">
                <p class="text-xs font-semibold uppercase text-emerald-700">Disetujui</p>
                <p class="mt-1 text-2xl font-bold text-emerald-800">{{ $summary['disetujui'] }}</p>
            </div>
            <div class="rounded-2xl border border-red-200 bg-red-50 p-4 shadow-card-sm">
                <p class="text-xs font-semibold uppercase text-red-700">Ditolak</p>
                <p class="mt-1 text-2xl font-bold text-red-800">{{ $summary['ditolak'] }}</p>
            </div>
        </div>

        {{-- Filter Mingguan --}}
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card-sm">
            <form method="GET" action="{{ route('dudi.aktivitas.weekly') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 sm:items-end">
                <div>
                    <label for="minggu" class="block text-xs font-semibold text-slate-600">Pilih Minggu</label>
                    <input type="week" id="minggu" name="minggu" value="{{ $weekInput }}"
                           class="mt-1 block w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm text-slate-900 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                </div>
                <div>
                    <label for="siswa_id" class="block text-xs font-semibold text-slate-600">Siswa PKL</label>
                    <select id="siswa_id" name="siswa_id"
                            class="mt-1 block w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm text-slate-900 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                        <option value="">Semua Siswa</option>
                        @foreach($siswaList as $siswaItem)
                            <option value="{{ $siswaItem->id }}" @selected((int) $selectedSiswaId === (int) $siswaItem->id)>
                                {{ $siswaItem->nama }} ({{ $siswaItem->nis }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="status" class="block text-xs font-semibold text-slate-600">Status</label>
                    <select id="status" name="status"
                            class="mt-1 block w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm text-slate-900 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                        <option value="">Semua Status</option>
                        <option value="menunggu_validasi" @selected($selectedStatus === 'menunggu_validasi')>Menunggu Validasi</option>
                        <option value="disetujui" @selected($selectedStatus === 'disetujui')>Disetujui</option>
                        <option value="ditolak" @selected($selectedStatus === 'ditolak')>Ditolak</option>
                    </select>
                </div>
                <div class="flex items-center gap-2">
                    <button type="submit" class="inline-flex flex-1 justify-center items-center rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700">
                        Tampilkan
                    </button>
                    @if(request()->anyFilled(['minggu', 'siswa_id', 'status']))
                        <a href="{{ route('dudi.aktivitas.weekly') }}" class="inline-flex items-center rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50">
                            Reset
                        </a>
                    @endif
                </div>
            </form>
        </div>

        {{-- Tombol Cepat Validasi Semua Kegiatan Minggu Ini --}}
        @if($summary['menunggu_validasi'] > 0)
            <div class="flex flex-col gap-3 rounded-2xl border border-emerald-200 bg-emerald-50/70 p-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="text-sm font-bold text-emerald-900">
                        Ada {{ $summary['menunggu_validasi'] }} kegiatan menunggu validasi pada minggu ini.
                    </p>
                    <p class="text-xs text-emerald-700">
                        Gunakan tombol cepat ini untuk menyetujui seluruh kegiatan minggu ini sekaligus tanpa membuka satu per satu.
                    </p>
                </div>
                <form method="POST"
                      action="{{ route('dudi.aktivitas.bulk-verify-week') }}"
                      data-confirm="Setujui semua {{ $summary['menunggu_validasi'] }} kegiatan yang menunggu validasi pada minggu {{ $weekStart->format('d/m/Y') }} - {{ $weekEnd->format('d/m/Y') }}?"
                      data-confirm-title="Validasi Semua Kegiatan Minggu Ini"
                      data-confirm-type="success"
                      data-confirm-btn="Ya, Setujui Semua">
                    @csrf
                    <input type="hidden" name="week_start" value="{{ $weekStart->toDateString() }}">
                    <input type="hidden" name="week_end" value="{{ $weekEnd->toDateString() }}">
                    <input type="hidden" name="minggu" value="{{ $weekInput }}">
                    @if($selectedSiswaId)
                        <input type="hidden" name="siswa_id" value="{{ $selectedSiswaId }}">
                    @endif
                    <input type="hidden" name="status" value="disetujui">
                    <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-5 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-emerald-700">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                        </svg>
                        Validasi Semua Kegiatan Minggu Ini
                    </button>
                </form>
            </div>
        @endif

        {{-- Form Validasi Massal Terpilih + Daftar Aktivitas Per Siswa --}}
        <form id="weekly-bulk-form" method="POST" action="{{ route('dudi.aktivitas.bulk-verify') }}" class="space-y-6">
            @csrf
            <input type="hidden" name="_redirect" value="weekly">
            <input type="hidden" name="minggu" value="{{ $weekInput }}">
            @if($selectedSiswaId)
                <input type="hidden" name="siswa_id" value="{{ $selectedSiswaId }}">
            @endif
            <input type="hidden" id="weekly-bulk-status" name="status" value="disetujui">

            @if($summary['menunggu_validasi'] > 0)
                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card-sm space-y-3">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <label class="inline-flex items-center gap-2.5 text-sm font-semibold text-slate-700 cursor-pointer">
                            <input type="checkbox" id="weekly-select-all" class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                            Pilih Semua Aktivitas Menunggu Validasi (<span id="weekly-selected-count">0</span> terpilih)
                        </label>
                        <div class="flex flex-wrap items-center gap-2">
                            <button type="submit"
                                    onclick="document.getElementById('weekly-bulk-status').value='disetujui';"
                                    class="inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-4 py-2 text-xs font-bold text-white shadow-sm transition hover:bg-blue-700">
                                Setujui Semua Terpilih
                            </button>
                            <button type="button"
                                    id="weekly-toggle-reject-btn"
                                    class="inline-flex items-center gap-1.5 rounded-xl bg-red-50 px-4 py-2 text-xs font-bold text-red-700 ring-1 ring-inset ring-red-200 transition hover:bg-red-100">
                                Tolak Terpilih
                            </button>
                        </div>
                    </div>

                    <div id="weekly-reject-note-box" class="hidden rounded-xl border border-red-200 bg-red-50/70 p-3 space-y-2">
                        <label for="weekly-reject-note" class="block text-xs font-semibold text-red-800">
                            Catatan Alasan Penolakan (Wajib jika menolak)
                        </label>
                        <div class="flex flex-col gap-2 sm:flex-row">
                            <input type="text"
                                   id="weekly-reject-note"
                                   name="catatan_reviewer"
                                   placeholder="Tuliskan alasan penolakan untuk aktivitas terpilih..."
                                   class="block w-full rounded-lg border border-red-200 bg-white px-3 py-2 text-sm text-slate-900 focus:border-red-500 focus:outline-none focus:ring-1 focus:ring-red-500">
                            <button type="submit"
                                    onclick="document.getElementById('weekly-bulk-status').value='ditolak';"
                                    class="inline-flex shrink-0 items-center justify-center rounded-lg bg-red-600 px-4 py-2 text-xs font-bold text-white transition hover:bg-red-700">
                                Konfirmasi Tolak Terpilih
                            </button>
                        </div>
                    </div>
                </div>
            @endif

            @forelse($weeklyData['grouped_by_student'] as $group)
                @php
                    $siswa = $group['siswa'];
                    $counts = $group['counts'];
                @endphp
                <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card-sm">
                    <div class="flex flex-col gap-2 border-b border-slate-200 bg-slate-50 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h3 class="text-base font-bold text-slate-900">{{ $siswa?->nama ?? '-' }}</h3>
                            <p class="text-xs text-slate-500">
                                NIS: {{ $siswa?->nis ?? '-' }} · {{ $siswa?->kelas?->nama ?? '-' }}
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 text-xs font-semibold">
                            <span class="rounded-full bg-slate-200 px-2.5 py-1 text-slate-700">{{ $counts['total'] }} Kegiatan</span>
                            @if($counts['menunggu_validasi'] > 0)
                                <span class="rounded-full bg-amber-100 px-2.5 py-1 text-amber-800">{{ $counts['menunggu_validasi'] }} Menunggu</span>
                                @if($siswa)
                                    <button type="button"
                                            class="js-approve-student-week inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-2.5 py-1 text-xs font-bold text-white shadow-sm transition hover:bg-emerald-700"
                                            data-siswa-id="{{ $siswa->id }}"
                                            data-siswa-name="{{ $siswa->nama }}"
                                            data-pending-count="{{ $counts['menunggu_validasi'] }}">
                                        ✓ Validasi Siswa Ini
                                    </button>
                                @endif
                            @endif
                            @if($counts['disetujui'] > 0)
                                <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-emerald-800">{{ $counts['disetujui'] }} Disetujui</span>
                            @endif
                            @if($counts['ditolak'] > 0)
                                <span class="rounded-full bg-red-100 px-2.5 py-1 text-red-800">{{ $counts['ditolak'] }} Ditolak</span>
                            @endif
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[780px] divide-y divide-slate-200 text-sm">
                            <thead class="bg-white">
                                <tr>
                                    <th class="w-10 px-4 py-3 text-left"></th>
                                    <th class="px-4 py-3 text-left text-xs font-bold uppercase tracking-wide text-slate-500">Tanggal & Jam</th>
                                    <th class="px-4 py-3 text-left text-xs font-bold uppercase tracking-wide text-slate-500">Foto</th>
                                    <th class="px-4 py-3 text-left text-xs font-bold uppercase tracking-wide text-slate-500">Kegiatan</th>
                                    <th class="px-4 py-3 text-left text-xs font-bold uppercase tracking-wide text-slate-500">Status</th>
                                    <th class="px-4 py-3 text-center text-xs font-bold uppercase tracking-wide text-slate-500">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach($group['items'] as $item)
                                    <tr class="transition hover:bg-slate-50">
                                        <td class="px-4 py-3.5 align-top">
                                            @if($item->status === 'menunggu_validasi')
                                                <input type="checkbox" name="ids[]" value="{{ $item->id }}" class="weekly-aktivitas-checkbox h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                                            @endif
                                        </td>
                                        <td class="px-4 py-3.5 align-top whitespace-nowrap">
                                            <p class="font-semibold text-slate-900">{{ \Carbon\Carbon::parse($item->tanggal)->translatedFormat('D, d M Y') }}</p>
                                            <p class="text-xs text-slate-500">
                                                {{ $item->jam_mulai ? \Carbon\Carbon::parse($item->jam_mulai)->format('H:i') : '-' }} - {{ $item->jam_selesai ? \Carbon\Carbon::parse($item->jam_selesai)->format('H:i') : '-' }}
                                            </p>
                                        </td>
                                        <td class="px-4 py-3.5 align-top">
                                            @if($item->foto_kegiatan)
                                                <button type="button"
                                                        class="js-preview-photo group relative block h-14 w-20 overflow-hidden rounded-lg border border-slate-200 bg-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                        data-photo-url="{{ \Illuminate\Support\Facades\Storage::url($item->foto_kegiatan) }}"
                                                        data-photo-title="{{ $item->judul }}"
                                                        data-student-name="{{ $siswa?->nama ?? '-' }}"
                                                        title="Klik untuk memperbesar foto">
                                                    <img src="{{ \Illuminate\Support\Facades\Storage::url($item->foto_kegiatan) }}" alt="Thumbnail kegiatan" class="h-full w-full object-cover transition group-hover:scale-105">
                                                    <span class="absolute inset-x-0 bottom-0 bg-slate-900/60 py-0.5 text-[10px] font-medium text-white opacity-0 transition group-hover:opacity-100">Perbesar</span>
                                                </button>
                                            @else
                                                <span class="inline-flex h-14 w-20 items-center justify-center rounded-lg border border-dashed border-slate-200 bg-slate-50 text-[11px] text-slate-400">
                                                    Tanpa foto
                                                </span>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3.5 align-top">
                                            <p class="font-semibold text-slate-900">{{ $item->judul }}</p>
                                            <p class="mt-1 text-xs text-slate-600 line-clamp-2">{{ \Illuminate\Support\Str::limit($item->deskripsi, 120) }}</p>
                                        </td>
                                        <td class="px-4 py-3.5 align-top whitespace-nowrap">
                                            @php
                                                $statusColors = [
                                                    'draft' => 'bg-slate-100 text-slate-800',
                                                    'menunggu_validasi' => 'bg-amber-100 text-amber-800',
                                                    'disetujui' => 'bg-emerald-100 text-emerald-800',
                                                    'ditolak' => 'bg-red-100 text-red-800',
                                                ];
                                                $color = $statusColors[$item->status] ?? 'bg-slate-100 text-slate-800';
                                                $statusLabel = \App\Enums\AktivitasStatus::tryFrom((string) $item->status)?->label() ?? ucwords(str_replace('_', ' ', (string) $item->status));
                                            @endphp
                                            <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-bold {{ $color }}">
                                                {{ $statusLabel }}
                                            </span>
                                        </td>
                                        <td class="px-4 py-3.5 align-top text-center whitespace-nowrap">
                                            <a href="{{ route('dudi.aktivitas.show', $item->id) }}"
                                               class="inline-flex items-center rounded-lg bg-blue-50 px-2.5 py-1.5 text-xs font-semibold text-blue-700 transition hover:bg-blue-100">
                                                Detail
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @empty
                <div class="rounded-2xl border border-slate-200 bg-white px-6 py-14 text-center shadow-card-sm">
                    <p class="text-sm font-semibold text-slate-700">Tidak ada aktivitas siswa pada rentang minggu yang dipilih.</p>
                    <p class="mt-1 text-xs text-slate-500">Silakan pilih minggu atau filter siswa lain.</p>
                </div>
            @endforelse
        </form>

        {{-- Hidden form untuk validasi cepat per siswa pada minggu ini --}}
        <form id="weekly-student-approve-form" method="POST" action="{{ route('dudi.aktivitas.bulk-verify-week') }}" class="hidden">
            @csrf
            <input type="hidden" name="week_start" value="{{ $weekStart->toDateString() }}">
            <input type="hidden" name="week_end" value="{{ $weekEnd->toDateString() }}">
            <input type="hidden" name="minggu" value="{{ $weekInput }}">
            <input type="hidden" id="weekly-student-approve-id" name="siswa_id" value="">
            <input type="hidden" name="status" value="disetujui">
        </form>

        {{-- Modal Preview / Perbesar Foto Kegiatan --}}
        <div id="weekly-photo-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/75 p-4 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="weekly-photo-modal-title">
            <div class="relative w-full max-w-2xl overflow-hidden rounded-2xl bg-white shadow-2xl">
                <div class="flex items-center justify-between border-b border-slate-200 px-5 py-3.5">
                    <div>
                        <h3 id="weekly-photo-modal-title" class="text-sm font-bold text-slate-900">Foto Kegiatan</h3>
                        <p id="weekly-photo-modal-subtitle" class="text-xs text-slate-500"></p>
                    </div>
                    <button type="button" id="weekly-photo-modal-close" class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700" aria-label="Tutup">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
                <div class="flex max-h-[70vh] items-center justify-center bg-slate-900 p-3">
                    <img id="weekly-photo-modal-img" src="" alt="Preview Foto Kegiatan" class="max-h-[64vh] w-auto rounded-lg object-contain">
                </div>
                <div class="flex items-center justify-end gap-2 border-t border-slate-200 bg-slate-50 px-5 py-3">
                    <a id="weekly-photo-modal-newtab" href="#" target="_blank" class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-100">
                        Buka di Tab Baru
                    </a>
                    <button type="button" id="weekly-photo-modal-close-btn" class="rounded-lg bg-slate-800 px-3.5 py-1.5 text-xs font-semibold text-white transition hover:bg-slate-900">
                        Tutup
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const selectAll = document.getElementById('weekly-select-all');
    const checkboxes = document.querySelectorAll('.weekly-aktivitas-checkbox');
    const countSpan = document.getElementById('weekly-selected-count');
    const toggleRejectBtn = document.getElementById('weekly-toggle-reject-btn');
    const rejectBox = document.getElementById('weekly-reject-note-box');
    const studentForm = document.getElementById('weekly-student-approve-form');
    const studentIdInput = document.getElementById('weekly-student-approve-id');

    const photoModal = document.getElementById('weekly-photo-modal');
    const photoImg = document.getElementById('weekly-photo-modal-img');
    const photoTitle = document.getElementById('weekly-photo-modal-title');
    const photoSubtitle = document.getElementById('weekly-photo-modal-subtitle');
    const photoNewTab = document.getElementById('weekly-photo-modal-newtab');

    function updateSelectedCount() {
        const checked = document.querySelectorAll('.weekly-aktivitas-checkbox:checked').length;
        if (countSpan) countSpan.textContent = String(checked);
        if (selectAll && checkboxes.length > 0) {
            selectAll.checked = checked === checkboxes.length;
        }
    }

    if (selectAll) {
        selectAll.addEventListener('change', function () {
            checkboxes.forEach(function (cb) {
                cb.checked = selectAll.checked;
            });
            updateSelectedCount();
        });
    }

    checkboxes.forEach(function (cb) {
        cb.addEventListener('change', updateSelectedCount);
    });

    if (toggleRejectBtn && rejectBox) {
        toggleRejectBtn.addEventListener('click', function () {
            rejectBox.classList.toggle('hidden');
        });
    }

    document.querySelectorAll('.js-approve-student-week').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const siswaId = btn.dataset.siswaId;
            const siswaName = btn.dataset.siswaName || 'siswa ini';
            const pendingCount = btn.dataset.pendingCount || '0';
            if (confirm(`Setujui semua ${pendingCount} kegiatan menunggu validasi untuk ${siswaName} pada minggu ini?`)) {
                studentIdInput.value = siswaId;
                studentForm.submit();
            }
        });
    });

    function closePhotoModal() {
        if (!photoModal) return;
        photoModal.classList.add('hidden');
        photoModal.classList.remove('flex');
        if (photoImg) photoImg.src = '';
    }

    document.querySelectorAll('.js-preview-photo').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!photoModal || !photoImg) return;
            const url = btn.dataset.photoUrl || '';
            photoImg.src = url;
            if (photoTitle) photoTitle.textContent = btn.dataset.photoTitle || 'Foto Kegiatan';
            if (photoSubtitle) photoSubtitle.textContent = 'Siswa: ' + (btn.dataset.studentName || '-');
            if (photoNewTab) photoNewTab.href = url;
            photoModal.classList.remove('hidden');
            photoModal.classList.add('flex');
        });
    });

    document.getElementById('weekly-photo-modal-close')?.addEventListener('click', closePhotoModal);
    document.getElementById('weekly-photo-modal-close-btn')?.addEventListener('click', closePhotoModal);
    photoModal?.addEventListener('click', function (e) {
        if (e.target === photoModal) closePhotoModal();
    });

    updateSelectedCount();
});
</script>
@endpush
