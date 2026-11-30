@props([
    'name',
    'label' => null,
    'type' => 'text',
    'value' => null,
    'id' => null,
])

@php
    $inputId = $id ?? $name;

    $inputValue = $type === 'password'
        ? ''
        : old($name, $value);

    $hasError = $errors->has($name);
@endphp

<div class="cbt-field">

    @if ($label)

        <label
            for="{{ $inputId }}"
            class="cbt-field-label"
        >
            {{ $label }}
        </label>

    @endif

    <input
        id="{{ $inputId }}"
        name="{{ $name }}"
        type="{{ $type }}"
        value="{{ is_scalar($inputValue) ? $inputValue : '' }}"
        aria-invalid="{{ $hasError ? 'true' : 'false' }}"
        @if ($hasError)
            aria-describedby="{{ $inputId }}-error"
        @endif
        {{ $attributes->class([
            'cbt-input',
            'cbt-input-error' => $hasError,
        ]) }}
    >

    @error($name)

        <span
            id="{{ $inputId }}-error"
            class="cbt-field-error"
            role="alert"
        >
            {{ $message }}
        </span>

    @enderror

</div>