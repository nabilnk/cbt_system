@props([
    'title' => 'Belum ada data',
    'description' => null,
    'icon' => 'clipboard',
])

<div {{ $attributes->class(['cbt-empty-state']) }}>

    <div class="cbt-empty-icon">

        <x-icon :name="$icon" :size="26" />

    </div>

    <strong>{{ $title }}</strong>

    @if ($description)

        <p>{{ $description }}</p>

    @endif

    {{ $slot }}

</div>