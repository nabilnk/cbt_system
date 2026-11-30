@props([
    'variant' => 'primary',
    'type' => 'button',
])

@php
    $variant = in_array(
        $variant,
        ['primary', 'secondary', 'danger'],
        true
    ) ? $variant : 'primary';
@endphp

<button
    type="{{ $type }}"
    {{ $attributes->class([
        'cbt-button',
        'cbt-button-'.$variant,
    ]) }}
>
    {{ $slot }}
</button>