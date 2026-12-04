@extends('layouts.staff')
@section('title','Detail Versi Paket - '.auth()->user()->school->displayAppName())
@section('page-title','Paket Ujian')
@section('content')
@php
    $config=$version->exam_config??[];
    $practice=$version->practice_config??[];
    $yesNo=fn($key)=>array_key_exists($key,$config)?($config[$key]?'Ya':'Tidak'):'—';
    $submitLabels=['flexible'=>'Bebas','minimum'=>'Waktu minimum','blocking'=>'Waktu penuh'];
    $navigationLabels=['free'=>'Bebas','sequential'=>'Berurutan'];
    $weightLabels=['equal'=>'Sama rata','by_type'=>'Per jenis soal','per_question'=>'Per soal'];
@endphp
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="text-2xl font-bold">{{ $version->title }} · V{{ $version->version_number }}</h1><p class="cbt-muted text-sm">{{ $package->period->name }} · {{ $package->subject->name }}</p></div>
        <a class="cbt-button cbt-button-secondary" href="{{ route('admin.exam-packages.versions.index',$package->id) }}">Riwayat Versi</a>
    </div>
    <x-ui.card title="Informasi Ujian">
        <x-ui.badge :variant="$version->isDraft()?'warning':'success'">{{ $version->isDraft()?'Draft':'Dipublikasikan' }}</x-ui.badge>
        <p class="mt-3 whitespace-pre-wrap">{{ $version->description??'Tidak ada deskripsi.' }}</p>
    </x-ui.card>
    <x-ui.card title="Pengaturan Ujian">
        @if($version->exam_config!==null)
        <dl class="grid gap-3 sm:grid-cols-2">
            <div><dt class="cbt-muted text-xs">Durasi</dt><dd>{{ $config['duration_minutes']??'—' }} menit</dd></div>
            <div><dt class="cbt-muted text-xs">Aturan pengumpulan</dt><dd>{{ $submitLabels[$config['submit_mode']??'']??'—' }} @if(($config['submit_mode']??null)==='minimum') ({{ $config['minimum_submit_minutes'] }} menit) @endif</dd></div>
            <div><dt class="cbt-muted text-xs">Navigasi</dt><dd>{{ $navigationLabels[$config['navigation_mode']??'']??'—' }}</dd></div>
            <div><dt class="cbt-muted text-xs">Penilaian</dt><dd>{{ ['regular'=>'Reguler','response_based'=>'Berbasis respons peserta'][$config['scoring_mode']??'']??'—' }}</dd></div>
            <div><dt class="cbt-muted text-xs">Bobot</dt><dd>{{ $weightLabels[$config['weight_mode']??'']??'—' }}</dd></div>
            <div><dt class="cbt-muted text-xs">Acak soal / jawaban</dt><dd>{{ $yesNo('shuffle_questions') }} / {{ $yesNo('shuffle_answers') }}</dd></div>
            <div><dt class="cbt-muted text-xs">Tampilkan hasil</dt><dd>{{ $yesNo('show_result') }}</dd></div>
            <div><dt class="cbt-muted text-xs">Toleransi pelanggaran</dt><dd>{{ $config['violation_tolerance']??'—' }}</dd></div>
            <div><dt class="cbt-muted text-xs">Fullscreen / satu perangkat / desktop</dt><dd>{{ $yesNo('fullscreen_required') }} / {{ $yesNo('single_active_device') }} / {{ $yesNo('desktop_only') }}</dd></div>
            <div><dt class="cbt-muted text-xs">Kelas</dt><dd>{{ $version->targetClasses->map(fn($c)=>$c->displayName())->join(', ') ?: '—' }}</dd></div>
        </dl>
        @if(($config['weight_mode']??null)==='by_type')
        <dl class="mt-4 grid gap-3 sm:grid-cols-2">@foreach(\App\Enums\QuestionType::cases() as $type)<div><dt class="cbt-muted text-xs">{{ $type->label() }}</dt><dd>{{ $config['type_weights'][$type->value]??0 }}%</dd></div>@endforeach</dl>
        @endif
        @else<p class="cbt-muted text-sm">Pengaturan belum tersedia.</p>@endif
    </x-ui.card>
    <x-ui.card title="Soal Ujian Utama">
        @if($version->questionAssignments->isEmpty())<p class="cbt-muted text-sm">Belum ada soal.</p>@else
        <x-ui.table><thead><tr><th>No.</th><th>Soal</th><th>Jenis</th><th>Versi</th><th>Bobot</th><th>Aksi</th></tr></thead><tbody>
        @foreach($version->questionAssignments as $row)
            <tr><td>{{ $row->position }}</td><td>{{ $row->questionVersion->title }}</td><td>{{ $row->questionVersion->question->type->label() }}</td><td>V{{ $row->questionVersion->version_number }}</td><td>{{ ($config['weight_mode']??null)==='per_question'?$row->weight_points:'—' }}</td><td><a class="cbt-button cbt-button-secondary" href="{{ route('admin.questions.versions.show',[$row->questionVersion->question_id,$row->question_version_id]) }}">Lihat</a></td></tr>
        @endforeach
        </tbody></x-ui.table>@endif
    </x-ui.card>
    <x-ui.card title="Latihan dan Petunjuk">
        <p class="text-sm">Durasi: {{ $practice['duration_minutes']??'—' }} menit</p>
        <p class="my-3 whitespace-pre-wrap">{{ $practice['instructions']??'Belum ada petunjuk.' }}</p>
        @if($version->practiceAssignments->isEmpty())<p class="cbt-muted text-sm">Belum ada soal latihan.</p>@else
        <x-ui.table><thead><tr><th>No.</th><th>Soal</th><th>Jenis</th><th>Versi</th><th>Aksi</th></tr></thead><tbody>
        @foreach($version->practiceAssignments as $row)
            <tr><td>{{ $row->position }}</td><td>{{ $row->questionVersion->title }}</td><td>{{ $row->questionVersion->question->type->label() }}</td><td>V{{ $row->questionVersion->version_number }}</td><td><a class="cbt-button cbt-button-secondary" href="{{ route('admin.questions.versions.show',[$row->questionVersion->question_id,$row->question_version_id]) }}">Lihat</a></td></tr>
        @endforeach
        </tbody></x-ui.table>@endif
    </x-ui.card>
</div>
@endsection