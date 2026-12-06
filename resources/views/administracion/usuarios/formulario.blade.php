@extends('layouts.app')
@section('titulo', 'Guardar usuario')
@section('content')
@include('administracion.modulos-estilo')
<section class="mod-panel mod-form"><a href="{{ route('admin.usuarios.index') }}">← Usuarios</a>
<h1>{{ $usuario->exists ? 'Editar cliente' : 'Registrar cliente' }}</h1>
<form method="POST" action="{{ $usuario->exists ? route('admin.usuarios.update', $usuario->id) : route('admin.usuarios.store') }}">
@csrf @if($usuario->exists) @method('PUT') @endif
@foreach(['nombres' => 'Nombres','apellidos' => 'Apellidos','correo' => 'Correo electrónico','telefono' => 'Teléfono (opcional)'] as $campo => $etiqueta)
<label for="{{ $campo }}">{{ $etiqueta }}</label><input id="{{ $campo }}" name="{{ $campo }}" type="{{ $campo === 'correo' ? 'email' : 'text' }}" value="{{ old($campo, $usuario->$campo) }}" @required($campo !== 'telefono')>
@endforeach
<label for="estado">Estado</label><select id="estado" name="estado">@foreach(['activo','inactivo'] as $estado)<option @selected(old('estado', $usuario->estado) === $estado)>{{ $estado }}</option>@endforeach</select>
<label for="password">{{ $usuario->exists ? 'Nueva contraseña (vacío para conservarla)' : 'Contraseña' }}</label><input id="password" name="password" type="password" autocomplete="new-password" minlength="8" maxlength="72" @required(!$usuario->exists)>
<label for="password_confirmation">Confirmar contraseña</label><input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" @required(!$usuario->exists)>
<p>La contraseña debe incluir letras y números. No se muestra la contraseña guardada.</p>
<button type="submit">Guardar cuenta</button></form></section>
@endsection
