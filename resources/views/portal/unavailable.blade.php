@extends('layout')
@section('title','Portal no disponible')
@section('content')<section class="auth-shell"><div class="auth-card">@include('partials.clinic-brand')<h1>Portal temporalmente no disponible.</h1><p>Contacta directamente con tu clínica para consultas, reservas o solicitudes sobre tus datos.</p><p>{{ $clinic->phone }}<br>{{ $clinic->email }}</p></div></section>@endsection
