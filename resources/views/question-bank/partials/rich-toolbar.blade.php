<div class="flex flex-wrap items-center gap-2 mb-3" role="toolbar" aria-label="Format isi soal">
    <button type="button" class="cbt-button cbt-button-secondary" @click="wrap('**', '**', 'Teks tebal')" title="Tebal"><strong>B</strong></button>
    <button type="button" class="cbt-button cbt-button-secondary" @click="wrap('*', '*', 'Teks miring')" title="Miring"><em>I</em></button>
    <button type="button" class="cbt-button cbt-button-secondary" @click="wrap('__', '__', 'Garis bawah')" title="Garis bawah"><u>U</u></button>
    <button type="button" class="cbt-button cbt-button-secondary" @click="insertBlock('- Item pertama\n- Item kedua')">Daftar</button>
    <button type="button" class="cbt-button cbt-button-secondary" @click="insertBlock('1. Item pertama\n2. Item kedua')">Nomor</button>
    <button type="button" class="cbt-button cbt-button-secondary" @click="insertBlock('| Kolom A | Kolom B |\n| Data A | Data B |')">Tabel</button>
    <button type="button" class="cbt-button cbt-button-secondary" @click="insertBlock('::math x^2 + y^2 = z^2')">Rumus</button>
    @if ($mediaFiles->isNotEmpty())
        <select x-ref="media" class="cbt-input" aria-label="Pilih gambar">
            @foreach ($mediaFiles as $file)
                <option value="{{ $file->id }}">Gambar #{{ $file->id }}</option>
            @endforeach
        </select>
        <button type="button" class="cbt-button cbt-button-secondary" @click="insertImage($refs.media.value)">Sisipkan Gambar</button>
    @endif
</div>