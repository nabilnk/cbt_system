@extends('layouts.staff')
@section('title','Detail Versi Soal')
@section('page-title','Bank Soal')
@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="text-2xl font-bold">{{ $version->title }} · V{{ $version->version_number }}</h1><p class="cbt-muted text-sm">{{ $question->type->label() }} · {{ $version->status->label() }}</p></div>
        <a class="cbt-button cbt-button-secondary" href="{{ route($routePrefix.'.versions.index',$question->id) }}">Riwayat Versi</a>
    </div>
    <x-ui.card title="Isi Soal">
        <div class="space-y-4 cbt-rich-content">
            @if ($stimulusHtml !== null)
                <section class="space-y-2"><h2 class="font-semibold">{{ $stimulus->title ?? 'Stimulus' }}</h2>{{ $stimulusHtml }}</section>
            @endif
            {{ $preview['prompt'] }}
            @foreach ($version->options as $option)
                <section class="rounded-lg border p-3" style="border-color: var(--cbt-border)">
                    <p class="cbt-muted text-xs">{{ match($option->group_key){'choice'=>'Pilihan','item'=>'Item','target'=>'Target',default=>'Opsi'} }} {{ (int)substr($option->option_key,-2) }}</p>
                    {{ $preview[$option->option_key] }}
                </section>
            @endforeach
        </div>
    </x-ui.card>
    @php($scoring = $version->scoring_config ?? [])
    @if ($scoring !== [])
        <x-ui.card title="Kunci Jawaban dan Penilaian">
            <div class="space-y-3 text-sm">
                @if($question->type->usesOptions())
                    <p>Metode: {{ \App\Enums\QuestionCreditMethod::tryFrom($scoring['method'] ?? '')?->label() ?? '-' }}</p>
                    @foreach($scoring['correct_option_keys'] ?? [] as $key)
                        <p>Jawaban benar: {{ $version->options->firstWhere('option_key',$key)?->content ?? '-' }}</p>
                    @endforeach
                    @foreach($scoring['correct_pairs'] ?? [] as $key=>$target)
                        <p>{{ $version->options->firstWhere('option_key',$key)?->content ?? '-' }} → {{ $version->options->firstWhere('option_key',$target)?->content ?? '-' }}</p>
                    @endforeach
                @elseif($question->type->value === 'short_answer')
                    <p>{{ ($scoring['case_sensitive']??false) ? 'Bedakan huruf besar/kecil' : 'Abaikan perbedaan huruf besar/kecil' }}</p>
                    @foreach($scoring['accepted_answers'] ?? [] as $answer)
                        <p>{{ $answer['text'] }} — {{ $answer['credit_percent'] }}%</p>
                    @endforeach
                @else
                    <p class="whitespace-pre-wrap">{{ $scoring['guidance'] ?? '-' }}</p>
                    @foreach($scoring['criteria'] ?? [] as $criterion)
                        <p>{{ $criterion['description'] }} — {{ $criterion['max_points'] }} poin</p>
                    @endforeach
                @endif
            </div>
        </x-ui.card>
    @endif
</div>
@endsection