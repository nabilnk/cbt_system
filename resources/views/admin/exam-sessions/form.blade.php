@extends('layouts.staff')
@php
    $editing = $record !== null;
    $editable = !$editing || $record->isDraft();
    $savedRefs = $editing ? $record->exams->map(fn($r) => (string) $r->exam_version_id . ':' . $r->planned_revision)->all() : [''];
    $rawRefs = old('version_refs', $savedRefs);
    $refs = is_array($rawRefs) ? array_slice(array_values(array_filter($rawRefs, 'is_string')), 0, 10) : [''];
    if ($refs === [])
        $refs = [''];
    $chosenClasses = old('class_ids', $editing ? $record->targetClasses->pluck('id')->all() : []);
    $chosenTeachers = old('supervisor_ids', $editing ? $record->supervisors->pluck('id')->all() : []);
    $chosenClasses = is_array($chosenClasses) ? array_map('strval', array_filter($chosenClasses, 'is_scalar')) : [];
    $chosenTeachers = is_array($chosenTeachers) ? array_map('strval', array_filter($chosenTeachers, 'is_scalar')) : [];
    $mode = old('enrollment_mode', $record?->enrollment_mode ?? 'all');
    if (!in_array($mode, ['all', 'selected'], true))
        $mode = 'all';
    $chosenStudents = old('student_ids', $editing ? $record->participants->pluck('student_id')->all() : []);
    $chosenStudents = is_array($chosenStudents) ? array_map('strval', array_filter($chosenStudents, 'is_scalar')) : [];
    $catalog = $versions->map(fn($v) => [
        'ref' => $v->id . ':' . $v->draft_revision,
        'label' => $v->title . ' · V' . $v->version_number . ' · ' . $v->examPackage->subject->name . ' · ' . ($v->isDraft() ? 'Draft' : 'Publikasi'),
        'minutes' => (int) ($v->exam_config['duration_minutes'] ?? 0) + (int) ($v->practice_config['duration_minutes'] ?? 0)
    ])->values()->all();
    $stale = $editing && $record->exams->contains(fn($r) => $r->planned_revision !== $r->examVersion->draft_revision);
@endphp
@section('title', 'Sesi Ujian - ' . auth()->user()->school->displayAppName())
@section('page-title', 'Sesi Ujian')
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
        @if($errors->any())<x-ui.card>
            <div role="alert" class="text-sm text-red-600 dark:text-red-400">
                <ul class="list-disc pl-5">@foreach($errors->all() as $error)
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
                    x-data="{ refs: @js($refs), catalog: @js($catalog), classIds: @js($chosenClasses), mode: @js($mode), studentIds: @js($chosenStudents), get minutes() { return this.refs.reduce((sum,ref)=>sum+(this.catalog.find(v=>v.ref===ref)?.minutes||0),0) }, move(i,d) { const j=i+d; if(j<0||j>=this.refs.length)return; const next=[...this.refs]; [next[i],next[j]]=[next[j],next[i]]; this.refs=next } }">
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
                            <div class="cbt-field"><label class="cbt-field-label" for="starts-at">Mulai</label><input id="starts-at"
                                    name="starts_at" type="datetime-local" step="60" class="cbt-input" required
                                    value="{{ old('starts_at', $record?->starts_at?->setTimezone($timezone)->format('Y-m-d\TH:i') ?? $period->starts_on->format('Y-m-d') . 'T08:00') }}">
                            </div>
                            <div class="cbt-field"><label class="cbt-field-label" for="ends-at">Selesai</label><input id="ends-at"
                                    name="ends_at" type="datetime-local" step="60" class="cbt-input" required
                                    value="{{ old('ends_at', $record?->ends_at?->setTimezone($timezone)->format('Y-m-d\TH:i') ?? $period->starts_on->format('Y-m-d') . 'T10:00') }}">
                            </div>
                            <x-ui.input name="token_ttl_minutes" label="Masa Berlaku Token (menit)" type="number" min="5" max="120"
                                :value="$record?->token_ttl_minutes ?? 15" required />
                        </div>
                        <p class="cbt-muted mt-3 text-xs">Zona waktu: {{ $timezone }} · Periode
                            {{ $period->starts_on->format('d/m/Y') }} – {{ $period->ends_on->format('d/m/Y') }}
                        </p>
                    </x-ui.card>
                    <x-ui.card title="Urutan Ujian">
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
                                class="cbt-button cbt-button-secondary" @click="refs.push('')" :disabled="refs.length>=10">+ Tambah
                                Ujian</button><strong>Total alokasi: <span x-text="minutes"></span> menit</strong></div>
                    </x-ui.card>
                    <x-ui.card title="Kelas Peserta">
                        <p class="cbt-muted mb-3 text-sm">Kelas harus menjadi target seluruh paket dalam sesi. Pilih semua siswa
                            aktif atau sebagian siswa pada kelas terpilih.</p>
                        <div class="grid gap-2 sm:grid-cols-3">@forelse($classes as $c)<label
                            class="flex items-center gap-2 rounded-lg border p-3" style="border-color:var(--cbt-border)"><input
                                type="checkbox" name="class_ids[]" value="{{ $c->id }}" x-model="classIds"
                        @checked(in_array((string) $c->id, $chosenClasses, true))>{{ $c->displayName() }}</label>@empty
                                    <p class="cbt-muted text-sm">Tidak ada kelas aktif pada tahun ajaran ini.</p>@endforelse</div>
                    </x-ui.card>
                    <x-ui.card title="Pemilihan Peserta">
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
                        <div class="flex justify-end"><x-ui.button type="submit">Simpan Rencana Sesi</x-ui.button></div>
                    </x-ui.card>
                </form>
            @endif
            @if($editing)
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
                                        <td>{{ $p->schoolClass->displayName() }}</td>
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
                        @elseif($record->starts_at < now())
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