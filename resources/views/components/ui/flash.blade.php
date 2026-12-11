@props(['showValidation' => true])

@if (session('success') || session('status'))

    <div
        class="cbt-flash cbt-flash-success"
        role="status"
        x-data="{ visible: true }"
        x-show="visible"
        x-transition
    >

        <div class="flex items-center gap-2">

            <x-icon name="check" :size="18" />

            <span>
                {{ session('success') ?? session('status') }}
            </span>

        </div>

        <button
            type="button"
            x-on:click="visible = false"
            aria-label="Tutup notifikasi"
        >
            <x-icon name="close" :size="18" />
        </button>

    </div>

@endif

@if (session('error') || ($showValidation && $errors->any()))

    <div
        class="cbt-flash cbt-flash-error"
        role="alert"
        x-data="{ visible: true }"
        x-show="visible"
    >

        <div>

            @if (session('error'))

                {{ session('error') }}

            @else

                <strong>
                    Data belum dapat diproses.
                </strong>

                <ul class="mt-1 list-disc pl-5">

                    @foreach ($errors->all() as $error)

                        <li>{{ $error }}</li>

                    @endforeach

                </ul>

            @endif

        </div>

        <button
            type="button"
            x-on:click="visible = false"
            aria-label="Tutup notifikasi"
        >
            <x-icon name="close" :size="18" />
        </button>

    </div>

@endif
