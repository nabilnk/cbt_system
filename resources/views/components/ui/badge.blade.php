@props(['variant' => 'neutral'])

@php
    $variant = in_array(
        $variant,
        [
            'neutral',
            'primary',
            'success',
            'warning',
            'danger',
        ],
        true
    ) ? $variant : 'neutral';
@endphp

<span
    {{ $attributes->class([
        'cbt-badge',
        'cbt-badge-'.$variant,
    ]) }}
>
    {{ $slot }}
</span>