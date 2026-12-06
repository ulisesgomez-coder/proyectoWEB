@extends('layouts.app')
@section('titulo', 'Guardar producto')
@section('content')
@include('administracion.modulos-estilo')
<section class="mod-panel mod-form">
<a href="{{ route('admin.productos.index') }}">← Productos</a>
<h1>{{ $producto->exists ? 'Editar producto' : 'Registrar producto' }}</h1>
<form method="POST" enctype="multipart/form-data" action="{{ $producto->exists ? route('admin.productos.update', $producto->id) : route('admin.productos.store') }}">
@csrf @if($producto->exists) @method('PUT') @endif
<label for="huerto_id">Huerto activo</label><select id="huerto_id" name="huerto_id" required><option value="">Selecciona un huerto</option>@foreach($huertos as $huerto)<option value="{{ $huerto->id }}" @selected(old('huerto_id', $producto->huerto_id) == $huerto->id)>{{ $huerto->nombre }}</option>@endforeach</select>
<label for="nombre">Nombre</label><input id="nombre" name="nombre" required maxlength="150" value="{{ old('nombre', $producto->nombre) }}">
<label for="descripcion">Descripción</label><textarea id="descripcion" name="descripcion" maxlength="5000">{{ old('descripcion', $producto->descripcion) }}</textarea>
<label for="unidad">Unidad</label><select id="unidad" name="unidad">@foreach(['kg','g','pieza','manojo'] as $unidad)<option @selected(old('unidad', $producto->unidad) === $unidad)>{{ $unidad }}</option>@endforeach</select>
<label for="precio_unitario">Precio unitario (MXN)</label><input id="precio_unitario" name="precio_unitario" type="number" min="0.01" step="0.01" required value="{{ old('precio_unitario', $producto->precio_unitario) }}">
<label for="existencias">Existencias disponibles (sin incluir las ya reservadas)</label><input id="existencias" name="existencias" type="number" min="0" step="0.001" required value="{{ old('existencias', $producto->existencias) }}">
<label for="estado">Estado</label><select id="estado" name="estado">@foreach(['disponible','agotado','inactivo'] as $estado)<option @selected(old('estado', $producto->estado) === $estado)>{{ $estado }}</option>@endforeach</select>
<label for="fecha_cosecha">Fecha de cosecha</label><input type="date" id="fecha_cosecha" name="fecha_cosecha" value="{{ old('fecha_cosecha', $producto->fecha_cosecha?->format('Y-m-d')) }}">
<label for="disponible_hasta">Disponible hasta</label><input type="date" id="disponible_hasta" name="disponible_hasta" value="{{ old('disponible_hasta', $producto->disponible_hasta?->format('Y-m-d')) }}">
<label for="imagen">Imagen JPG, PNG o WebP (máximo 4 MB)</label><input type="file" id="imagen" name="imagen" accept="image/jpeg,image/png,image/webp">
<button type="submit">Guardar producto</button>
</form></section>
@endsection
