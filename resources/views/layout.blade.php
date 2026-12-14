<!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}"><title>@yield('title','Veterisoft') · Veterisoft</title><link rel="stylesheet" href="{{ asset('assets/app.css').'?v=20261214-home2' }}"><script src="{{ asset('assets/app.js').'?v=20261214-home2' }}" defer></script></head>
<body>
@php($staff = isset($clinic) && auth()->check() && auth()->user()->clinic_id===$clinic->id)
@if($staff)
<aside class="sidebar"><a class="brand" href="/{{ $clinic->slug }}/panel"><img class="brand-image" src="{{ asset('assets/brand-logo.png') }}" alt="Veterisoft"></a><div class="clinic-tag">{{ $clinic->name }}</div>
<nav aria-label="Navegación de la clínica">
@php($u=auth()->user())
<a href="/{{ $clinic->slug }}/panel" class="{{ request()->is('*/panel')?'selected':'' }}">◫ <span>Resumen</span></a>
@if($u->hasRole('admin','doctor','assistant','technician'))
<a href="/{{ $clinic->slug }}/agenda" class="{{ request()->is('*/agenda')?'selected':'' }}">▦ <span>Agenda</span></a>
<a href="/{{ $clinic->slug }}/pacientes" class="{{ request()->is('*/pacientes*')?'selected':'' }}">♡ <span>Pacientes</span></a>
<a href="/{{ $clinic->slug }}/hospitalizacion" class="{{ request()->is('*/hospitalizacion*')?'selected':'' }}">⊞ <span>Hospitalización</span></a>
<a href="/{{ $clinic->slug }}/inventario" class="{{ request()->is('*/inventario')?'selected':'' }}">▤ <span>Inventario</span></a>
@endif
@if($clinic->plan->laboratory && $u->hasRole('doctor','laboratorist'))<a href="/{{ $clinic->slug }}/laboratorio" class="{{ request()->is('*/laboratorio')?'selected':'' }}">⌁ <span>Laboratorio</span></a>@endif
@if($u->hasRole('admin'))<div class="nav-caption">ADMINISTRACIÓN</div><a href="/{{ $clinic->slug }}/usuarios">◎ <span>Equipo y horarios</span></a><a href="/{{ $clinic->slug }}/configuracion">⚙ <span>Configuración</span></a><a href="/{{ $clinic->slug }}/suscripcion">◇ <span>Mi suscripción</span></a>@endif
</nav><div class="sidebar-bottom"><strong>{{ $u->name }}</strong><span>{{ implode(' · ',array_map(fn($role)=>['admin'=>'Administrador','doctor'=>'Médico','assistant'=>'Asistente','technician'=>'Técnico','laboratorist'=>'Laboratorista'][$role]??$role,$u->roles)) }}</span><a href="/{{ $clinic->slug }}/clave">Cambiar contraseña</a><form method="post" action="/{{ $clinic->slug }}/salir">@csrf<button class="text-button">Cerrar sesión</button></form></div></aside>
@else
<header class="public-header"><a class="brand" href="/"><img class="brand-image" src="{{ asset('assets/brand-logo.png') }}" alt="Veterisoft"></a><nav aria-label="Navegación principal"><a class="home-nav-extra" href="/#beneficios">Beneficios</a><a href="/#plataforma">La plataforma</a><a href="/#funciones">Funciones</a><a href="/#planes">Planes</a><a class="button small" href="/contratar">Comenzar</a></nav></header>
@endif
<main class="{{ $staff?'workspace':'public-main' }}">
@if($staff)<header class="topbar"><span class="eyebrow">TU CLÍNICA, CONECTADA</span><details class="mobile-user"><summary>Mi cuenta</summary><a href="/{{ $clinic->slug }}/clave">Cambiar contraseña</a><form method="post" action="/{{ $clinic->slug }}/salir">@csrf<button class="text-button">Cerrar sesión</button></form></details><span class="topbar-date">{{ now('America/Santiago')->translatedFormat('d M Y') }}</span></header>@endif
@if(session('status'))<div class="notice success" role="status">{{ session('status') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert"><strong>Revisa estos datos:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
@if($staff && $clinic->accessState()==='grace')<div class="notice warning">Tu suscripción venció. El acceso se suspenderá el {{ $clinic->paid_until->addHours(72)->setTimezone('America/Santiago')->format('d/m/Y H:i') }}. @if($u->hasRole('admin'))<a href="/{{ $clinic->slug }}/suscripcion">Regularizar pago</a>@endif</div>@endif
@yield('content')
</main>
@unless($staff)<footer class="public-footer"><span>Veterisoft · Conectados por su bienestar.</span><div><a href="/privacidad">Privacidad</a><a href="/terminos">Términos</a></div></footer>@endunless
</body></html>
