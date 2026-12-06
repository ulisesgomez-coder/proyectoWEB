@extends('layouts.app')
@section('titulo', 'Productos')
@section('content')
@include('administracion.modulos-estilo')
<section class="mod-panel">
<a href="{{ route('administracion') }}">← Panel administrativo</a>
<h1>Productos</h1>
@can('crear')<a class="mod-boton" href="{{ route('admin.productos.create') }}">Registrar producto</a>@endcan
<form method="GET"><label for="q">Buscar por nombre</label><input id="q" name="q" value="{{ $q }}" maxlength="150"><button>Buscar</button></form>
<div class="mod-tabla"><table><thead><tr><th>Producto</th><th>Huerto</th><th>Precio</th><th>Existencias</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>
@forelse($productos as $producto)
<tr><td>{{ $producto->nombre }}</td><td>{{ $producto->huerto?->nombre }}</td><td>${{ $producto->precio_unitario }}</td><td>{{ $producto->existencias }} {{ $producto->unidad }}</td><td>{{ $producto->estado }}</td><td>
@can('editar')<a class="mod-boton" href="{{ route('admin.productos.edit', $producto->id) }}">Editar</a>@endcan
@can('eliminar')<form method="POST" action="{{ route('admin.productos.destroy', $producto->id) }}" onsubmit="return confirm('¿Retirar este producto del catálogo? Los pedidos existentes se conservarán.')">@csrf @method('DELETE')<button>Retirar</button></form>@endcan
</td></tr>
@empty<tr><td colspan="6">No se encontraron productos.</td></tr>@endforelse
</tbody></table></div>{{ $productos->links() }}
</section>
@endsection
