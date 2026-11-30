@props([
    'school',
    'size' => 28,
])

@if ($school->logo_path)

    <img
        src="{{ route('branding.logo') }}"
        alt="Logo {{ $school->name }}"
        width="{{ (int) $size }}"
        height="{{ (int) $size }}"
        style="width: {{ (int) $size }}px;
               height: {{ (int) $size }}px;
               object-fit: contain;"
    >

@else

    <x-icon name="graduation" :size="$size" />

@endif