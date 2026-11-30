<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <meta
        name="csrf-token"
        content="{{ csrf_token() }}"
    >

    <title>@yield('title', config('app.name'))</title>

    @vite([
        'resources/css/app.css',
        'resources/js/app.js'
    ])

    @stack('styles')
</head>

<body class="antialiased">

    <div
        class="cbt-app"
        x-data="appShell"
        x-bind:data-theme="dark ? 'dark' : 'light'"
        x-bind:data-collapsed="sidebarCollapsed.toString()"
        x-bind:data-mobile-open="mobileSidebarOpen.toString()"
        x-on:resize.window="handleResize()"
        x-on:keydown.escape.window="closeMobileSidebar()"
    >

        @yield('body')

    </div>

    @stack('scripts')

</body>

</html>