
@extends('layouts.auth')

@section('title', 'Dashboard - '.config('app.name'))

@section('content')

@php
    $user = auth()->user();
@endphp

<div class="min-h-screen bg-slate-100 text-slate-900">

    <header class="border-b border-slate-200 bg-white">

        <div class="mx-auto flex max-w-6xl items-center
                    justify-between gap-4 px-6 py-5">

            <div>
                <h1 class="text-lg font-bold">
                    {{ config('app.name') }}
                </h1>

                <p class="text-sm text-slate-500">
                    {{ $user->school->name }}
                </p>
            </div>

            <form method="POST" action="{{ route('logout') }}">

                @csrf

                <button
                    type="submit"
                    class="rounded-lg border border-slate-200
                           px-4 py-2 text-sm font-medium
                           text-slate-700 transition
                           hover:bg-slate-100"
                >
                    Keluar
                </button>

            </form>

        </div>

    </header>

    <main class="mx-auto max-w-6xl px-6 py-10">

        <section class="rounded-2xl border border-slate-200
                        bg-white p-8 shadow-sm">

            <span class="inline-flex rounded-full bg-indigo-50
                         px-3 py-1 text-xs font-semibold
                         text-indigo-700">

                {{ $user->role->label() }}

            </span>

            <h2 class="mt-4 text-2xl font-bold">

                Dashboard {{ $user->role->label() }}

            </h2>

            <p class="mt-2 text-sm text-slate-500">
                Selamat datang, {{ $user->name }}.
            </p>

            <div class="mt-7 grid gap-4 sm:grid-cols-2">

                <div class="rounded-xl border
                            border-slate-200 p-5">

                    <p class="text-sm text-slate-500">
                        Sekolah
                    </p>

                    <p class="mt-1 font-semibold">
                        {{ $user->school->name }}
                    </p>

                </div>

                <div class="rounded-xl border
                            border-slate-200 p-5">

                    <p class="text-sm text-slate-500">
                        Status Akun
                    </p>

                    <p class="mt-1 font-semibold
                              text-emerald-600">
                        Aktif
                    </p>

                </div>

            </div>

        </section>

    </main>

</div>

@endsection
