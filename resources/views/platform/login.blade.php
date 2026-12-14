@extends('layout')
@section('title','Administración general')
@section('content')<section class="auth-shell"><div class="auth-card"><span class="eyebrow">ADMINISTRACIÓN DE VETERISOFT</span><h1>Acceso del operador.</h1><form method="post">@csrf<label>Correo<input type="email" name="email" autocomplete="username" required></label><label>Contraseña<input type="password" name="password" autocomplete="current-password" required></label><button class="button full">Ingresar →</button></form></div></section>@endsection
