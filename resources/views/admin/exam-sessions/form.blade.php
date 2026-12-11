@extends('layouts.staff')
@php
    $editing = $record !== null;
    $editable = !$editing || $record->isDraft();
    $savedRefs = $editing ? $record->exams->map(fn($r) => (string) $r->exam_version_id . ':' . $r->planned_revision)->all() : [''];
    $rawRefs = old('version_refs', $savedRefs);
    $refs = is_array($rawRefs) ? array_slice(array_values(array_filter($rawRefs, 'is_string')), 0, 10) : [''];
    if ($refs === [])
        $refs = [''];
    $replayingForm = session()->hasOldInput('version_refs') || session()->hasOldInput('enrollment_mode');
    $chosenClasses = old('class_ids', $editing && !$replayingForm ? $record->targetClasses->pluck('id')->all() : []);
    $chosenTeachers = old('supervisor_ids', $editing ? $record->supervisors->pluck('id')->all() : []);
    $chosenClasses = is_array($chosenClasses) ? array_map('strval', array_filter($chosenClasses, 'is_scalar')) : [];
    $chosenTeachers = is_array($chosenTeachers) ? array_map('strval', array_filter($chosenTeachers, 'is_scalar')) : [];
    $independent = $period?->isIndependent() === true;
    $timingMode = old('timing_mode', $record?->timing_mode ?? 'scheduled');
    $mode = $independent ? 'selected' : old('enrollment_mode', $record?->enrollment_mode ?? 'all');
    if (!in_array($mode, ['all', 'selected'], true))
        $mode = 'all';
    $chosenStudents = old('student_ids', $editing ? $record->participants->pluck('student_id')->all() : []);
    $chosenStudents = is_array($chosenStudents) ? array_map('strval', array_filter($chosenStudents, 'is_scalar')) : [];
    $catalog = $versions->map(fn($v) => [
        'ref' => $v->id . ':' . $v->draft_revision,
        'label' => $v->title . ' · V' . $v->version_number . ' · ' . $v->examPackage->subject->name . ' · ' . ($v->isDraft() ? 'Draft' : 'Publikasi'),
        'classIds' => $v->targetClasses->pluck('id')->map(fn($id) => (string) $id)->all(),
        'minutes' => (int) ($v->exam_config['duration_minutes'] ?? 0) + (int) ($v->practice_config['duration_minutes'] ?? 0)
    ])->values()->all();
    $formState = [
        'refs' => $refs, 'catalog' => $catalog,
        'availableClassIds' => $classes->pluck('id')->map(fn($id) => (string) $id)->all(),
        'classIds' => $chosenClasses, 'mode' => $mode, 'studentIds' => $chosenStudents,
        'hasClassError' => $errors->has('class_ids') || $errors->has('class_ids.*'),
        'independent' => $independent, 'timingMode' => $timingMode,
    ];
    $stale = $editing && $record->exams->contains(fn($r) => $r->planned_revision !== $r->examVersion->draft_revision);
    $inlineErrors = $editable && $period ? ['name', 'token_ttl_minutes', ...($editing ? [] : ['code'])] : [];
    $summaryErrors = collect($errors->getMessages())->except($inlineErrors)->flatten()->unique();
@endphp
@section('title', 'Sesi Ujian - ' . auth()->user()->school->displayAppName())
@section('page-title', 'Sesi Ujian')
@section('validation-in-form', '1')
@section('content')
    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-bold">
                {{ $editing ? 'Kelola Sesi Ujian' : 'Buat Sesi Ujian' }}
            </h1>

            <div class="flex flex-wrap items-center gap-2">
                @if($editing && $record->status === 'scheduled')
                    <a href="{{ route('admin.exam-cards.index', ['period_id' => $record->exam_period_id]) }}"
                        class="cbt-button cbt-button-secondary">
                        Kartu Peserta Periode
                    </a>
                @endif

                <a href="{{ route('admin.exam-sessions.index') }}" class="cbt-button cbt-button-secondary">
                    Kembali
                </a>
            </div>
        </div>
        @if($summaryErrors->isNotEmpty())<x-ui.card>
            <div role="alert" class="text-sm text-red-600 dark:text-red-400">
                <ul class="list-disc pl-5">@foreach($summaryErrors as $error)
                <li>{{ $error }}</li>@endforeach
                </ul>
            </div>
        </x-ui.card>@endif
        @if(!$editing)
            <x-ui.card title="Pilih Periode">
                <form method="GET" action="{{ route('admin.exam-sessions.create') }}" class="flex flex-wrap items-end gap-3">
                    <div class="cbt-field flex-1"><label class="cbt-field-label" for="period-id">Periode Ujian</label><select
                            id="period-id" name="period_id" class="cbt-input" required>
                            <option value="">Pilih periode</option>@foreach($periods as $p)
                                <option value="{{ $p->id }}" @selected($period && $period->id === $p->id)>{{ $p->name }} ·
                                    {{ $p->code }}
                            </option>@endforeach
                        </select></div><x-ui.button type="submit">Pilih</x-ui.button>
                </form>
            </x-ui.card>
        @endif
        @if($period)
            @if($editing)
                <x-ui.card title="Ringkasan Sesi">
                    <p class="font-semibold">{{ $record->name }} · {{ $record->code }}</p>
                    <p class="cbt-muted text-sm">{{ $period->name }} ·
                        {{ ['draft' => 'Rencana', 'scheduled' => 'Terjadwal', 'cancelled' => 'Dibatalkan'][$record->status] }}
                    </p>
                    <p class="mt-2 text-sm">{{ $record->exams->count() }} ujian · {{ $record->participants->count() }} peserta ·
                        {{ $record->supervisors->count() }} pengawas
                    </p>
                    <p class="cbt-muted text-sm">{{ $record->starts_at->setTimezone($timezone)->format('d/m/Y H:i') }} –
                        {{ $record->ends_at->setTimezone($timezone)->format('d/m/Y H:i') }} ({{ $timezone }})
                    </p>
                    @if($stale)
                        <p class="mt-2 text-sm text-amber-700 dark:text-amber-300">Paket ujian telah berubah. Pilih kembali versi paket
                    dan simpan rencana sesi sebelum membuat token.</p>@endif
                </x-ui.card>
            @endif
            @if($editable)
                <form method="POST"
                    action="{{ $editing ? route('admin.exam-sessions.update', $record->id) : route('admin.exam-sessions.store') }}"
                    class="space-y-6"
                    x-data="examSessionForm(@js($formState))"
                    @submit="if (!canSave) $event.preventDefault()">
                    @csrf
                    @if($editing)
                        @method('PATCH')<input type="hidden" name="revision" value="{{ old('revision', $record->revision) }}">
                    @else
                        <input type="hidden" name="exam_period_id" value="{{ $period->id }}">
                    @endif
                    <x-ui.card title="Informasi dan Jadwal">
                        <div class="grid gap-4 sm:grid-cols-2">
                            @if(!$editing)<x-ui.input name="code" label="Kode Sesi" maxlength="30" required />@else<div>
                                <p class="cbt-muted text-xs">Kode Sesi</p>
                                <p>{{ $record->code }}</p>
                            </div>@endif
                            <x-ui.input name="name" label="Nama Sesi" :value="$record?->name ?? ''" maxlength="150" required />
                            <div class="cbt-field">
                                <label class="cbt-field-label" for="timing-mode">Waktu Pelaksanaan</label>
                                <select id="timing-mode" name="timing_mode" x-model="timingMode" class="cbt-input">
                                    <option value="scheduled">Terjadwal</option>
                                    <option value="flexible">Fleksibel</option>
                                </select>
                            </div>
                            <div class="cbt-field" x-show="timingMode === 'scheduled'"><label class="cbt-field-label" for="starts-at">Mulai</label><input id="starts-at"
                                    name="starts_at" type="datetime-local" step="60" class="cbt-input" required
                                    :disabled="timingMode !== 'scheduled'"
                                    value="{{ old('starts_at', $record?->starts_at?->setTimezone($timezone)->format('Y-m-d\TH:i') ?? $period->starts_on->format('Y-m-d') . 'T08:00') }}">
                            </div>
                            <div class="cbt-field" x-show="timingMode === 'scheduled'"><label class="cbt-field-label" for="ends-at">Selesai</label><input id="ends-at"
                                    name="ends_at" type="datetime-local" step="60" class="cbt-input" required
                                    :disabled="timingMode !== 'scheduled'"
                                    value="{{ old('ends_at', $record?->ends_at?->setTimezone($timezone)->format('Y-m-d\TH:i') ?? $period->starts_on->format('Y-m-d') . 'T10:00') }}">
                            </div>
                            <div class="cbt-field" x-show="timingMode === 'flexible'">
                                <label class="cbt-field-label" for="starts-on">Tanggal Pertama</label>
                                <input id="starts-on" name="starts_at" type="date" class="cbt-input" required :disabled="timingMode !== 'flexible'"
                                    value="{{ $timingMode === 'flexible' ? old('starts_at', $record?->starts_at?->setTimezone($timezone)->toDateString()) : '' }}">
                            </div>
                            <div class="cbt-field" x-show="timingMode === 'flexible'">
                                <label class="cbt-field-label" for="ends-on">Tanggal Terakhir</label>
                                <input id="ends-on" name="ends_at" type="date" class="cbt-input" required :disabled="timingMode !== 'flexible'"
                                    value="{{ $timingMode === 'flexible' ? old('ends_at', $record?->ends_at?->subSecond()->setTimezone($timezone)->toDateString()) : '' }}">
                            </div>
                            <x-ui.input name="token_ttl_minutes" label="Masa Berlaku Token (menit)" type="number" min="5" max="120"
                                :value="$record?->token_ttl_minutes ?? 15" required />
                        </div>
                        <p class="cbt-muted mt-3 text-xs">Zona waktu: {{ $timezone }} · Periode
                            {{ $period->starts_on->format('d/m/Y') }} – {{ $period->ends_on->format('d/m/Y') }}
                        </p>
                    </x-ui.card>
                    <x-ui.card title="Urutan Ujian">
                        <p class="cbt-muted mb-2 text-sm" x-show="timingMode === 'flexible'" x-cloak>Sesi fleksibel mendukung satu paket ujian.</p>
                        <p class="cbt-muted mb-3 text-sm">Pilih paket sesuai urutan pengerjaan. Jadwal harus cukup untuk seluruh
                            latihan dan ujian.</p>
                        @if($versions->isEmpty())
                            <p class="text-sm text-amber-700 dark:text-amber-300">Belum ada paket yang memiliki pengaturan, soal utama,
                        dan latihan. Lengkapi paket terlebih dahulu.</p>@endif
                        <div class="space-y-3">
                            <template x-for="(ref,i) in refs" :key="i">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span x-text="i+1" class="cbt-muted"></span>
                                    <select :name="'version_refs['+i+']'" :aria-label="'Paket urutan '+(i+1)" x-model="refs[i]"
                                        class="cbt-input min-w-[160px] flex-1" required>
                                        <option value="">Pilih paket</option>
                                        <template x-if="ref && !catalog.some(v=>v.ref===ref)">
                                            <option :value="ref" x-text="'Pilihan lama — pilih ulang ('+ref+')'"></option>
                                        </template>
                                        <template x-for="v in catalog" :key="v.ref">
                                            <option :value="v.ref" x-text="v.label+' · '+v.minutes+' menit'"></option>
                                        </template>
                                    </select>
                                    <button type="button" class="cbt-button cbt-button-secondary" @click="move(i,-1)"
                                        :disabled="i===0" aria-label="Naik">↑</button>
                                    <button type="button" class="cbt-button cbt-button-secondary" @click="move(i,1)"
                                        :disabled="i===refs.length-1" aria-label="Turun">↓</button>
                                    <button type="button" class="cbt-button cbt-button-secondary" @click="refs.splice(i,1)"
                                        :disabled="refs.length<=1">Hapus</button>
                                </div>
                            </template>
                        </div>
                        <div class="mt-4 flex flex-wrap items-center justify-between gap-2"><button type="button"
                                class="cbt-button cbt-button-secondary" @click="refs.push('')" :disabled="timingMode === 'flexible' || refs.length>=10">+ Tambah
                                Ujian</button><strong>Total alokasi: <span x-text="minutes"></span> menit</strong></div>
                    </x-ui.card>
                    @unless($independent)
                    <x-ui.card title="Kelas Peserta">
                        <p class="cbt-muted mb-3 text-sm">Kelas harus menjadi target seluruh paket dalam sesi. Pilih semua siswa
                            aktif atau sebagian siswa pada kelas terpilih.</p>
                        <div x-cloak aria-live="polite" class="mb-3 space-y-2 text-sm">
                            <p x-show="removedClasses" class="text-amber-700 dark:text-amber-300">
                                Pilihan kelas yang tidak sesuai sudah dilepas. Periksa kembali kelas dan peserta.
                            </p>
                            <p x-show="eligibleClassIds === null" class="cbt-muted">Pilih paket ujian yang tersedia untuk melihat kelas yang sesuai.</p>
                            <p x-show="eligibleClassIds?.length === 0" class="text-amber-700 dark:text-amber-300">
                                Tidak ada kelas yang menjadi target semua paket terpilih. Ubah pilihan paket untuk melanjutkan.
                            </p>
                        </div>
                        @if ($classes->isNotEmpty())
                            <button x-cloak x-show="eligibleClassIds?.length > 0" type="button"
                                class="cbt-button cbt-button-secondary mb-3" @click="selectAllClasses()">Pilih Semua Kelas yang Sesuai</button>
                            <div class="grid gap-2 sm:grid-cols-3">
                                @foreach ($classes as $c)
                                    <label x-cloak x-show="eligibleClassIds?.includes(@js((string) $c->id))"
                                        class="flex items-center gap-2 rounded-lg border p-3" style="border-color:var(--cbt-border)">
                                        <input type="checkbox" name="class_ids[]" value="{{ $c->id }}" x-model="classIds"
                                            x-bind:disabled="!eligibleClassIds?.includes(@js((string) $c->id))"
                                            @checked(in_array((string) $c->id, $chosenClasses, true))>{{ $c->displayName() }}
                                    </label>
                                @endforeach
                            </div>
                        @else
                            <p class="cbt-muted text-sm">Tidak ada kelas aktif pada tahun ajaran ini.</p>
                        @endif
                    </x-ui.card>
                    @endunless
                    <x-ui.card title="Pemilihan Peserta">
                        @if($independent)
                        <input type="hidden" name="enrollment_mode" value="selected">
                        <p class="cbt-muted text-sm">Pilih akun peserta yang akan mengikuti sesi ini.</p>
                        @foreach($roster as $student)
                            <label class="flex items-center gap-2 p-2">
                                <input type="checkbox" name="student_ids[]" value="{{ $student->student_id }}" x-model="studentIds"
                                    @checked(in_array((string) $student->student_id, $chosenStudents, true))>
                                {{ $student->name }} · {{ $student->participant_number ?? $student->nisn }}
                            </label>
                        @endforeach
                        @else
                        <div class="cbt-field"><label class="cbt-field-label" for="enrollment-mode">Cara Pemilihan</label><select
                                id="enrollment-mode" name="enrollment_mode" class="cbt-input" x-model="mode">
                                <option value="all">Semua siswa aktif pada kelas terpilih</option>
                                <option value="selected">Pilih siswa secara individual</option>
                            </select></div>
                        <div x-show="mode==='selected'" x-cloak class="mt-3 max-h-96 space-y-2 overflow-y-auto">
                            @foreach($roster as $student)
                                <label x-show="classIds.includes(@js((string) $student->school_class_id))"
                                    class="flex items-center gap-2 rounded-lg border p-2" style="border-color:var(--cbt-border)">
                                    <input type="checkbox" name="student_ids[]" value="{{ $student->student_id }}" x-model="studentIds"
                                        :disabled="mode!=='selected' || !classIds.includes(@js((string) $student->school_class_id))">
                                    <span>{{ $student->name }} <span class="cbt-muted text-xs">{{ $student->nisn }}</span></span>
                                </label>
                            @endforeach
                            <p class="cbt-muted text-xs">Hanya siswa yang berada pada kelas terpilih dapat dikirim. Setiap kelas
                                harus memiliki minimal satu peserta.</p>
                        </div>
                        @endif
                    </x-ui.card>
                    <x-ui.card title="Pengawas">
                        <div class="grid max-h-80 gap-2 overflow-y-auto sm:grid-cols-2">@forelse($teachers as $teacher)<label
                            class="flex items-center gap-2 rounded-lg border p-3" style="border-color:var(--cbt-border)"><input
                        type="checkbox" name="supervisor_ids[]" value="{{ $teacher->id }}" @checked(in_array((string) $teacher->id, $chosenTeachers, true))>{{ $teacher->name }}</label>@empty
                                    <p class="cbt-muted text-sm">Tidak ada Guru aktif.</p>@endforelse
                        </div>
                    </x-ui.card>
                    <x-ui.card>
                        <p class="cbt-muted mb-3 text-xs">Menyimpan ulang akan memeriksa kembali daftar peserta dan membatalkan
                            token yang sudah dibuat.</p>
                        <div class="flex justify-end"><x-ui.button type="submit" x-bind:disabled="!canSave">Simpan Rencana Sesi</x-ui.button></div>
                    </x-ui.card>
                </form>
            @endif
            @if($editing)
                @if($record->status === 'scheduled' && ($record->isFlexible()
                    ? now('UTC') >= $record->starts_at && now('UTC') < $record->ends_at : now('UTC') < $record->starts_at))
                    <x-ui.card title="Pendaftaran Peserta">
                        <form method="POST" action="{{ route('admin.exam-sessions.enroll', $record) }}" class="space-y-3">
                            @csrf
                            <label for="existing-participant" class="cbt-field-label">Akun yang Sudah Ada</label>
                            <select id="existing-participant" name="student_id" class="cbt-input" required>
                                <option value="">Pilih peserta</option>
                                @foreach($roster->whereNotIn('student_id', $record->participants->pluck('student_id')) as $student)
                                    @if($independent || $record->targetClasses->contains('id', $student->school_class_id))
                                        <option value="{{ $student->student_id }}">{{ $student->name }} · {{ $student->participant_number ?? $student->nisn }}</option>
                                    @endif
                                @endforeach
                            </select>
                            <x-ui.button type="submit">Daftarkan Peserta</x-ui.button>
                        </form>
                        <details class="mt-4">
                            <summary class="cursor-pointer">Buat akun dan daftarkan</summary>
                            <form method="POST" action="{{ route('admin.exam-sessions.enroll', $record) }}" class="mt-3 space-y-3">
                                @csrf
                                <x-ui.input name="name" id="new-participant-name" label="Nama Lengkap" maxlength="255" required />
                                @if($independent)
                                    <x-ui.input name="participant_number" label="Nomor Peserta" maxlength="40" required />
                                @else
                                    <x-ui.input name="nisn" label="NISN" maxlength="10" required />
                                    <label for="new-participant-class" class="cbt-field-label">Kelas</label>
                                    <select id="new-participant-class" name="school_class_id" class="cbt-input" required>
                                        <option value="">Pilih kelas</option>
                                        @foreach($record->targetClasses as $class)
                                            <option value="{{ $class->id }}">{{ $class->displayName() }}</option>
                                        @endforeach
                                    </select>
                                    <label for="new-participant-gender" class="cbt-field-label">Jenis Kelamin</label>
                                    <select id="new-participant-gender" name="gender" class="cbt-input" required>
                                        <option value="">Pilih</option><option value="L">Laki-laki</option><option value="P">Perempuan</option>
                                    </select>
                                @endif
                                <x-ui.button type="submit">Buat dan Daftarkan</x-ui.button>
                            </form>
                        </details>
                        @if($record->participants->isNotEmpty())
                            <details class="mt-4">
                                <summary class="cursor-pointer">Batalkan atau Pindahkan Peserta</summary>
                                @foreach($record->participants->sortBy(fn($participant) => $participant->student->name) as $participant)
                                    <form method="POST" action="{{ route('admin.exam-sessions.participants.remove', [$record, $participant->student_id]) }}" class="mt-3 flex flex-wrap items-center gap-3">
                                        @csrf @method('PATCH')
                                        <span>{{ $participant->student->name }}</span>
                                        <label class="text-sm">
                                            ID sesi tujuan (kosong untuk pembatalan)
                                            <input name="destination" type="number" min="1" value="" class="cbt-input">
                                        </label>
                                        <label class="flex items-center gap-2 text-sm"><input name="confirm" type="checkbox" value="1" required> Konfirmasi perubahan</label>
                                        <x-ui.button type="submit" variant="secondary">Simpan Perubahan</x-ui.button>
                                    </form>
                                @endforeach
                            </details>
                        @endif
                    </x-ui.card>
                @endif
                <x-ui.card title="Daftar Ujian Tersimpan">
                    <x-ui.table>
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Paket / Versi</th>
                                <th>Latihan</th>
                                <th>Ujian</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($record->exams as $row)
                                <tr>
                                    <td>{{ $row->position }}</td>
                                    <td>{{ $row->examVersion->title }} · V{{ $row->examVersion->version_number }}
                                        @if($row->planned_revision !== $row->examVersion->draft_revision)<span
                                        class="text-amber-700 dark:text-amber-300">(Berubah)</span>@endif
                                    </td>
                                    <td>{{ $row->practice_minutes }} menit</td>
                                    <td>{{ $row->main_minutes }} menit</td>
                            </tr>@endforeach
                        </tbody>
                    </x-ui.table>
                    <p class="mt-3 text-sm font-medium">Total alokasi:
                        {{ $record->exams->sum('main_minutes') + $record->exams->sum('practice_minutes') }} menit
                    </p>
                </x-ui.card>
                <x-ui.card title="Peserta Terdaftar">
                    <details>
                        <summary class="cursor-pointer">Lihat {{ $record->participants->count() }} peserta</summary>
                        <div class="mt-3 max-h-96 overflow-y-auto"><x-ui.table>
                                <thead>
                                    <tr>
                                        <th>Nama</th>
                                        <th>NISN</th>
                                        <th>Kelas</th>
                                    </tr>
                                </thead>
                                <tbody>@foreach($record->participants->sortBy(fn($p) => $p->student->name) as $p)
                                    <tr>
                                        <td>{{ $p->student->name }}</td>
                                        <td>{{ $p->student->nisn }}</td>
                                        <td>{{ $p->schoolClass?->displayName() ?? 'Independen' }}</td>
                                </tr>@endforeach
                                </tbody>
                            </x-ui.table></div>
                    </details>
                </x-ui.card>
                <x-ui.card title="Pengawas Terdaftar">
                    <p class="text-sm">{{ $record->supervisors->pluck('name')->join(', ') }}</p>
                </x-ui.card>
                @if($record->isDraft())
                    <x-ui.card title="Tetapkan Jadwal">
                        @if($stale)
                            <p class="cbt-muted text-sm">Pilih ulang versi paket dan simpan rencana terlebih dahulu.</p>
                        @elseif($record->exams->isEmpty() || $record->exams->contains(fn($r) => $r->examVersion->status !== 'published' || $r->examVersion->published_at === null))
                            <p class="cbt-muted text-sm">Seluruh paket harus dipublikasikan sebelum jadwal ditetapkan.</p>
                        @elseif($record->isFlexible() ? $record->ends_at <= now('UTC') : $record->starts_at < now('UTC'))
                            <p class="cbt-muted text-sm">Waktu mulai sudah lewat. Perbarui jadwal terlebih dahulu.</p>
                        @else
                            <p class="cbt-muted text-sm">Setelah jadwal ditetapkan, peserta, pengawas, dan urutan ujian tidak dapat diubah.
                                Token rencana akan dibatalkan.</p>
                            <form method="POST" action="{{ route('admin.exam-sessions.schedule', $record->id) }}" class="space-y-3 mt-3">
                                @csrf <input type="hidden" name="revision" value="{{ $record->revision }}">
                                <label class="flex items-center gap-2"><input type="checkbox" name="confirm" value="1" required> Saya telah
                                    memeriksa jadwal, peserta, dan paket ujian.</label>
                                <x-ui.button type="submit">Tetapkan Jadwal</x-ui.button>
                            </form>
                        @endif
                    </x-ui.card>
                @endif
                <x-ui.card title="Token Akses">
                    @if($record->token_hash)
                        <p class="text-sm">Token telah dibuat. Berlaku
                            {{ $record->token_valid_from->setTimezone($timezone)->format('d/m/Y H:i:s') }} –
                            {{ $record->token_expires_at->setTimezone($timezone)->format('d/m/Y H:i:s') }}.
                        </p>
                    @else<p class="cbt-muted text-sm">Belum ada token.</p>@endif
                    @if(in_array($record->status, ['draft', 'scheduled'], true) && !$stale && $record->ends_at > now())
                        @if($record->status === 'scheduled' && $record->token_valid_from && $record->token_expires_at
                            && now('UTC') >= $record->token_valid_from && now('UTC') < $record->token_expires_at)
                            @if($record->token_ciphertext)
                                <form method="POST" action="{{ route('admin.exam-sessions.token.reveal', $record) }}" class="mt-3">
                                    @csrf <x-ui.button type="submit" variant="secondary">Lihat dan Salin Token Aktif</x-ui.button>
                                </form>
                            @else
                                <p class="cbt-muted mt-2 text-sm">Token lama tetap berlaku sampai kedaluwarsa. Tampilan ulang tersedia setelah token diganti.</p>
                            @endif
                        @endif
                        <form class="mt-3" method="POST" action="{{ route('admin.exam-sessions.token', $record->id) }}">@csrf<input
                                type="hidden" name="revision" value="{{ $record->revision }}"><x-ui.button
                                type="submit">{{ $record->token_hash ? 'Ganti Token' : 'Buat Token' }}</x-ui.button></form>
                        <p class="cbt-muted mt-2 text-xs">Token hanya ditampilkan saat dibuat. Mengganti token membatalkan token
                            sebelumnya. @if($record->isDraft()) Token rencana dibatalkan saat jadwal ditetapkan. @endif</p>
                    @endif
                </x-ui.card>
                @if($record->isDraft() || ($record->status === 'scheduled' && $record->starts_at > now()))
                    <x-ui.card title="Batalkan Sesi">
                        <form method="POST" action="{{ route('admin.exam-sessions.cancel', $record->id) }}" class="space-y-3">@csrf
                            @method('PATCH')<input type="hidden" name="revision" value="{{ $record->revision }}"><label
                                class="flex items-center gap-2"><input type="checkbox" name="confirm" value="1" required> Saya ingin
                                membatalkan sesi ini.</label><x-ui.button type="submit" variant="danger">Batalkan Sesi</x-ui.button>
                        </form>
                    </x-ui.card>
                @endif
            @endif
        @endif
    </div>
@endsection
