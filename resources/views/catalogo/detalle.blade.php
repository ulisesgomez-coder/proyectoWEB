@extends('layouts.app')

@section('titulo', $huerto->nombre)

@section('content')
    <section class="py-8">
        <a href="{{ route('huertos') }}" class="text-green-700 underline">
            ← Volver al catálogo de huertos
        </a>

        <h1 class="my-6 text-3xl font-bold">{{ $huerto->nombre }}</h1>

        @if ($huerto->ruta_imagen)
            <img
                src="{{ (str_starts_with($huerto->ruta_imagen ?? '', 'https://') ? $huerto->ruta_imagen : asset('storage/'.$huerto->ruta_imagen)) }}"
                alt="Imagen de {{ $huerto->nombre }}"
                class="mb-6 rounded-lg"
                style="width: 100%; max-height: 520px; object-fit: contain;"
            >
        @endif

        <dl class="rounded-lg border bg-white p-6">
            @foreach ([
                'Descripción' => $huerto->descripcion,
                'Ciudad' => $huerto->ciudad,
                'Dirección' => $huerto->direccion,
                'Superficie (m²)' => $huerto->area_m2,
            ] as $etiqueta => $valor)
                <div class="mb-4">
                    <dt class="font-bold">{{ $etiqueta }}</dt>
                    <dd style="white-space: pre-wrap; overflow-wrap: anywhere;">{{ filled($valor) ? $valor : 'Sin información disponible' }}</dd>
                </div>
            @endforeach
        </dl>
    </section>
@endsection
