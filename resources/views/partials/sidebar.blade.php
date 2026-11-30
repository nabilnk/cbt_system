@php
    $user = auth()->user();
    $role = $user->role->value;
@endphp

<aside
    id="staff-sidebar"
    class="cbt-sidebar"
    data-testid="staff-sidebar"
>

    <div class="cbt-sidebar-brand">

        <div class="cbt-brand-icon">
            <x-school-logo :school="$user->school" :size="30" />
        </div>

        <div class="cbt-sidebar-brand-text">

            <strong>{{ $user->school->displayAppName() }}</strong>

            <span>{{ $user->school->name }}</span>

        </div>

    </div>

    <nav class="cbt-sidebar-navigation" aria-label="Menu utama">

        @foreach (config('navigation', []) as $group)

            @php
                $items = collect($group['items'])
                    ->filter(
                        fn ($item) => in_array(
                            $role,
                            $item['roles'],
                            true
                        )
                    );
            @endphp

            @if ($items->isNotEmpty())

                <div class="cbt-nav-group">

                    <div class="cbt-nav-heading">
                        {{ $group['label'] }}
                    </div>

                    @foreach ($items as $item)

                        @php
                            $available = $item['route']
                                && \Illuminate\Support\Facades\Route::has(
                                    $item['route']
                                );

                            $active = $available
                                && (
                                    $item['route'] === 'dashboard'
                                        ? request()->routeIs(
                                            'dashboard',
                                            $user->role->dashboardRoute()
                                        )
                                        : request()->routeIs(
                                            $item['active']
                                                ?? $item['route']
                                        )
                                );
                        @endphp

                        @if ($available)

                            <a
                                href="{{ route($item['route']) }}"
                                class="cbt-nav-item {{ $active ? 'is-active' : '' }}"
                                title="{{ $item['label'] }}"
                                aria-label="{{ $item['label'] }}"
                                @if ($active)
                                    aria-current="page"
                                @endif
                                x-on:click="closeMobileSidebar()"
                            >

                                <x-icon
                                    :name="$item['icon']"
                                    :size="19"
                                />

                                <span class="cbt-nav-label">
                                    {{ $item['label'] }}
                                </span>

                            </a>

                        @else

                            <span
                                class="cbt-nav-item is-disabled"
                                title="{{ $item['label'] }} — Belum tersedia"
                                aria-disabled="true"
                                data-testid="pending-menu"
                            >

                                <x-icon
                                    :name="$item['icon']"
                                    :size="19"
                                />

                                <span class="cbt-nav-label">
                                    {{ $item['label'] }}
                                </span>

                            </span>

                        @endif

                    @endforeach

                </div>

            @endif

        @endforeach

    </nav>

    <div class="cbt-sidebar-footer">

        <form method="POST" action="{{ route('logout') }}">

            @csrf

            <button
                type="submit"
                class="cbt-nav-item cbt-nav-logout"
                title="Keluar"
                aria-label="Keluar"
            >

                <x-icon name="logout" :size="19" />

                <span class="cbt-nav-label">
                    Keluar
                </span>

            </button>

        </form>

    </div>

</aside>