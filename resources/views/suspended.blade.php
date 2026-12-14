@extends('layout')
@section('title','Acceso suspendido')
@section('content')<section class="panel narrow"><span class="badge amber">Suscripción pendiente</span><h1>Acceso suspendido</h1><p>Finalizó el plazo de 72 horas para regularizar la suscripción. Los datos de la clínica se conservan.</p>@if($canPay)<a class="button" href="/{{ $clinic->slug }}/suscripcion">Regularizar suscripción</a>@else<p>Contacta al administrador de tu clínica para regularizar el pago.</p>@endif</section>@endsection
