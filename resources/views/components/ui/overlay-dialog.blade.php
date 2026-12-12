@props(['title', 'labelId', 'closeDisabled' => 'false'])
<dialog {{ $attributes->class(['cbt-exam-dialog cbt-overlay-dialog']) }} aria-labelledby="{{ $labelId }}">
    <div class="mb-4 flex items-center justify-between gap-4">
        <h2 id="{{ $labelId }}" class="text-lg font-bold">{{ $title }}</h2>
        <button type="button" class="cbt-button cbt-button-secondary" aria-label="Tutup" :disabled="{{ $closeDisabled }}" @click="$el.closest('dialog').close()" autofocus>×</button>
    </div>
    {{ $slot }}
</dialog>
