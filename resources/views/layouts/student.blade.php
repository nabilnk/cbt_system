@extends('layouts.app')

@section('body')

    <div
        class="cbt-student-layout"
        data-testid="student-layout"
    >

        @include('partials.topbar', ['staff' => false])

        <main
            id="main-content"
            class="cbt-student-page"
        >

            <x-ui.flash />

            @yield('content')

        </main>

        <footer class="cbt-footer">

            <span>
                &copy; {{ now()->year }}
                {{ auth()->user()->school->name }}
            </span>

            <span>Portal Ujian Siswa</span>

        </footer>

    </div>

@endsection