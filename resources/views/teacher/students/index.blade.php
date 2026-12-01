@extends('layouts.staff')

@section('title', 'Siswa Saya - '.auth()->user()->school->displayAppName())
@section('page-title', 'Siswa')

@section('content')

<div class="space-y-6">

    <div>
        <h1 class="text-2xl font-bold">Siswa Saya</h1>

        <p class="cbt-muted mt-1 text-sm">
            Siswa aktif pada kelas yang Anda ampu
            dalam periode akademik berjalan.
        </p>
    </div>

    <x-ui.card title="Daftar Siswa">

        @if ($students->isEmpty())

            <x-ui.empty-state
                title="Belum ada siswa"
                description="Daftar siswa mengikuti penugasan dan kelas aktif."
                icon="users"
            />

        @else

            <p class="cbt-muted mb-4 text-xs">
                Total {{ $students->total() }} siswa
            </p>

            <x-ui.table>
                <thead>
                    <tr>
                        <th>No.</th>
                        <th>NISN</th>
                        <th>Nama Siswa</th>
                        <th>Jenis Kelamin</th>
                        <th>Kelas</th>
                    </tr>
                </thead>

                <tbody>
                    @foreach ($students as $student)
                        <tr>
                            <td>
                                {{ $students->firstItem() + $loop->index }}
                            </td>
                            <td>{{ $student->nisn }}</td>
                            <td class="font-semibold">{{ $student->name }}</td>
                            <td>{{ $student->genderLabel() }}</td>
                            <td>
                                {{ $student->enrollments->first()
                                    ?->schoolClass?->displayName() ?? '-' }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>

            <x-ui.pagination :paginator="$students" />

        @endif

    </x-ui.card>

</div>

@endsection