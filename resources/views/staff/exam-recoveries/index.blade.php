@extends('layouts.staff')
@section('title','Pemulihan Akses Ujian - '.auth()->user()->school->displayAppName())
@section('page-title','Pemulihan Akses Ujian')
@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="text-2xl font-bold">Pemulihan Akses Ujian</h1><p class="cbt-muted text-sm">Periksa identitas siswa dan cocokkan referensi pada komputer pengganti sebelum menyetujui.</p></div>
        <a class="cbt-button cbt-button-secondary" href="{{ route(auth()->user()->isAdmin()?'admin.dashboard':'teacher.dashboard') }}">Dashboard</a>
    </div>
    @if($errors->any())
        <div role="alert" class="rounded-xl border border-red-500/50 p-4 text-sm text-red-600 dark:text-red-400">
            @foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach
        </div>
    @endif
    @forelse($records as $item)
        @php($state = $item->effectiveStatus())
        <x-ui.card>
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div><p class="font-semibold">{{ $item->admission->student->name }}</p><p class="cbt-muted text-sm">NISN {{ $item->admission->student->nisn }} · {{ $item->admission->session->name }}</p></div>
                <x-ui.badge :variant="$state==='pending'?'warning':($state==='approved'?'success':'neutral')">{{ ['pending'=>'Menunggu','approved'=>'Disetujui','rejected'=>'Ditolak','superseded'=>'Digantikan','expired'=>'Kedaluwarsa'][$state] }}</x-ui.badge>
            </div>
            <div class="mt-3 space-y-1">
                <p class="text-sm">Referensi: <span class="font-mono font-semibold">{{ $item->reference }}</span></p>
                <p class="cbt-muted text-xs">Berlaku hingga {{ $item->expires_at->setTimezone($item->admission->session->timezone)->format('d/m/Y H:i:s') }} {{ $item->admission->session->timezone }}</p>
                <p class="whitespace-pre-wrap break-words text-sm">{{ $item->reason }}</p>
            </div>
            @if($state==='pending')
                <form method="POST" action="{{ route($prefix.'approve',$item->id) }}" class="mt-4 space-y-3">
                    @csrf
                    <div class="cbt-field"><label class="cbt-field-label" for="reason-{{ $item->id }}">Alasan keputusan</label><textarea class="cbt-input" id="reason-{{ $item->id }}" name="reason" maxlength="500" rows="2" required></textarea></div>
                    <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="confirm" value="1" required> Saya telah memeriksa permintaan dan memahami keputusan ini.</label>
                    <div class="flex flex-wrap gap-2">
                        <button type="submit" class="cbt-button cbt-button-primary">Setujui Pemindahan</button>
                        <button type="submit" formaction="{{ route($prefix.'reject',$item->id) }}" class="cbt-button cbt-button-secondary">Tolak</button>
                    </div>
                </form>
            @elseif($item->decided_at)
                <p class="cbt-muted mt-3 text-xs">{{ $item->decider?->name }} · {{ $item->decided_at->setTimezone($item->admission->session->timezone)->format('d/m/Y H:i:s') }}</p>
                <p class="break-words text-sm">{{ $item->decision_reason }}</p>
            @endif
        </x-ui.card>
    @empty
        <x-ui.card><x-ui.empty-state title="Belum ada permintaan pemulihan" description="Permintaan siswa akan ditampilkan sesuai kewenangan Anda." icon="clipboard" /></x-ui.card>
    @endforelse
    <div>{{ $records->links() }}</div>
</div>
@endsection