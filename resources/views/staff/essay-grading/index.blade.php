@extends('layouts.staff')
@section('title','Koreksi Uraian - '.auth()->user()->school->displayAppName())
@section('page-title','Koreksi Uraian')
@section('content')
<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-bold">Koreksi Uraian</h1>
        <p class="cbt-muted text-sm">Periksa jawaban uraian dari sesi yang telah berakhir sesuai kewenangan Anda.</p>
    </div>
    <x-ui.card title="Filter koreksi">
        <form method="GET" action="{{ route($prefix.'index') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div><label for="session" class="cbt-field-label">Sesi</label>
                <select id="session" name="session" class="cbt-input w-full">
                    <option value="">Semua sesi</option>
                    @foreach($sessions as $s)
                        <option value="{{ $s->id }}" @selected((string)($filters['session'] ?? '') === (string)$s->id)>{{ $s->name }}</option>
                    @endforeach
                </select>
            </div>
            <div><label for="exam" class="cbt-field-label">Ujian</label>
                <select id="exam" name="exam" class="cbt-input w-full">
                    <option value="">Semua ujian</option>
                    @foreach($exams as $exam)
                        <option value="{{ $exam->id }}" @selected((string)($filters['exam'] ?? '') === (string)$exam->id)>{{ $exam->title }}</option>
                    @endforeach
                </select>
            </div>
            <div><label for="search" class="cbt-field-label">Peserta</label>
                <input id="search" name="search" class="cbt-input w-full" maxlength="100" value="{{ $filters['search'] ?? '' }}" placeholder="Nama, NISN, atau nomor peserta">
            </div>
            <div><label for="status" class="cbt-field-label">Status</label>
                <select id="status" name="status" class="cbt-input w-full">
                    <option value="">Semua status</option>
                    <option value="pending" @selected(($filters['status'] ?? '') === 'pending')>Perlu koreksi</option>
                    <option value="completed" @selected(($filters['status'] ?? '') === 'completed')>Selesai dikoreksi</option>
                </select>
            </div>
            <div class="flex flex-wrap gap-2 sm:col-span-2 lg:col-span-4">
                <x-ui.button type="submit">Terapkan Filter</x-ui.button>
                <a href="{{ route($prefix.'index') }}" class="cbt-button">Reset</a>
            </div>
        </form>
    </x-ui.card>
    <x-ui.card title="Daftar peserta">
        @forelse($attempts as $a)
            <div class="flex flex-wrap items-center justify-between gap-3 border-b py-4" style="border-color:var(--cbt-border)">
                <div class="min-w-0">
                    <p class="font-semibold break-words">{{ $a->student_name }} · {{ $a->class_grade }} {{ $a->class_name }}</p>
                    <p class="cbt-muted text-sm">{{ $a->nisn ?? $a->participant_number ?? '—' }} · {{ $a->exam_title }} · {{ $a->session_name }}</p>
                    <p class="cbt-muted text-sm">{{ $a->graded_count }}/{{ $a->essay_count }} uraian dikoreksi</p>
                    @if((int)$a->graded_count === (int)$a->essay_count)
                        <p class="text-sm font-medium text-green-600 dark:text-green-400">Selesai dikoreksi</p>
                    @else
                        <p class="text-sm font-medium text-amber-600 dark:text-amber-400">Perlu koreksi</p>
                    @endif
                </div>
                <a href="{{ route($prefix.'show',$a->id) }}" class="cbt-button cbt-button-primary">Buka Koreksi</a>
            </div>
        @empty
            <x-ui.empty-state title="Belum ada jawaban untuk dikoreksi" description="Jawaban uraian yang memenuhi ketentuan akan tampil di sini." icon="clipboard" />
        @endforelse
        <div class="mt-4">{{ $attempts->links() }}</div>
    </x-ui.card>
</div>
@endsection
