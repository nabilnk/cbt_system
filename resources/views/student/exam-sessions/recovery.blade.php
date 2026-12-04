@extends('layouts.student')
@section('title','Pemulihan Akses - '.auth()->user()->school->displayAppName())
@section('page-title','Pemulihan Akses')
@section('content')
<div class="mx-auto max-w-3xl space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="text-2xl font-bold">Pemulihan Akses</h1><p class="cbt-muted text-sm">{{ $record['name'] }}</p></div>
        <a class="cbt-button cbt-button-secondary" href="{{ route('student.exam-sessions.show',$record['id']) }}">Kembali</a>
    </div>
    @if($errors->any())
        <div role="alert" class="rounded-xl border border-red-500/50 p-4 text-sm text-red-600 dark:text-red-400">
            @foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach
        </div>
    @endif
    <x-ui.card title="Ajukan Pemulihan">
        <p class="cbt-muted mb-4 text-sm">Ajukan dari komputer yang akan digunakan. Tunjukkan referensi kepada pengawas agar identitas Anda dapat diperiksa. Jangan keluar dari akun selama proses ini.</p>
        <form method="POST" action="{{ route('student.exam-sessions.recovery.store',$record['id']) }}" class="space-y-3">
            @csrf
            <div class="cbt-field"><label class="cbt-field-label" for="recovery-reason">Alasan</label>
                <textarea class="cbt-input" id="recovery-reason" name="reason" rows="3" maxlength="500" required></textarea></div>
            <x-ui.button type="submit">Ajukan Pemulihan</x-ui.button>
        </form>
    </x-ui.card>
    <x-ui.card title="Permintaan dari Browser Ini">
        @forelse($requests as $item)
            <div class="rounded-lg border border-gray-200 p-3 mb-3 dark:border-gray-700">
                <p class="cbt-muted text-xs">Referensi permintaan</p><p class="font-mono font-semibold break-all">{{ $item['reference'] }}</p>
                <p class="mt-2 text-sm">{{ ['pending'=>'Menunggu persetujuan','approved'=>'Disetujui','rejected'=>'Ditolak','superseded'=>'Digantikan','expired'=>'Kedaluwarsa'][$item['status']] }}</p>
                <p class="cbt-muted text-xs">Berlaku hingga {{ $item['expires_at'] }} {{ $record['timezone'] }}</p>
                @if($item['decision_reason'])<p class="mt-2 text-sm break-words">{{ $item['decision_reason'] }}</p>@endif
            </div>
        @empty
            <p class="cbt-muted text-sm">Belum ada permintaan dari browser ini.</p>
        @endforelse
        <a class="cbt-button cbt-button-secondary" href="{{ route('student.exam-sessions.recovery',$record['id']) }}">Perbarui Status</a>
    </x-ui.card>
</div>
@endsection