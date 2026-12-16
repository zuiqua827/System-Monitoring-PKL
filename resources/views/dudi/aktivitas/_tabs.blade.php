<div class="border-b border-slate-200">
    <nav class="-mb-px flex flex-wrap gap-2 sm:gap-6" aria-label="Tabs Aktivitas DUDI">
        <a href="{{ route('dudi.aktivitas.index') }}"
           class="inline-flex items-center gap-2 border-b-2 px-1 py-3 text-sm font-semibold transition {{ request()->routeIs('dudi.aktivitas.index') ? 'border-blue-600 text-blue-600' : 'border-transparent text-slate-500 hover:border-slate-300 hover:text-slate-700' }}">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
            </svg>
            Daftar Harian
        </a>
        <a href="{{ route('dudi.aktivitas.weekly') }}"
           class="inline-flex items-center gap-2 border-b-2 px-1 py-3 text-sm font-semibold transition {{ request()->routeIs('dudi.aktivitas.weekly') ? 'border-blue-600 text-blue-600' : 'border-transparent text-slate-500 hover:border-slate-300 hover:text-slate-700' }}">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            Validasi Massal & Rekap Mingguan
        </a>
    </nav>
</div>
