@php
    /** @var list<array{day_of_week: int, slug: string, label: string, jam_masuk: string, jam_pulang: string, toleransi_menit: int, is_libur: bool}> $dailySchedules */
@endphp

<div class="space-y-4">
    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h3 class="text-base font-bold text-slate-900">Jadwal Operasional Per Hari (Senin–Minggu)</h3>
            <p class="text-xs text-slate-500">Atur jam masuk, jam pulang, toleransi keterlambatan, dan status libur untuk masing-masing hari.</p>
        </div>
        <button type="button"
                id="apply-monday-weekdays-btn"
                class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-blue-200 bg-blue-50 px-3.5 py-2 text-xs font-semibold text-blue-700 transition hover:bg-blue-100">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" />
            </svg>
            Terapkan jam Senin ke Senin–Jumat
        </button>
    </div>

    <div class="overflow-x-auto rounded-xl border border-slate-200">
        <table class="w-full min-w-[680px] divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50">
                <tr>
                    <th class="px-4 py-3 text-left text-xs font-bold uppercase tracking-wide text-slate-500">Hari</th>
                    <th class="px-4 py-3 text-left text-xs font-bold uppercase tracking-wide text-slate-500">Status Hari</th>
                    <th class="px-4 py-3 text-left text-xs font-bold uppercase tracking-wide text-slate-500">Jam Masuk</th>
                    <th class="px-4 py-3 text-left text-xs font-bold uppercase tracking-wide text-slate-500">Jam Pulang</th>
                    <th class="px-4 py-3 text-left text-xs font-bold uppercase tracking-wide text-slate-500">Toleransi (Menit)</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 bg-white">
                @foreach($dailySchedules as $dayRow)
                    @php
                        $dow = $dayRow['day_of_week'];
                        $oldPrefix = "daily_hours.{$dow}";
                        $isLiburVal = old("{$oldPrefix}.is_libur") !== null
                            ? (bool) old("{$oldPrefix}.is_libur")
                            : (bool) $dayRow['is_libur'];
                        $jamMasukVal = old("{$oldPrefix}.jam_masuk", $dayRow['jam_masuk']);
                        $jamPulangVal = old("{$oldPrefix}.jam_pulang", $dayRow['jam_pulang']);
                        $toleransiVal = old("{$oldPrefix}.toleransi_menit", $dayRow['toleransi_menit']);
                    @endphp
                    <tr class="daily-hour-row transition {{ $isLiburVal ? 'bg-slate-50/70' : '' }}" data-day-of-week="{{ $dow }}">
                        <td class="px-4 py-3 font-semibold text-slate-800">
                            {{ $dayRow['label'] }}
                        </td>
                        <td class="px-4 py-3">
                            <input type="hidden" name="daily_hours[{{ $dow }}][is_libur]" value="0">
                            <label class="inline-flex items-center gap-2 cursor-pointer text-xs font-semibold">
                                <input type="checkbox"
                                       name="daily_hours[{{ $dow }}][is_libur]"
                                       value="1"
                                       class="daily-libur-toggle h-4 w-4 rounded border-slate-300 text-rose-600 focus:ring-rose-500"
                                       @checked($isLiburVal)>
                                <span class="daily-status-label {{ $isLiburVal ? 'text-rose-600' : 'text-emerald-700' }}">
                                    {{ $isLiburVal ? 'Libur' : 'Aktif' }}
                                </span>
                            </label>
                        </td>
                        <td class="px-4 py-3">
                            <input type="time"
                                   name="daily_hours[{{ $dow }}][jam_masuk]"
                                   value="{{ $jamMasukVal }}"
                                   class="daily-jam-masuk block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 disabled:bg-slate-100 disabled:text-slate-400"
                                   @disabled($isLiburVal)>
                            @error("{$oldPrefix}.jam_masuk")
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </td>
                        <td class="px-4 py-3">
                            <input type="time"
                                   name="daily_hours[{{ $dow }}][jam_pulang]"
                                   value="{{ $jamPulangVal }}"
                                   class="daily-jam-pulang block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 disabled:bg-slate-100 disabled:text-slate-400"
                                   @disabled($isLiburVal)>
                            @error("{$oldPrefix}.jam_pulang")
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </td>
                        <td class="px-4 py-3">
                            <input type="number"
                                   name="daily_hours[{{ $dow }}][toleransi_menit]"
                                   min="0"
                                   max="180"
                                   value="{{ $toleransiVal }}"
                                   class="daily-toleransi block w-28 rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 disabled:bg-slate-100 disabled:text-slate-400"
                                   @disabled($isLiburVal)>
                            @error("{$oldPrefix}.toleransi_menit")
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @error('daily_hours')
        <p class="text-sm text-red-600">{{ $message }}</p>
    @enderror
</div>

@once
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    function syncRowState(row) {
        const toggle = row.querySelector('.daily-libur-toggle');
        const label = row.querySelector('.daily-status-label');
        const inputs = row.querySelectorAll('.daily-jam-masuk, .daily-jam-pulang, .daily-toleransi');
        if (!toggle) return;

        const isLibur = toggle.checked;
        inputs.forEach(function (inp) {
            inp.disabled = isLibur;
        });
        row.classList.toggle('bg-slate-50/70', isLibur);
        if (label) {
            label.textContent = isLibur ? 'Libur' : 'Aktif';
            label.classList.toggle('text-rose-600', isLibur);
            label.classList.toggle('text-emerald-700', !isLibur);
        }
    }

    document.querySelectorAll('.daily-hour-row').forEach(function (row) {
        const toggle = row.querySelector('.daily-libur-toggle');
        if (toggle) {
            toggle.addEventListener('change', function () {
                syncRowState(row);
            });
        }
    });

    const applyBtn = document.getElementById('apply-monday-weekdays-btn');
    if (applyBtn) {
        applyBtn.addEventListener('click', function () {
            const mondayRow = document.querySelector('.daily-hour-row[data-day-of-week="1"]');
            if (!mondayRow) return;

            const monLibur = mondayRow.querySelector('.daily-libur-toggle')?.checked ?? false;
            const monMasuk = mondayRow.querySelector('.daily-jam-masuk')?.value ?? '';
            const monPulang = mondayRow.querySelector('.daily-jam-pulang')?.value ?? '';
            const monToleransi = mondayRow.querySelector('.daily-toleransi')?.value ?? '15';

            [1, 2, 3, 4, 5].forEach(function (dow) {
                const targetRow = document.querySelector('.daily-hour-row[data-day-of-week="' + dow + '"]');
                if (!targetRow) return;

                const toggle = targetRow.querySelector('.daily-libur-toggle');
                const masuk = targetRow.querySelector('.daily-jam-masuk');
                const pulang = targetRow.querySelector('.daily-jam-pulang');
                const toleransi = targetRow.querySelector('.daily-toleransi');

                if (toggle) toggle.checked = monLibur;
                if (masuk) masuk.value = monMasuk;
                if (pulang) pulang.value = monPulang;
                if (toleransi) toleransi.value = monToleransi;

                syncRowState(targetRow);
            });
        });
    }
});
</script>
@endpush
@endonce
