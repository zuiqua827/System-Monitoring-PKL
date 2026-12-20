@php
    /**
     * @var \Illuminate\Contracts\Pagination\LengthAwarePaginator $pengajuans
     * @var \App\Models\PenempatanPKL|null $penempatanAktif
     * @var string|null $tanggalMulaiStr
     * @var string|null $tanggalSelesaiStr
     * @var string|null $activeStatus
     * @var array<string, int> $summaryCounts
     */
    $todayJakarta = \Illuminate\Support\Carbon::now('Asia/Jakarta')->toDateString();
    $defaultDate = $todayJakarta;
    if ($tanggalMulaiStr && $defaultDate < $tanggalMulaiStr) {
        $defaultDate = $tanggalMulaiStr;
    } elseif ($tanggalSelesaiStr && $defaultDate > $tanggalSelesaiStr) {
        $defaultDate = $tanggalSelesaiStr;
    }
    $counts = $summaryCounts ?? ['semua' => $pengajuans->total(), 'menunggu' => 0, 'disetujui' => 0, 'ditolak' => 0];
@endphp

@extends('layouts.app')

@section('title', 'Pengajuan Ketidakhadiran')

@section('content')
<div class="px-4 py-4 sm:px-6 sm:py-8 lg:px-8">
    <div class="mx-auto max-w-7xl space-y-6">

        {{-- Header --}}
        <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-blue-600">Siswa</p>
                <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Pengajuan Ketidakhadiran</h1>
                <p class="mt-2 text-sm text-slate-500">Ajukan Izin atau Sakit ke pembimbing DUDI agar tercatat resmi dan tidak dianggap Bolos</p>
            </div>
        </div>

        @if(session('success'))
            <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm font-medium text-emerald-800 shadow-card-sm">
                {{ session('success') }}
            </div>
        @endif

        @if(session('error'))
            <div class="rounded-2xl border border-red-200 bg-red-50 px-5 py-4 text-sm font-medium text-red-800 shadow-card-sm">
                {{ session('error') }}
            </div>
        @endif

        @if($errors->any())
            <div class="rounded-2xl border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-800 shadow-card-sm">
                <p class="font-bold">Gagal mengirim pengajuan ketidakhadiran:</p>
                <ul class="mt-1.5 list-disc space-y-1 pl-5 text-xs sm:text-sm">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div id="ketidakhadiran-client-error" class="hidden rounded-2xl border border-red-200 bg-red-50 px-5 py-4 text-sm font-medium text-red-800 shadow-card-sm"></div>

        @if($penempatanAktif)
            {{-- Form Pengajuan --}}
            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card-sm">
                <div class="flex flex-col gap-1 border-b border-slate-100 bg-slate-50 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                    <h3 class="text-base font-bold text-slate-900">Buat Pengajuan Baru</h3>
                    @if($tanggalMulaiStr && $tanggalSelesaiStr)
                        <span class="text-xs font-medium text-slate-500">
                            Periode PKL: {{ \Illuminate\Support\Carbon::parse($tanggalMulaiStr)->format('d/m/Y') }} – {{ \Illuminate\Support\Carbon::parse($tanggalSelesaiStr)->format('d/m/Y') }}
                        </span>
                    @endif
                </div>
                <div class="p-6">
                    <form id="ketidakhadiran-form" action="{{ route('siswa.ketidakhadiran.store') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                        @csrf
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label for="tanggal" class="block text-sm font-medium text-slate-700">Tanggal</label>
                                <input type="date" name="tanggal" id="tanggal"
                                       value="{{ old('tanggal', $defaultDate) }}"
                                       @if($tanggalMulaiStr) min="{{ $tanggalMulaiStr }}" @endif
                                       @if($tanggalSelesaiStr) max="{{ $tanggalSelesaiStr }}" @endif
                                       required
                                       class="mt-1 block w-full rounded-xl border py-2.5 px-3 text-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500 {{ $errors->has('tanggal') ? 'border-red-400 bg-red-50/40' : 'border-slate-300' }}">
                                @error('tanggal')
                                    <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                <label for="jenis" class="block text-sm font-medium text-slate-700">Jenis</label>
                                <select name="jenis" id="jenis" required
                                        class="mt-1 block w-full rounded-xl border py-2.5 px-3 text-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500 {{ $errors->has('jenis') ? 'border-red-400 bg-red-50/40' : 'border-slate-300' }}">
                                    <option value="">Pilih Jenis</option>
                                    <option value="izin" {{ old('jenis') == 'izin' ? 'selected' : '' }}>Izin</option>
                                    <option value="sakit" {{ old('jenis') == 'sakit' ? 'selected' : '' }}>Sakit</option>
                                </select>
                                @error('jenis')
                                    <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div>
                            <label for="alasan" class="block text-sm font-medium text-slate-700">Alasan</label>
                            <textarea name="alasan" id="alasan" rows="3" required minlength="5" maxlength="500" placeholder="Jelaskan alasan ketidakhadiran Anda secara jelas (minimal 5 karakter)..."
                                      class="mt-1 block w-full rounded-xl border py-2.5 px-3 text-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500 {{ $errors->has('alasan') ? 'border-red-400 bg-red-50/40' : 'border-slate-300' }}">{{ old('alasan') }}</textarea>
                            @error('alasan')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="lampiran" class="block text-sm font-medium text-slate-700">Lampiran (Surat Dokter / Surat Izin Orang Tua)</label>
                            <input type="file" name="lampiran" id="lampiran" accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf"
                                   class="mt-1 block w-full text-sm text-slate-500 file:mr-4 file:rounded-xl file:border-0 file:bg-blue-50 file:py-2.5 file:px-4 file:text-sm file:font-semibold file:text-blue-700 hover:file:bg-blue-100">
                            <p class="mt-1 text-xs text-slate-500">Opsional, maks. 5 MB (JPG, PNG, WEBP, PDF). Foto berukuran besar akan dikompresi otomatis.</p>
                            <p id="lampiran-info" class="mt-1 hidden text-xs font-medium text-slate-600"></p>
                            @error('lampiran')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="flex justify-end pt-2">
                            <button type="submit" id="btn-submit-ketidakhadiran" class="inline-flex items-center gap-2 rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50">
                                <span id="btn-submit-ketidakhadiran-label">Kirim Pengajuan</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        @else
            <div class="rounded-2xl border border-amber-200 bg-amber-50 px-5 py-4 shadow-card-sm">
                <div class="flex items-center gap-3">
                    <svg class="h-5 w-5 shrink-0 text-amber-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                    </svg>
                    <p class="text-sm font-medium text-amber-800">Anda belum memiliki penempatan PKL yang aktif.</p>
                </div>
            </div>
        @endif

        {{-- Filter & Ringkasan Status --}}
        <div class="flex flex-wrap items-center gap-2">
            @php
                $filterTabs = [
                    null => ['label' => 'Semua', 'count' => $counts['semua']],
                    'menunggu' => ['label' => 'Menunggu', 'count' => $counts['menunggu']],
                    'disetujui' => ['label' => 'Disetujui', 'count' => $counts['disetujui']],
                    'ditolak' => ['label' => 'Ditolak', 'count' => $counts['ditolak']],
                ];
            @endphp
            @foreach($filterTabs as $statusKey => $tab)
                @php
                    $isActiveTab = ($activeStatus ?? null) === $statusKey;
                @endphp
                <a href="{{ $statusKey ? route('siswa.ketidakhadiran.index', ['status' => $statusKey]) : route('siswa.ketidakhadiran.index') }}"
                   class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-semibold transition {{ $isActiveTab ? 'bg-blue-600 text-white shadow-sm' : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50' }}">
                    <span>{{ $tab['label'] }}</span>
                    <span class="rounded-full px-2 py-0.5 text-[11px] font-bold {{ $isActiveTab ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600' }}">{{ $tab['count'] }}</span>
                </a>
            @endforeach
        </div>

        {{-- Riwayat Pengajuan --}}
        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card-sm">
            <div class="border-b border-slate-100 px-5 py-4">
                <h3 class="text-base font-bold text-slate-900">Riwayat Pengajuan</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[850px] divide-y divide-slate-200">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="w-14 px-4 py-3.5 text-left text-xs font-bold uppercase tracking-wide text-slate-500">No</th>
                            <th class="px-4 py-3.5 text-left text-xs font-bold uppercase tracking-wide text-slate-500">Tanggal</th>
                            <th class="px-4 py-3.5 text-left text-xs font-bold uppercase tracking-wide text-slate-500">Jenis</th>
                            <th class="px-4 py-3.5 text-left text-xs font-bold uppercase tracking-wide text-slate-500">Alasan</th>
                            <th class="px-4 py-3.5 text-left text-xs font-bold uppercase tracking-wide text-slate-500">Status</th>
                            <th class="px-4 py-3.5 text-left text-xs font-bold uppercase tracking-wide text-slate-500">Catatan</th>
                            <th class="px-4 py-3.5 text-left text-xs font-bold uppercase tracking-wide text-slate-500">Lampiran</th>
                            <th class="px-4 py-3.5 text-center text-xs font-bold uppercase tracking-wide text-slate-500">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($pengajuans as $index => $p)
                            <tr class="transition hover:bg-slate-50">
                                <td class="px-4 py-3.5 text-sm text-slate-500">{{ ($pengajuans->firstItem() ?? 1) + $index }}</td>
                                <td class="px-4 py-3.5 text-sm font-medium text-slate-800">{{ $p->tanggal->format('d/m/Y') }}</td>
                                <td class="px-4 py-3.5 text-sm text-slate-600 capitalize">{{ $p->jenis }}</td>
                                <td class="px-4 py-3.5 text-sm text-slate-600" title="{{ $p->alasan }}">{{ Str::limit($p->alasan, 60) }}</td>
                                <td class="px-4 py-3.5">
                                    @if($p->status === 'menunggu')
                                        <span class="inline-flex items-center rounded-full bg-amber-100 px-2.5 py-1 text-xs font-bold text-amber-800">Menunggu</span>
                                    @elseif($p->status === 'disetujui')
                                        <span class="inline-flex items-center rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-bold text-emerald-800">Disetujui</span>
                                    @else
                                        <span class="inline-flex items-center rounded-full bg-red-100 px-2.5 py-1 text-xs font-bold text-red-800">Ditolak</span>
                                        <p class="mt-1 text-[11px] text-slate-500">Dapat diajukan ulang melalui form di atas.</p>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 text-sm text-slate-500">
                                    <div>{{ $p->catatan_validasi ?? '-' }}</div>
                                    @if($p->validated_at)
                                        <div class="mt-0.5 text-[11px] text-slate-400">
                                            {{ $p->validator?->name ?? 'DUDI' }} · {{ $p->validated_at->format('d/m/Y H:i') }}
                                        </div>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 text-sm">
                                    @if($p->lampiran)
                                        <a href="{{ route('ketidakhadiran.lampiran', $p->id) }}" target="_blank" rel="noopener" class="font-semibold text-blue-600 hover:underline">Lihat</a>
                                    @else
                                        -
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 text-center text-sm">
                                    @if($p->status === 'menunggu')
                                        <form method="POST" action="{{ route('siswa.ketidakhadiran.destroy', $p->id) }}" onsubmit="return confirm('Batalkan pengajuan ketidakhadiran tanggal {{ $p->tanggal->format('d/m/Y') }}?');" class="inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="inline-flex items-center rounded-lg border border-red-200 bg-red-50 px-2.5 py-1 text-xs font-semibold text-red-700 transition hover:bg-red-100">
                                                Batalkan
                                            </button>
                                        </form>
                                    @else
                                        <span class="text-xs text-slate-400">-</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8">
                                    <div class="flex flex-col items-center justify-center gap-3 px-6 py-14 text-center">
                                        <div class="flex h-14 w-14 items-center justify-center rounded-2xl bg-slate-100 text-slate-400">
                                            <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V4m8 3V4M5.5 9.5h13M7 20h10a2.5 2.5 0 0 0 2.5-2.5v-10A2.5 2.5 0 0 0 17 5H7a2.5 2.5 0 0 0-2.5 2.5v10A2.5 2.5 0 0 0 7 20Z" />
                                            </svg>
                                        </div>
                                        <p class="text-sm font-semibold text-slate-700">Belum ada riwayat pengajuan.</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($pengajuans->hasPages())
                <div class="border-t border-slate-200 px-5 py-4">
                    {{ $pengajuans->appends(request()->query())->links() }}
                </div>
            @endif
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const form = document.getElementById('ketidakhadiran-form');
        const fileInput = document.getElementById('lampiran');
        const fileInfo = document.getElementById('lampiran-info');
        const clientErr = document.getElementById('ketidakhadiran-client-error');
        const submitBtn = document.getElementById('btn-submit-ketidakhadiran');
        const submitLabel = document.getElementById('btn-submit-ketidakhadiran-label');
        if (!form) return;

        const MAX_BYTES = 5 * 1024 * 1024;
        const allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
        let isSubmitting = false;

        function showClientError(msg) {
            if (!clientErr) return;
            if (!msg) {
                clientErr.textContent = '';
                clientErr.classList.add('hidden');
                return;
            }
            clientErr.textContent = msg;
            clientErr.classList.remove('hidden');
            clientErr.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }

        function resetSubmitButton() {
            isSubmitting = false;
            if (submitBtn) submitBtn.disabled = false;
            if (submitLabel) submitLabel.textContent = 'Kirim Pengajuan';
        }

        function compressImageFile(file) {
            return new Promise((resolve) => {
                if (!file || !file.type.startsWith('image/')) {
                    resolve(file);
                    return;
                }
                const reader = new FileReader();
                reader.onload = function(evt) {
                    const img = new Image();
                    img.onload = function() {
                        const maxDim = 1280;
                        const scale = Math.min(1, maxDim / Math.max(img.width || 1, img.height || 1));
                        const w = Math.max(1, Math.round(img.width * scale));
                        const h = Math.max(1, Math.round(img.height * scale));
                        const canvas = document.createElement('canvas');
                        canvas.width = w;
                        canvas.height = h;
                        const ctx = canvas.getContext('2d');
                        ctx.drawImage(img, 0, 0, w, h);
                        canvas.toBlob(function(blob) {
                            if (!blob) {
                                resolve(file);
                                return;
                            }
                            const baseName = file.name.replace(/\.[^.]+$/, '') || 'lampiran';
                            const compressed = new File([blob], `${baseName}.jpg`, {
                                type: 'image/jpeg',
                                lastModified: Date.now(),
                            });
                            resolve(compressed.size <= file.size || file.size > MAX_BYTES ? compressed : file);
                        }, 'image/jpeg', 0.8);
                    };
                    img.onerror = function() { resolve(file); };
                    img.src = evt.target.result;
                };
                reader.onerror = function() { resolve(file); };
                reader.readAsDataURL(file);
            });
        }

        if (fileInput) {
            fileInput.addEventListener('change', async function() {
                showClientError('');
                if (!fileInput.files || !fileInput.files[0]) {
                    if (fileInfo) fileInfo.classList.add('hidden');
                    return;
                }
                const origFile = fileInput.files[0];
                const ext = (origFile.name.split('.').pop() || '').toLowerCase();
                if (!allowedExts.includes(ext)) {
                    fileInput.value = '';
                    if (fileInfo) fileInfo.classList.add('hidden');
                    showClientError('Format lampiran tidak didukung. Gunakan file JPG, JPEG, PNG, WEBP, atau PDF.');
                    return;
                }
                const processed = await compressImageFile(origFile);
                if (processed !== origFile && typeof DataTransfer !== 'undefined') {
                    const dt = new DataTransfer();
                    dt.items.add(processed);
                    fileInput.files = dt.files;
                }
                if (processed.size > MAX_BYTES) {
                    fileInput.value = '';
                    if (fileInfo) fileInfo.classList.add('hidden');
                    showClientError('Ukuran file lampiran melebihi batas maksimal 5 MB.');
                    return;
                }
                if (fileInfo) {
                    const kb = Math.max(1, Math.round(processed.size / 1024));
                    fileInfo.textContent = `Berkas siap diunggah: ${processed.name} (${kb} KB)`;
                    fileInfo.classList.remove('hidden');
                }
            });
        }

        form.addEventListener('submit', function(e) {
            if (isSubmitting) {
                e.preventDefault();
                return;
            }
            showClientError('');
            const alasan = (document.getElementById('alasan')?.value || '').trim();
            if (alasan.length < 5) {
                e.preventDefault();
                showClientError('Alasan ketidakhadiran minimal 5 karakter.');
                return;
            }
            if (fileInput && fileInput.files && fileInput.files[0] && fileInput.files[0].size > MAX_BYTES) {
                e.preventDefault();
                showClientError('Ukuran file lampiran maksimal 5 MB.');
                return;
            }
            isSubmitting = true;
            if (submitBtn) submitBtn.disabled = true;
            if (submitLabel) submitLabel.textContent = 'Mengirim...';
        });

        window.addEventListener('pageshow', resetSubmitButton);
    });
</script>
@endpush
