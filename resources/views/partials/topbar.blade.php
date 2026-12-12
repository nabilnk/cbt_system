@php
    $user = auth()->user();

    $initial = mb_strtoupper(
        mb_substr($user->name, 0, 1)
    );
@endphp

<header class="cbt-topbar">

    <div class="cbt-topbar-left">

        @if ($staff ?? false)

            <button
                type="button"
                class="cbt-icon-button"
                x-on:click="toggleSidebar()"
                x-bind:aria-expanded="
                    (
                        mobileSidebarOpen
                        || (
                            !sidebarCollapsed
                            && window.innerWidth >= 1024
                        )
                    ).toString()
                "
                aria-controls="staff-sidebar"
                aria-label="Ubah tampilan sidebar"
                title="Ubah tampilan sidebar"
            >
                <x-icon name="menu" />
            </button>

        @else

            <a
                href="{{ route('student.dashboard') }}"
                class="cbt-student-brand"
            >

                <div class="cbt-brand-icon">
                    <x-school-logo :school="$user->school" :size="28" />
                </div>

                <div class="cbt-student-brand-text">

                    <strong>{{ $user->school->displayAppName() }}</strong>

                    <span>{{ $user->school->name }}</span>

                </div>

            </a>

        @endif

        <div class="cbt-topbar-title">
            @yield('page-title', 'Dashboard')
        </div>

    </div>

    <div class="cbt-topbar-actions">

        <!-- Theme Switcher -->

        <button
            type="button"
            class="cbt-icon-button"
            x-on:click="toggleTheme()"
            x-bind:aria-label="
                dark ? 'Mode terang' : 'Mode gelap'
            "
            x-bind:aria-pressed="dark.toString()"
            title="Ubah tema"
        >

            <span x-show="!dark">
                <x-icon name="moon" />
            </span>

            <span x-show="dark" x-cloak>
                <x-icon name="sun" />
            </span>

        </button>

        @unless ($staff ?? false)
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="cbt-button cbt-button-secondary">Keluar</button>
            </form>
        @else
        <!-- Profile Dropdown -->

        <div
            class="cbt-profile"
            x-data="{ open: false }"
            x-on:click.outside="open = false"
            x-on:keydown.escape.window="open = false"
        >

            <button
                type="button"
                class="cbt-profile-button"
                x-on:click="open = !open"
                x-bind:aria-expanded="open.toString()"
                aria-controls="profile-dropdown"
            >

                <div class="cbt-avatar">
                    {{ $initial }}
                </div>

                <div class="cbt-profile-info">

                    <strong>{{ $user->name }}</strong>

                    <span>{{ $user->role->label() }}</span>

                </div>

                <x-icon name="chevron" :size="16" />

            </button>

            <div
                id="profile-dropdown"
                class="cbt-profile-dropdown"
                x-show="open"
                x-transition
                x-cloak
            >

                <div class="cbt-dropdown-header">

                    <strong>{{ $user->name }}</strong>

                    <span>
                        {{ $user->email ?? $user->nisn }}
                    </span>

                </div>

                <form
                    method="POST"
                    action="{{ route('logout') }}"
                >

                    @csrf

                    <button
                        type="submit"
                        class="cbt-dropdown-logout"
                    >

                        <x-icon name="logout" :size="18" />

                        Keluar dari aplikasi

                    </button>

                </form>

            </div>

        </div>

        @endunless
    </div>

</header>