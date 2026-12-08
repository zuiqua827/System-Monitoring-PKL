@extends('layouts.app')

@section('title', 'Buat Penilaian Siswa')

@section('content')
<div class="px-4 py-4 sm:px-6 sm:py-8 lg:px-8">
    <div class="mx-auto max-w-3xl">
        <div class="mb-8">
            <p class="text-xs font-bold uppercase tracking-[0.18em] text-blue-600">Penilaian</p>
            <h1 class="mt-2 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Buat Penilaian</h1>
            <p class="mt-2 text-sm text-slate-500">Berikan penilaian untuk siswa PKL di perusahaan Anda</p>
        </div>
        @if(session('error'))
            <div class="mb-6 rounded-xl border border-red-200 bg-red-50 px-5 py-4 text-sm font-medium text-red-800 shadow-sm">{{ session('error') }}</div>
        @endif
        @if($errors->any())
            <div class="mb-6 rounded-xl border border-red-200 bg-red-50 px-5 py-4 text-sm font-medium text-red-800 shadow-sm">
                <ul class="list-disc pl-5 space-y-1">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @include('dudi.penilaian._form', [
            'penilaian' => null,
            'penempatanOptions' => $penempatanOptions ?? collect(),
            'route' => route('dudi.penilaian.store'),
            'method' => 'POST',
            'isFinal' => false,
        ])
    </div>
</div>
@endsection
