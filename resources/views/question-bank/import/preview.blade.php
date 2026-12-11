@extends('layouts.staff')
@section('title', 'Pratinjau Import - '.auth()->user()->school->displayAppName())
@section('page-title', 'Import Bank Soal')
@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div><h1 class="text-2xl font-bold">3. Pratinjau Import</h1><p class="cbt-muted text-sm mt-1">{{ $subject->name }} — Periksa isi soal dan kunci jawaban.</p></div>
        <a class="cbt-button cbt-button-secondary" href="{{ route($routePrefix.'.import.index') }}">Kembali</a>
    </div>
    <x-ui.card>
        <div class="grid grid-cols-3 gap-4">
            <div><p class="cbt-muted text-xs">Total Soal</p><p class="text-2xl font-bold">{{ $total }}</p></div>
            <div><p class="cbt-muted text-xs">Valid</p><p class="text-2xl font-bold">{{ $validCount }}</p></div>
            <div><p class="cbt-muted text-xs">Perlu Diperbaiki</p><p class="text-2xl font-bold">{{ $total - $validCount }}</p></div>
        </div>
    </x-ui.card>
    @foreach ($rows as $row)
        <x-ui.card :title="$row['key'].($row['title'] ? ' — '.$row['title'] : '')">
            @if ($row['errors'])
                <x-ui.badge variant="danger">Perlu Diperbaiki</x-ui.badge>
                <p class="cbt-muted mt-2 text-sm">{{ implode(' ? ', $row['locations']) }}</p>
                <div class="mt-3 space-y-1 text-sm" role="alert">@foreach ($row['errors'] as $message)<p>{{ $message }}</p>@endforeach</div>
            @else
                @php $c = $row['configuration']; @endphp
                <div class="flex items-center gap-3"><x-ui.badge variant="success">Valid</x-ui.badge><span class="cbt-muted text-sm">{{ \App\Enums\QuestionType::from($row['type'])->label() }}</span></div>
                <p class="mt-4 whitespace-pre-wrap break-words font-medium">{{ $row['prompt'] }}</p>
                @if (isset($c['method']))
                    <p class="cbt-muted mt-2 text-xs">Penskoran: {{ ['all_or_nothing'=>'Benar penuh','proportional'=>'Proporsional','half_credit'=>'Kredit setengah'][$c['method']] }}</p>
                @endif
                @if (isset($c['items']))
                    <div class="mt-3 space-y-2 text-sm">
                        @foreach ($c['items'] as $item)
                            <p class="whitespace-pre-wrap break-words">{{ isset($item['target']) ? $loop->iteration : chr(64 + $loop->iteration) }}. {{ $item['content'] }} — <strong>{{ isset($item['target']) ? $c['targets'][$item['target']] : ($item['correct'] === '1' ? 'Benar' : 'Salah') }}</strong></p>
                        @endforeach
                        @if (isset($c['targets']))<p class="cbt-muted">Pilihan pasangan: {{ implode(' · ', $c['targets']) }}</p>@endif
                    </div>
                @endif
                @if (isset($c['alternatives']))
                    <p class="cbt-muted mt-3 text-xs">Kunci Jawaban · {{ $c['case_sensitive'] === '1' ? 'Huruf besar/kecil dibedakan' : 'Huruf besar/kecil diabaikan' }}</p>
                    @foreach ($c['alternatives'] as $answer)<p class="text-sm break-words">{{ $answer['text'] }} — {{ $answer['credit_percent'] }}%</p>@endforeach
                @endif
                @if (isset($c['criteria']))
                    @if ($c['guidance'])<p class="cbt-muted mt-3 text-xs">Pedoman Jawaban</p><p class="text-sm whitespace-pre-wrap break-words">{{ $c['guidance'] }}</p>@endif
                    <p class="cbt-muted mt-3 text-xs">Rubrik Penilaian</p>
                    @foreach ($c['criteria'] as $criterion)<p class="text-sm break-words">{{ $criterion['description'] }} — {{ $criterion['max_points'] }} poin</p>@endforeach
                @endif
                @if ($row['stimulus'])<p class="cbt-muted mt-3 text-xs">Stimulus: {{ $row['stimulus'] }}</p>@endif
                @if ($row['stimulusText'])<p class="text-sm whitespace-pre-wrap break-words">{{ $row['stimulusText'] }}</p>@endif
                @if ($row['images'])<p class="cbt-muted mt-2 text-xs">{{ $row['images'] }} gambar terdeteksi. Lihat gambar pada Format & Media setelah disimpan.</p>@endif
            @endif
        </x-ui.card>
    @endforeach
    <x-ui.card>
        @if ($valid)
            <form method="POST" action="{{ route($routePrefix.'.import.commit') }}" class="flex flex-wrap items-center justify-between gap-3" x-data="{busy:false}" @submit="busy=true">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <p class="cbt-muted text-sm">{{ $total }} soal akan disimpan sebagai draft. Pratinjau berlaku selama 15 menit.</p>
                <x-ui.button type="submit" x-bind:disabled="busy">Simpan Semua Draft</x-ui.button>
            </form>
        @else
            <p class="text-sm">Perbaiki seluruh soal yang belum valid pada dokumen, kemudian unggah kembali.</p>
            <a href="{{ route($routePrefix.'.import.index') }}" class="cbt-button cbt-button-secondary mt-3">Unggah Ulang</a>
        @endif
    </x-ui.card>
</div>
@endsection