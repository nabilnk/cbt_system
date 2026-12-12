@extends('layouts.staff')
@section('title', 'Detail Peserta - ' . auth()->user()->school->displayAppName())
@section('page-title', 'Detail Peserta')
@section('content')
    @include('staff.exam-monitoring.participant-content')
@endsection
