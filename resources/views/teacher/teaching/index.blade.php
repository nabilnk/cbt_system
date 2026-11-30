@extends('layouts.staff')

@php
    $heading = $kind === 'subject'
        ? 'Mata Pelajaran Saya'
        : 'Kelas Saya';
@endphp

@section('title', $heading.' - '.auth()->user()->school->displayAppName())
@section('page-title', $heading)

@section('content')

<div class="space-y-6">

    <div>

        <h1 class="text-2xl font-bold tracking-tight">
            {{ $heading }}
        </h1>

        <p class="cbt-muted mt-1 text-sm">
            Penugasan akademik Anda pada periode aktif.
        </p>

    </div>

    <div class="grid gap-4 sm:grid-cols-3">

        <x-ui.card>
            <p class="cbt-muted text-sm">Mata Pelajaran</p>
            <p class="mt-2 text-3xl font-bold">
                {{ $summary['subjects'] }}
            </p>
        </x-ui.card>

        <x-ui.card>
            <p class="cbt-muted text-sm">Kelas</p>
            <p class="mt-2 text-3xl font-bold">
                {{ $summary['classes'] }}
            </p>
        </x-ui.card>

        <x-ui.card>
            <p class="cbt-muted text-sm">Penugasan Efektif</p>
            <p class="mt-2 text-3xl font-bold">
                {{ $summary['assignments'] }}
            </p>
        </x-ui.card>

    </div>

    <x-ui.card title="Daftar Penugasan Aktif">

        @if ($assignments->isEmpty())

            <x-ui.empty-state
                title="Belum ada penugasan aktif"
                description="Hubungi Administrator jika penugasan Anda belum tersedia."
                icon="book"
            />

        @else

            <x-ui.table>

                <thead>

                    <tr>
                        @if ($kind === 'subject')
                            <th scope="col">Mata Pelajaran</th>
                            <th scope="col">Kelas</th>
                        @else
                            <th scope="col">Kelas</th>
                            <th scope="col">Mata Pelajaran</th>
                        @endif

                        <th scope="col">Tahun Ajaran</th>
                        <th scope="col">Semester</th>
                        <th scope="col">Status</th>
                    </tr>

                </thead>

                <tbody>

                    @foreach ($assignments as $assignment)

                        <tr>

                            @if ($kind === 'subject')

                                <td class="font-semibold">
                                    {{ $assignment->subject->name }}
                                </td>

                                <td>
                                    {{ $assignment->schoolClass->displayName() }}
                                </td>

                            @else

                                <td class="font-semibold">
                                    {{ $assignment->schoolClass->displayName() }}
                                </td>

                                <td>
                                    {{ $assignment->subject->name }}
                                </td>

                            @endif

                            <td>
                                {{ $assignment->academicYear->label }}
                            </td>

                            <td>
                                {{ $assignment->semester->label() }}
                            </td>

                            <td>
                                <x-ui.badge variant="success">
                                    Aktif
                                </x-ui.badge>
                            </td>

                        </tr>

                    @endforeach

                </tbody>

            </x-ui.table>

            <x-ui.pagination :paginator="$assignments" />

        @endif

    </x-ui.card>

</div>

@endsection