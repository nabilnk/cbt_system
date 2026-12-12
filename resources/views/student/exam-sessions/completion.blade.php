@extends('layouts.student')
@section('title', 'Penyelesaian Sesi - ' . auth()->user()->school->displayAppName())
@section('page-title', 'Penyelesaian Sesi')
@section('content')
    <div class="mx-auto max-w-4xl space-y-5">
        <h1 class="text-2xl font-bold">{{ $record['name'] }}</h1>
        @if($errors->any())
            <div role="alert" class="rounded-xl border border-red-500/50 p-4 text-sm text-red-600 dark:text-red-400">
                @foreach($errors->all() as $message)
                <p>{{ $message }}</p>@endforeach
            </div>
        @endif
        <x-ui.card title="Status Ujian">
            @foreach($record['exams'] as $exam)
                <div
                    class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 py-3 dark:border-gray-700">
                    <div>
                        <p class="font-semibold">{{ $exam['position'] }}. {{ $exam['title'] }}</p>
                        @if($exam['submitted_at'])
                        <p class="cbt-muted text-xs">{{ $exam['submitted_at'] }} · {{ $record['timezone'] }}</p>@endif
                    </div>
                    <x-ui.badge
                        :variant="in_array($exam['status'], ['submitted', 'auto_submitted'], true) ? 'success' : 'neutral'">{{ ['not_started' => 'Belum dimulai', 'prepared' => 'Persiapan', 'practice' => 'Latihan', 'practice_completed' => 'Latihan selesai', 'in_progress' => 'Sedang berlangsung', 'submitted' => 'Dikumpulkan', 'auto_submitted' => 'Dikumpulkan otomatis'][$exam['status']] ?? 'Perlu diperiksa' }}</x-ui.badge>
                </div>
            @endforeach
        </x-ui.card>
        @if($record['complete'])
            <x-ui.card title="Seluruh Ujian Selesai">
                <p>Seluruh ujian dalam sesi ini telah dikumpulkan. Terima kasih telah mengikuti ujian.</p>
                <a class="cbt-button cbt-button-primary mt-3" href="{{ route('student.dashboard') }}">Kembali ke Ujian Saya</a>
            </x-ui.card>
        @elseif($record['current']['due'])
            <x-ui.card title="Waktu Ujian Berakhir">
                <p class="text-sm">Jawaban yang telah tersimpan akan dikumpulkan. Periksa status jika proses belum selesai.</p>
                <form method="POST" action="{{ route('student.exam-sessions.main.submit', $record['session_id']) }}"
                    class="mt-3">
                    @csrf
                    <input type="hidden" name="attempt_id" value="{{ $record['current']['attempt_id'] }}">
                    <input type="hidden" name="revision" value="{{ $record['current']['revision'] }}">
                    <input type="hidden" name="intent" value="timeout">
                    <input type="hidden" name="confirm" value="1">
                    <x-ui.button type="submit">Periksa dan Selesaikan Ujian</x-ui.button>
                </form>
            </x-ui.card>
        @elseif(!$record['open'])
            <x-ui.card title="Sesi Tidak Terbuka">
                <p>Jadwal tidak tersedia. Ujian yang belum dimulai tidak tercatat sebagai telah dikumpulkan. Hubungi pengawas.
                </p>
            </x-ui.card>
        @elseif($record['eligibility_blocked'] ?? false)
            <x-ui.card title="Persiapan Belum Tersedia">
                <p class="text-sm">Anda belum dapat memulai ujian saat ini. Hubungi pengawas untuk memeriksa kembali persyaratan
                    ujian.</p>
            </x-ui.card>
        @elseif($record['current']['attempt_id'] !== null)
            <x-ui.card title="Lanjutkan Ujian">
                <a class="cbt-button cbt-button-primary"
                    href="{{ route('student.exam-sessions.attempt', $record['session_id']) }}">Lanjutkan Ujian Saat Ini</a>
                        </x-ui.card>
        @elseif($record['can_prepare'])
            <x-ui.card title="Persiapan Ujian Berikutnya">
                <p class="text-sm">Anda akan memasuki persiapan ujian berikutnya. Jika latihan diaktifkan, selesaikan latihan terlebih dahulu.
                </p>
                <a class="cbt-button cbt-button-primary mt-3"
                    href="{{ route('student.exam-sessions.preparation', $record['session_id']) }}">Lanjut ke Persiapan</a>
            </x-ui.card>
        @else
            <x-ui.card title="Waktu Tersisa Tidak Cukup">
                <p>Hubungi pengawas untuk mendapatkan arahan. Ujian berikutnya tidak dapat dimulai saat ini.</p>
            </x-ui.card>
        @endif
        <a class="cbt-button cbt-button-secondary"
            href="{{ route('student.exam-sessions.show', $record['session_id']) }}">Kembali ke Detail Sesi</a>
    </div>
@endsection