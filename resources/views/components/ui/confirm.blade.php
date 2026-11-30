@props([
    'action',
    'method' => 'DELETE',
    'title' => 'Konfirmasi tindakan',
    'message' => 'Apakah Anda yakin ingin melanjutkan?',
    'confirmLabel' => 'Ya, lanjutkan',
    'triggerLabel' => 'Hapus',
])

<div x-data="{}" class="inline-block">

    <x-ui.button
        variant="danger"
        x-on:click="$refs.dialog.showModal()"
    >

        {{ $triggerLabel }}

    </x-ui.button>

    <dialog
        x-ref="dialog"
        class="cbt-dialog"
        aria-label="{{ $title }}"
    >

        <h2 class="text-lg font-semibold">
            {{ $title }}
        </h2>

        <p class="cbt-muted mt-3 text-sm leading-relaxed">
            {{ $message }}
        </p>

        <div class="cbt-dialog-actions">

            <x-ui.button
                variant="secondary"
                x-on:click="$refs.dialog.close()"
            >
                Batal
            </x-ui.button>

            <form
                method="POST"
                action="{{ $action }}"
            >

                @csrf

                @if (strtoupper($method) !== 'POST')

                    @method($method)

                @endif

                <x-ui.button
                    type="submit"
                    variant="danger"
                >
                    {{ $confirmLabel }}
                </x-ui.button>

            </form>

        </div>

    </dialog>

</div>