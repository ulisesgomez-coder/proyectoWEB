@extends('layouts.app')
@section('titulo', 'Usuarios')
@section('content')
@include('administracion.modulos-estilo')
<section class="mod-panel">
<a href="{{ route('administracion') }}">← Panel administrativo</a><h1>Usuarios</h1>
<a class="mod-boton" href="{{ route('admin.usuarios.create') }}">Registrar cliente</a>
<div class="mod-tabla"><table><thead><tr><th>Nombre</th><th>Correo</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>
@forelse($usuarios as $usuario)<tr><td>{{ $usuario->nombres }} {{ $usuario->apellidos }}</td><td>{{ $usuario->correo }}</td><td>{{ $usuario->estado }}</td><td><a class="mod-boton" href="{{ route('admin.usuarios.edit', $usuario->id) }}">Editar</a></td></tr>
@empty<tr><td colspan="4">No hay clientes registrados.</td></tr>@endforelse
</tbody></table></div>{{ $usuarios->links() }}
<h2>Administradores (consulta)</h2><div class="mod-tabla"><table><thead><tr><th>Nombre</th><th>Correo</th><th>Nivel</th><th>Estado</th></tr></thead><tbody>
@foreach($administradores as $admin)<tr><td>{{ $admin->nombre_completo }}</td><td>{{ $admin->email }}</td><td>{{ $admin->nivel }}</td><td>{{ $admin->activo ? 'Activo' : 'Inactivo' }}</td></tr>@endforeach
</tbody></table></div></section>
@endsection
