<div class="space-y-6">

    <x-ui.card title="Tambah Penugasan">

        @if (! $teacher->is_active)

            <x-ui.empty-state
                title="Akun Guru nonaktif"
                description="Aktifkan akun Guru untuk menambahkan penugasan."
                icon="user"
            />

        @elseif (
            $subjects->isEmpty()
            || $semesters->isEmpty()
            || $classes->isEmpty()
        )

            <x-ui.empty-state
                title="Master data belum lengkap"
                description="Pastikan Mata Pelajaran, Kelas, dan Semester sudah tersedia."
                icon="clipboard"
            />

        @else

            <form
                method="POST"
                action="{{ route('admin.teachers.assignments.store', $teacher->id) }}"
                class="space-y-5"
                x-data="{
                    semesterId: @js(old('semester_id', '')),
                    classId: @js(old('school_class_id', '')),
                    yearMap: @js($semesters->pluck('academic_year_id', 'id')->all())
                }"
            >

                @csrf

                <div class="grid gap-5 lg:grid-cols-3">

                    <!-- Subject -->

                    <div class="cbt-field">

                        <label for="subject_id" class="cbt-field-label">
                            Mata Pelajaran
                        </label>

                        <select
                            id="subject_id"
                            name="subject_id"
                            class="cbt-input"
                            required
                        >
                            <option value="">Pilih Mata Pelajaran</option>

                            @foreach ($subjects as $subject)

                                <option
                                    value="{{ $subject->id }}"
                                    @selected(
                                        (string) old('subject_id')
                                            === (string) $subject->id
                                    )
                                >
                                    {{ $subject->code }} — {{ $subject->name }}
                                </option>

                            @endforeach

                        </select>

                        @error('subject_id')
                            <span class="cbt-field-error">{{ $message }}</span>
                        @enderror

                    </div>

                    <!-- Semester -->

                    <div class="cbt-field">

                        <label for="semester_id" class="cbt-field-label">
                            Tahun Ajaran / Semester
                        </label>

                        <select
                            id="semester_id"
                            name="semester_id"
                            class="cbt-input"
                            x-model="semesterId"
                            x-on:change="classId = ''"
                            required
                        >

                            <option value="">Pilih Semester</option>

                            @foreach ($semesters as $semester)

                                <option
                                    value="{{ $semester->id }}"
                                    @selected(
                                        (string) old('semester_id')
                                            === (string) $semester->id
                                    )
                                >
                                    {{ $semester->academicYear->label }}
                                    — {{ $semester->label() }}
                                    {{ $semester->is_active ? '(Aktif)' : '' }}
                                </option>

                            @endforeach

                        </select>

                        @error('semester_id')
                            <span class="cbt-field-error">{{ $message }}</span>
                        @enderror

                    </div>

                    <!-- Class -->

                    <div class="cbt-field">

                        <label for="school_class_id" class="cbt-field-label">
                            Kelas
                        </label>

                        <select
                            id="school_class_id"
                            name="school_class_id"
                            class="cbt-input"
                            x-model="classId"
                            x-bind:disabled="!semesterId"
                            required
                        >

                            <option value="">Pilih Kelas</option>

                            @foreach ($classes as $class)

                                <option
                                    value="{{ $class->id }}"
                                    x-bind:disabled="
                                        String(yearMap[semesterId] ?? '')
                                            !== '{{ $class->academic_year_id }}'
                                    "
                                    @selected(
                                        (string) old('school_class_id')
                                            === (string) $class->id
                                    )
                                >
                                    {{ $class->displayName() }}
                                    — {{ $class->academicYear->label }}
                                </option>

                            @endforeach

                        </select>

                        @error('school_class_id')
                            <span class="cbt-field-error">{{ $message }}</span>
                        @enderror

                    </div>

                </div>

                @error('assignment')
                    <p class="cbt-field-error">{{ $message }}</p>
                @enderror

                <p class="cbt-muted text-xs">
                    Pilih semester terlebih dahulu. Hanya kelas pada
                    tahun ajaran yang sama yang dapat dipilih.
                </p>

                <div class="flex justify-end">

                    <x-ui.button type="submit">
                        + Tambah Penugasan
                    </x-ui.button>

                </div>

            </form>

        @endif

    </x-ui.card>

    <x-ui.card title="Riwayat Penugasan">

        <p class="cbt-muted mb-4 text-xs">
            Penugasan aktif hanya efektif jika akun Guru,
            mata pelajaran, kelas, tahun ajaran, dan semester aktif.
        </p>

        @if ($assignments->isEmpty())

            <x-ui.empty-state
                title="Belum ada penugasan"
                description="Tambahkan mata pelajaran dan kelas yang diampu Guru."
                icon="book"
            />

        @else

            <x-ui.table>

                <thead>

                    <tr>
                        <th scope="col">Mata Pelajaran</th>
                        <th scope="col">Kelas</th>
                        <th scope="col">Tahun Ajaran</th>
                        <th scope="col">Semester</th>
                        <th scope="col">Status</th>
                        <th scope="col">Aksi</th>
                    </tr>

                </thead>

                <tbody>

                    @foreach ($assignments as $assignment)

                        <tr>

                            <td class="font-medium">
                                {{ $assignment->subject->name }}
                            </td>

                            <td>
                                {{ $assignment->schoolClass->displayName() }}
                            </td>

                            <td>
                                {{ $assignment->academicYear->label }}
                            </td>

                            <td>
                                {{ $assignment->semester->label() }}
                            </td>

                            <td>

                                <x-ui.badge
                                    :variant="$assignment->is_active
                                        ? 'success'
                                        : 'neutral'"
                                >
                                    {{ $assignment->is_active
                                        ? 'Aktif'
                                        : 'Nonaktif' }}
                                </x-ui.badge>

                            </td>

                            <td>

                                <form
                                    method="POST"
                                    action="{{ route(
                                        'admin.teachers.assignments.status',
                                        [
                                            'teacher' => $teacher->id,
                                            'assignment' => $assignment->id,
                                        ]
                                    ) }}"
                                >

                                    @csrf
                                    @method('PATCH')

                                    <input
                                        type="hidden"
                                        name="is_active"
                                        value="{{ $assignment->is_active ? 0 : 1 }}"
                                    >

                                    <x-ui.button
                                        type="submit"
                                        :variant="$assignment->is_active
                                            ? 'secondary'
                                            : 'primary'"
                                    >
                                        {{ $assignment->is_active
                                            ? 'Nonaktifkan'
                                            : 'Aktifkan' }}
                                    </x-ui.button>

                                </form>

                            </td>

                        </tr>

                    @endforeach

                </tbody>

            </x-ui.table>

            <x-ui.pagination :paginator="$assignments" />

        @endif

    </x-ui.card>

</div>