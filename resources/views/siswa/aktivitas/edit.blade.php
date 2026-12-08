@php
    /**
     * @var \App\Models\Aktivitas $aktivitas
     */
@endphp

@extends('layouts.app')

@section('title', 'Edit Aktivitas')

@section('content')
<div class="px-4 py-4 sm:px-6 sm:py-8 lg:px-8">
    <div class="mx-auto max-w-3xl">
        <div class="mb-8">
            <p class="text-xs font-bold uppercase tracking-[0.18em] text-blue-600">Aktivitas</p>
            <h1 class="mt-2 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Edit Aktivitas Harian</h1>
            <p class="mt-2 text-sm text-slate-500">Perbarui aktivitas harian PKL Anda</p>
        </div>

        <form id="aktivitas-edit-form" method="POST" action="{{ route('siswa.aktivitas.update', $aktivitas->id) }}" enctype="multipart/form-data" class="space-y-6">
            @csrf
            @method('PUT')

            @if($aktivitas->status === 'ditolak')
                <div class="rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-800 shadow-sm">
                    <p class="font-bold">Catatan Penolakan ({{ $aktivitas->approvedBy?->name ?? $aktivitas->validatedBy?->name ?? 'Pembimbing' }})</p>
                    <p class="mt-1 text-xs">{{ $aktivitas->rejected_reason ?: ($aktivitas->catatan_reviewer ?: ($aktivitas->catatan_guru ?: 'Perbaiki aktivitas ini lalu klik Simpan & Kirim Validasi.')) }}</p>
                </div>
            @endif

            @if ($errors->any())
                <div class="rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-800 shadow-sm">
                    <p class="font-bold">Gagal memperbarui aktivitas. Periksa kembali isian berikut:</p>
                    <ul class="mt-1.5 list-disc list-inside space-y-0.5 text-xs">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div id="upload-client-error" class="hidden rounded-2xl border border-red-200 bg-red-50 p-4 text-sm font-medium text-red-800 shadow-sm"></div>

            <div class="rounded-2xl border border-slate-200 bg-white shadow-card-sm">
                <div class="border-b border-slate-100 px-6 py-5">
                    <h3 class="text-base font-bold text-slate-900">Data Aktivitas</h3>
                    <p class="mt-1 text-sm text-slate-500">Perbarui detail aktivitas yang dilakukan</p>
                </div>
                <div class="grid gap-px overflow-hidden rounded-b-2xl bg-slate-100 sm:grid-cols-1 sm:grid-cols-2">
                    <div class="bg-white p-5">
                        <label for="tanggal" class="block text-sm font-semibold text-slate-700">Tanggal <span class="text-red-500">*</span></label>
                        <input type="date" id="tanggal" name="tanggal" value="{{ $aktivitas->tanggal?->format('Y-m-d') }}" readonly
                               class="mt-1.5 block w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-2.5 text-sm text-slate-500 shadow-sm transition cursor-not-allowed focus:outline-none">
                        @error('tanggal')
                            <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="bg-white p-5">
                        <label for="judul" class="block text-sm font-semibold text-slate-700">Judul Aktivitas <span class="text-red-500">*</span></label>
                        <input type="text" id="judul" name="judul" value="{{ old('judul', $aktivitas->judul) }}" required maxlength="255"
                               class="mt-1.5 block w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm text-slate-900 shadow-sm transition focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                        @error('judul')
                            <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="bg-white p-5">
                        <label for="jam_mulai" class="block text-sm font-semibold text-slate-700">Jam Mulai</label>
                        <input type="time" id="jam_mulai" name="jam_mulai" value="{{ old('jam_mulai', $aktivitas->jam_mulai) }}"
                               class="mt-1.5 block w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm text-slate-900 shadow-sm transition focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                        @error('jam_mulai')
                            <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="bg-white p-5">
                        <label for="jam_selesai" class="block text-sm font-semibold text-slate-700">Jam Selesai</label>
                        <input type="time" id="jam_selesai" name="jam_selesai" value="{{ old('jam_selesai', $aktivitas->jam_selesai) }}"
                               class="mt-1.5 block w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm text-slate-900 shadow-sm transition focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                        @error('jam_selesai')
                            <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="bg-white p-5 sm:col-span-2">
                        <label for="deskripsi" class="block text-sm font-semibold text-slate-700">Deskripsi</label>
                        <textarea id="deskripsi" name="deskripsi" rows="3"
                                  class="mt-1.5 block w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm text-slate-900 shadow-sm placeholder-slate-400 transition focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">{{ old('deskripsi', $aktivitas->deskripsi) }}</textarea>
                        @error('deskripsi')
                            <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="bg-white p-5 sm:col-span-2">
                        <label for="hasil" class="block text-sm font-semibold text-slate-700">Hasil</label>
                        <textarea id="hasil" name="hasil" rows="2"
                                  class="mt-1.5 block w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm text-slate-900 shadow-sm placeholder-slate-400 transition focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">{{ old('hasil', $aktivitas->hasil) }}</textarea>
                        @error('hasil')
                            <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="bg-white p-5 sm:col-span-2">
                        <label for="kendala" class="block text-sm font-semibold text-slate-700">Kendala</label>
                        <textarea id="kendala" name="kendala" rows="2"
                                  class="mt-1.5 block w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm text-slate-900 shadow-sm placeholder-slate-400 transition focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">{{ old('kendala', $aktivitas->kendala) }}</textarea>
                        @error('kendala')
                            <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="bg-white p-5 sm:col-span-2">
                        <label for="solusi" class="block text-sm font-semibold text-slate-700">Solusi</label>
                        <textarea id="solusi" name="solusi" rows="2"
                                  class="mt-1.5 block w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm text-slate-900 shadow-sm placeholder-slate-400 transition focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">{{ old('solusi', $aktivitas->solusi) }}</textarea>
                        @error('solusi')
                            <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Foto Saat Ini --}}
                    <div class="bg-white p-5 sm:col-span-2">
                        <label class="block text-sm font-semibold text-slate-700">Foto Kegiatan Saat Ini</label>
                        @if($aktivitas->foto_kegiatan)
                            <div class="mt-2">
                                <img src="{{ asset('storage/' . $aktivitas->foto_kegiatan) }}" alt="Foto Kegiatan" class="h-32 w-auto rounded-xl border border-slate-200 shadow-sm">
                            </div>
                        @else
                            <p class="mt-2 text-sm text-slate-500">Belum ada foto.</p>
                        @endif
                    </div>

                    <div class="bg-white p-5 sm:col-span-2">
                        <label for="foto_kegiatan" class="block text-sm font-semibold text-slate-700">Ganti Foto Kegiatan</label>
                        <div class="mt-1.5 flex items-center gap-3">
                            <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 shadow-sm transition hover:bg-slate-50">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5" /></svg>
                                Pilih Foto
                                <input type="file" id="foto_kegiatan" name="foto_kegiatan" accept="image/jpeg,image/jpg,image/png,image/webp" class="hidden">
                            </label>
                            <span id="file-name" class="text-sm text-slate-500">Biarkan kosong jika tidak ingin mengubah foto</span>
                        </div>
                        <p class="mt-1.5 text-xs text-slate-400">Format: JPEG, JPG, PNG, WEBP. Maksimal 8 MB (otomatis dikompresi maks 1280px).</p>
                        @error('foto_kegiatan')
                            <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </div>

            {{-- Tombol --}}
            <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-end">
                <a href="{{ route('siswa.aktivitas.index') }}" class="inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white px-5 py-2.5 text-sm font-semibold text-slate-700 shadow-card-sm transition hover:bg-slate-50">
                    Batal
                </a>
                <button type="submit" name="action" value="draft" data-submit-btn class="inline-flex items-center justify-center gap-2 rounded-xl border border-blue-200 bg-blue-50 px-5 py-2.5 text-sm font-semibold text-blue-700 shadow-card-sm transition hover:bg-blue-100 disabled:cursor-not-allowed disabled:opacity-60">
                    Simpan Perubahan
                </button>
                <button type="submit" name="action" value="submit" data-submit-btn class="inline-flex items-center justify-center gap-2 rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white shadow-card-sm transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-60">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                    Simpan &amp; Kirim Validasi
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    const inputFoto = document.getElementById('foto_kegiatan');
    const fileNameEl = document.getElementById('file-name');
    const errorBox = document.getElementById('upload-client-error');
    const allowedMimeTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'];
    let isCompressing = false;

    function compressImageFile(file, maxWidth = 1280, quality = 0.8) {
        return new Promise((resolve, reject) => {
            const reader = new FileReader();
            reader.onerror = () => reject(new Error('Gagal membaca file gambar.'));
            reader.onload = (ev) => {
                const img = new Image();
                img.onerror = () => reject(new Error('File bukan gambar yang valid.'));
                img.onload = () => {
                    let w = img.width;
                    let h = img.height;
                    if (w > maxWidth) {
                        h = Math.round(h * (maxWidth / w));
                        w = maxWidth;
                    }
                    const c = document.createElement('canvas');
                    c.width = w;
                    c.height = h;
                    c.getContext('2d').drawImage(img, 0, 0, w, h);
                    c.toBlob((blob) => {
                        if (!blob) {
                            reject(new Error('Gagal mengompresi gambar.'));
                            return;
                        }
                        const outName = (file.name || 'kegiatan').replace(/\.[^.]+$/, '') + '.jpg';
                        resolve(new File([blob], outName, { type: 'image/jpeg' }));
                    }, 'image/jpeg', quality);
                };
                img.src = ev.target.result;
            };
            reader.readAsDataURL(file);
        });
    }

    inputFoto?.addEventListener('change', async function(e) {
        if (errorBox) errorBox.classList.add('hidden');
        const file = e.target.files && e.target.files[0];
        if (!file) {
            if (fileNameEl) fileNameEl.textContent = 'Biarkan kosong jika tidak ingin mengubah foto';
            return;
        }
        if (!allowedMimeTypes.includes(file.type)) {
            if (errorBox) {
                errorBox.textContent = 'Format file tidak didukung. Gunakan gambar JPEG, JPG, PNG, atau WEBP.';
                errorBox.classList.remove('hidden');
            }
            inputFoto.value = '';
            return;
        }

        try {
            isCompressing = true;
            if (fileNameEl) fileNameEl.textContent = 'Mengompresi gambar...';
            const compressed = await compressImageFile(file, 1280, 0.8);
            const dt = new DataTransfer();
            dt.items.add(compressed);
            inputFoto.files = dt.files;
            const kb = Math.max(1, Math.round(compressed.size / 1024));
            if (fileNameEl) fileNameEl.textContent = `${compressed.name} (${kb} KB)`;
        } catch (err) {
            if (errorBox) {
                errorBox.textContent = err.message || 'Gagal memproses gambar.';
                errorBox.classList.remove('hidden');
            }
            inputFoto.value = '';
        } finally {
            isCompressing = false;
        }
    });

    const form = document.getElementById('aktivitas-edit-form');
    const submitButtons = form ? Array.from(form.querySelectorAll('[data-submit-btn]')) : [];
    const originalHtml = new Map(submitButtons.map((btn) => [btn, btn.innerHTML]));
    let activeAction = 'draft';

    submitButtons.forEach((btn) => btn.addEventListener('click', () => { activeAction = btn.value || 'draft'; }));

    function resetButtons() {
        submitButtons.forEach((btn) => {
            btn.disabled = false;
            if (originalHtml.has(btn)) btn.innerHTML = originalHtml.get(btn);
        });
    }

    form?.addEventListener('submit', function(e) {
        if (isCompressing) {
            e.preventDefault();
            return;
        }
        if (typeof navigator !== 'undefined' && navigator.onLine === false) {
            e.preventDefault();
            if (errorBox) {
                errorBox.textContent = 'Koneksi internet terputus. Periksa jaringan Anda lalu coba lagi.';
                errorBox.classList.remove('hidden');
            }
            return;
        }
        let hiddenAction = form.querySelector('input[name="action"][type="hidden"]');
        if (!hiddenAction) {
            hiddenAction = document.createElement('input');
            hiddenAction.type = 'hidden';
            hiddenAction.name = 'action';
            form.appendChild(hiddenAction);
        }
        hiddenAction.value = activeAction;
        submitButtons.forEach((btn) => {
            btn.disabled = true;
            btn.innerHTML = '<svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg> Mengunggah...';
        });
    });

    form?.addEventListener('invalid', resetButtons, true);
    window.addEventListener('pageshow', resetButtons);
});
</script>
@endpush
@endsection
