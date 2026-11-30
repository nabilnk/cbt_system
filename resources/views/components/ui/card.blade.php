@props(['title' => null])

<section {{ $attributes->class(['cbt-card']) }}>

    @if ($title)

        <h2 class="mb-4 text-base font-semibold">
            {{ $title }}
        </h2>

    @endif

    {{ $slot }}

</section>