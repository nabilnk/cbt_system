@props(['paginator'])

@if ($paginator->hasPages())

    <div class="mt-5 flex flex-wrap items-center justify-between gap-3">

        <p class="cbt-muted text-xs">
            Menampilkan {{ $paginator->firstItem() }}
            – {{ $paginator->lastItem() }}
            dari {{ $paginator->total() }} data
        </p>

        <div class="flex items-center gap-2">

            @if ($paginator->onFirstPage())

                <x-ui.button variant="secondary" disabled>
                    Sebelumnya
                </x-ui.button>

            @else

                <a
                    href="{{ $paginator->previousPageUrl() }}"
                    class="cbt-button cbt-button-secondary"
                >
                    Sebelumnya
                </a>

            @endif

            <span class="cbt-muted px-2 text-sm">
                {{ $paginator->currentPage() }}
                / {{ $paginator->lastPage() }}
            </span>

            @if ($paginator->hasMorePages())

                <a
                    href="{{ $paginator->nextPageUrl() }}"
                    class="cbt-button cbt-button-secondary"
                >
                    Selanjutnya
                </a>

            @else

                <x-ui.button variant="secondary" disabled>
                    Selanjutnya
                </x-ui.button>

            @endif

        </div>

    </div>

@endif