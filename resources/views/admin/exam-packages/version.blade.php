@extends('layouts.staff')
@section('title','Detail Versi Paket - '.auth()->user()->school->displayAppName())
@section('page-title','Paket Ujian')
@section('content')
    @include('admin.exam-packages.version-content')
@endsection
