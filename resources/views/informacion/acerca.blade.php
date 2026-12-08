@extends('layouts.app')

@section('titulo', 'Acerca de')

@section('content')
    <section class="py-8">
        <p class="mb-2 text-sm font-semibold uppercase tracking-wider text-green-700">Nuestra comunidad</p>
        <h1 class="mb-6 text-4xl font-bold">Acerca de HuertiCUT</h1>

        <div class="rounded-lg border bg-white p-8">
            <p class="mb-6 text-lg">HuertiCUT es un proyecto académico para la gestión de huertos urbanos compartidos y la distribución de sus cosechas. Conecta la información de los huertos con un catálogo de productos y un espacio para gestionar pedidos.</p>

            <h2 class="mb-3 text-2xl font-bold">Nuestro propósito</h2>
            <p class="mb-6">Facilitar la consulta de los espacios de cultivo, dar a conocer sus productos y promover la participación en una comunidad interesada en los huertos urbanos.</p>

            <h2 class="mb-3 text-2xl font-bold">¿Qué puedes hacer?</h2>
            <ul class="mb-6 list-disc space-y-2 pl-6">
                <li>Explorar las imágenes, la ubicación y las características de los huertos.</li>
                <li>Consultar productos disponibles en la aplicación pública.</li>
                <li>Crear una cuenta de cliente y gestionar tus pedidos y apartados.</li>
                <li>Administrar huertos, productos y cuentas desde el área autorizada.</li>
            </ul>

            <h2 class="mb-3 text-2xl font-bold">Equipo 06</h2>
            <ul class="mb-6 space-y-2">
                <li>Gomez Guzman Jonathan Ulises</li>
                <li>Gomez Salcedo Sonia</li>
            </ul>
            <p class="mb-6">Los pagos de esta versión académica se realizan en un entorno de prueba, sin cobros reales.</p>
            <a href="{{ route('huertos') }}" class="font-semibold text-green-700 underline">Explorar los huertos →</a>
        </div>
    </section>
@endsection
