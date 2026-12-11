@extends('layouts.app')

@section('body')

    <div class="cbt-staff-layout">

        <div
            class="cbt-sidebar-overlay"
            x-show="mobileSidebarOpen"
            x-on:click="closeMobileSidebar()"
            x-cloak
        ></div>

        @include('partials.sidebar')

        <div class="cbt-main-area">

            @include('partials.topbar', ['staff' => true])

            <main
                id="main-content"
                class="cbt-page"
            >

                <x-ui.flash :show-validation="! $__env->hasSection('validation-in-form')" />

                @yield('content')

            </main>

            <footer class="cbt-footer">

                <span>
                    &copy; {{ now()->year }}
                    {{ auth()->user()->school->name }}
                </span>

                <span>
                    {{ auth()->user()->school->displayAppName() }}
                </span>

            </footer>

        </div>

    </div>

@endsection
