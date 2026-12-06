<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Publikasi Hasil Ujian</title>@vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="bg-slate-100 text-slate-900 dark:bg-slate-950 dark:text-slate-100">
    <main class="mx-auto max-w-2xl p-6 space-y-6">
        <h1 class="text-2xl font-semibold">Publikasi Hasil Ujian</h1>
        <a class="underline" href="{{ route('results.report') }}">Laporan nilai</a>
        @if(session('status'))
        <p role="status">{{ session('status') }}</p>@endif
        @if($errors->any())
            <div role="alert">@foreach($errors->all() as $error)
            <p>{{ $error }}</p>@endforeach
        </div>@endif
        <form method="POST" action="{{ route('results.publication.preview') }}" class="space-y-4 rounded-xl border p-5">
            @csrf
            @foreach(['period' => 'ID Periode', 'package' => 'ID Paket', 'version' => 'ID Versi'] as $field => $label)
                <label class="block">{{ $label }}<input class="block w-full rounded border p-2" type="number" min="1"
                        required name="{{ $field }}" value="{{ old($field, $scope[$field] ?? '') }}"></label>
            @endforeach
            <button class="rounded bg-blue-700 px-4 py-2 text-white" type="submit">Periksa kesiapan</button>
            <button formaction="{{ route('results.publication.history') }}" class="rounded border px-4 py-2"
                type="submit">Riwayat publikasi</button>
        </form>
        <form method="POST" action="{{ route('results.publication.recalculate') }}"
            class="space-y-3 rounded-xl border p-5">
            @csrf
            <h2 class="font-semibold">Hitung ulang nilai</h2>
            @foreach(['period' => 'ID Periode', 'package' => 'ID Paket', 'version' => 'ID Versi'] as $field => $label)
                <label class="block">{{ $label }}<input class="block w-full rounded border p-2" type="number" min="1"
                        required name="{{ $field }}" value="{{ old($field, $scope[$field] ?? '') }}"></label>
            @endforeach
            <label class="block"><input type="checkbox" name="confirm" value="1" required> Saya mengonfirmasi
                penghitungan ulang.</label>
            <button class="rounded border px-4 py-2" type="submit">Hitung ulang</button>
        </form>
        @if($preview)
            <section class="rounded-xl border p-5 space-y-4">
                <h2 class="font-semibold">Konfirmasi publikasi</h2>
                <p>{{ $preview['count'] }} hasil peserta siap diperiksa untuk publikasi.</p>
                <form method="POST" action="{{ route('results.publication.publish') }}" class="space-y-4">
                    @csrf
                    @foreach($scope as $field => $value)<input type="hidden" name="{{ $field }}"
                    value="{{ $value }}">@endforeach
                    <input type="hidden" name="fingerprint" value="{{ $preview['fingerprint'] }}">
                    @if($preview['changed'])
                        <input type="hidden" name="previous_id" value="{{ $preview['previous_id'] }}">
                        <label class="block">Alasan publikasi ulang<textarea name="reason" required minlength="5"
                                maxlength="500" class="block w-full rounded border p-2"></textarea></label>
                    @elseif($preview['previous_id'])
                        <p>Hasil ini sudah dipublikasikan.</p>
                    @endif
                    <label class="block"><input type="checkbox" name="confirm" value="1" required> Saya mengonfirmasi
                        publikasi hasil ujian ini.</label>
                    <button class="rounded bg-blue-700 px-4 py-2 text-white"
                        type="submit">{{ $preview['changed'] ? 'Publikasikan ulang' : 'Publikasikan hasil' }}</button>
                </form>
            </section>
        @endif
    </main>
</body>

</html>