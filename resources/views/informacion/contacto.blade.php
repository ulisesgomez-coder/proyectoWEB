@extends('layouts.app')

@section('titulo', 'Contacto')

@section('content')
    <section class="py-8">
        <p class="mb-2 text-sm font-semibold uppercase tracking-wider text-green-700">Estamos en contacto</p>
        <h1 class="mb-6 text-4xl font-bold">Contacto</h1>

        <div class="rounded-lg border bg-white p-8">
            <h2 class="mb-3 text-2xl font-bold">Escríbenos sobre HuertiCUT</h2>
            <p class="mb-6">Si tienes dudas sobre el proyecto, sugerencias o encuentras un problema al utilizar la plataforma, puedes comunicarte con el equipo por correo electrónico.</p>

            <dl class="mb-6">
                <dt class="font-bold">Responsable de contacto</dt>
                <dd class="mb-4">Gomez Guzman Jonathan Ulises · Equipo 06</dd>
                <dt class="font-bold">Correo electrónico</dt>
                <dd style="overflow-wrap: anywhere;">
                    <a href="mailto:jony.gmz@outlook.com" class="text-green-700 underline">jony.gmz@outlook.com</a>
                </dd>
            </dl>

            <a
                href="mailto:jony.gmz@outlook.com?subject=Consulta%20sobre%20HuertiCUT"
                class="inline-block rounded-lg bg-green-700 px-6 py-3 font-semibold text-white"
            >
                Escribir un correo
            </a>
            <p class="mt-4 text-sm text-gray-600">El botón abre tu aplicación de correo. También puedes copiar la dirección y escribir desde Outlook.</p>
            <p class="mt-4 text-sm text-gray-600">Para reportar un problema, indica en qué pantalla ocurrió y qué estabas haciendo. No incluyas contraseñas ni claves de acceso.</p>
        </div>
    </section>
@endsection
