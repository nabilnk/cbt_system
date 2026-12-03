<x-ui.card title="Publikasi Soal">
    <div class="space-y-3">
        <p class="text-sm">Versi {{ $version->version_number }} · {{ $version->status->label() }}</p>
        @if ($version->isDraft())
            <p class="cbt-muted text-sm">Periksa isi soal, kunci jawaban, dan pratinjau sebelum memublikasikan.</p>
            <form method="POST" action="{{ route($routePrefix.'.publish',$question->id) }}" class="space-y-3">
                @csrf
                @include('question-bank.partials.revision-token')
                <input type="hidden" name="version_id" value="{{ $version->id }}">
                <label class="flex gap-2 text-sm items-start"><input type="checkbox" required class="mt-1"> Saya telah memeriksa isi soal dan pengaturan jawaban.</label>
                <x-ui.button type="submit">Publikasikan Soal</x-ui.button>
            </form>
        @else
            <p class="cbt-muted text-sm">Versi publikasi tidak dapat diedit. Buat revisi untuk melakukan perubahan.</p>
            <form method="POST" action="{{ route($routePrefix.'.revise',$question->id) }}">
                @csrf
                @include('question-bank.partials.revision-token')
                <x-ui.button type="submit" variant="secondary">Buat Draft Revisi</x-ui.button>
            </form>
        @endif
        @error('question')<p class="cbt-field-error">{{ $message }}</p>@enderror
        @error('version_id')<p class="cbt-field-error">{{ $message }}</p>@enderror
        <a class="cbt-button cbt-button-secondary" href="{{ route($routePrefix.'.versions.index',$question->id) }}">Riwayat Versi</a>
    </div>
</x-ui.card>