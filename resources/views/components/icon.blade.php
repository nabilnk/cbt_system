@props(['name', 'size' => 20])

<svg
    {{ $attributes->class(['cbt-icon']) }}
    width="{{ $size }}"
    height="{{ $size }}"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="1.7"
    stroke-linecap="round"
    stroke-linejoin="round"
    aria-hidden="true"
>
    @switch($name)

        @case('dashboard')
            <rect x="3" y="3" width="7" height="7" rx="1"/>
            <rect x="14" y="3" width="7" height="7" rx="1"/>
            <rect x="3" y="14" width="7" height="7" rx="1"/>
            <rect x="14" y="14" width="7" height="7" rx="1"/>
            @break

        @case('school')
            <path d="M3 21H21M5 21V9L12 4L19 9V21"/>
            <path d="M10 21V15H14V21M10 10H14"/>
            @break

        @case('graduation')
            <path d="M2 10L12 5L22 10L12 15L2 10Z"/>
            <path d="M6 12V17C10 20 14 20 18 17V12"/>
            <path d="M22 10V17"/>
            @break

        @case('calendar')
            <rect x="3" y="5" width="18" height="16" rx="2"/>
            <path d="M7 3V7M17 3V7M3 10H21"/>
            @break

        @case('book')
            <path d="M12 5V20M3 4H7A5 5 0 0 1 12 9"/>
            <path d="M3 4V19H7A5 5 0 0 1 12 21"/>
            <path d="M21 4H17A5 5 0 0 0 12 9"/>
            <path d="M21 4V19H17A5 5 0 0 0 12 21"/>
            @break

        @case('users')
            <circle cx="9" cy="8" r="3"/>
            <path d="M3 20V18A6 6 0 0 1 15 18V20"/>
            <path d="M16 5A3 3 0 0 1 16 11"/>
            <path d="M18 14A5 5 0 0 1 21 19V20"/>
            @break

        @case('user')
            <circle cx="12" cy="8" r="4"/>
            <path d="M4 21V19A8 8 0 0 1 20 19V21"/>
            @break

        @case('library')
            <rect x="3" y="4" width="4" height="16" rx="1"/>
            <rect x="8" y="4" width="4" height="16" rx="1"/>
            <path d="M15 5L19 4L23 19L19 20Z"/>
            @break

        @case('clipboard')
            <rect x="5" y="5" width="14" height="16" rx="2"/>
            <rect x="9" y="3" width="6" height="4" rx="1"/>
            <path d="M9 12H15M9 16H15"/>
            @break

        @case('clock')
            <circle cx="12" cy="12" r="9"/>
            <path d="M12 7V12L15 14"/>
            @break

        @case('monitor')
            <rect x="3" y="4" width="18" height="13" rx="2"/>
            <path d="M12 17V21M8 21H16"/>
            @break

        @case('card')
            <rect x="3" y="5" width="18" height="14" rx="2"/>
            <circle cx="8" cy="11" r="2"/>
            <path d="M5 16C5 13 11 13 11 16"/>
            <path d="M14 10H18M14 14H18"/>
            @break

        @case('chart')
            <path d="M3 3V21H21"/>
            <path d="M7 17V12M12 17V7M17 17V10"/>
            @break

        @case('settings')
            <circle cx="12" cy="12" r="3"/>
            <path d="M12 2V5M12 19V22M2 12H5M19 12H22"/>
            <path d="M5 5L7 7M17 17L19 19M5 19L7 17M17 7L19 5"/>
            <circle cx="12" cy="12" r="7"/>
            @break

        @case('menu')
            <path d="M4 6H20M4 12H20M4 18H20"/>
            @break

        @case('chevron')
            <path d="M6 9L12 15L18 9"/>
            @break

        @case('moon')
            <path d="M20.9 13.3A9 9 0 1 1 10.7 3.1A7 7 0 0 0 20.9 13.3Z"/>
            @break

        @case('sun')
            <circle cx="12" cy="12" r="4"/>
            <path d="M12 2V4M12 20V22M2 12H4M20 12H22"/>
            <path d="M5 5L7 7M17 17L19 19M5 19L7 17M17 7L19 5"/>
            @break

        @case('logout')
            <path d="M10 4H4V20H10"/>
            <path d="M8 12H21M17 8L21 12L17 16"/>
            @break

        @case('check')
            <path d="M5 12L10 17L20 7"/>
            @break

        @case('shield')
            <path d="M12 3L21 7V12C21 17 17 20 12 22"/>
            <path d="M12 22C7 20 3 17 3 12V7L12 3"/>
            <path d="M8 12L11 15L16 10"/>
            @break

        @case('close')
            <path d="M6 6L18 18M18 6L6 18"/>
            @break

        @default
            <circle cx="12" cy="12" r="8"/>

    @endswitch
</svg>