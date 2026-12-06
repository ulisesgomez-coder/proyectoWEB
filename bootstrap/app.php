<?php

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Redirección para visitantes de las páginas administrativas.
        $middleware->redirectGuestsTo(function (Request $request) {
            if ($request->is(
                'administracion',
                'administracion/*',
                'administrador'
            )) {
                return route('admin.login');
            }

            return route('login');
        });

        // Middleware de las páginas web existentes.
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Los errores de las rutas de la API deben responder en JSON.
        $exceptions->shouldRenderJsonWhen(
            function (Request $request, \Throwable $exception): bool {
                return $request->is('api', 'api/*')
                    || $request->expectsJson();
            }
        );

        // Estructura uniforme para los errores de la API.
        $exceptions->respond(function (Response $response) {
            if (! request()->is('api', 'api/*')) {
                return $response;
            }

            $status = $response->getStatusCode();

            if ($status < 400) {
                return $response;
            }

            $message = match ($status) {
                400 => 'La solicitud no es válida.',
                401 => 'Se requiere autenticación.',
                403 => 'No tienes permiso para realizar esta operación.',
                404 => 'El recurso solicitado no existe.',
                405 => 'El método HTTP no está permitido para esta ruta.',
                409 => 'La operación entra en conflicto con los datos existentes.',
                413 => 'El archivo o la solicitud supera el tamaño permitido.',
                415 => 'El formato del contenido enviado no está permitido.',
                422 => 'Los datos enviados no son válidos.',
                429 => 'Demasiadas solicitudes. Inténtalo más tarde.',
                default => $status >= 500
                    ? 'Ocurrió un error interno al procesar la solicitud.'
                    : 'No fue posible procesar la solicitud.',
            };

            $errors = null;

            // Conservar los detalles de los errores de validación.
            if ($status === 422) {
                $original = json_decode($response->getContent(), true);

                if (
                    is_array($original)
                    && isset($original['errors'])
                    && is_array($original['errors'])
                ) {
                    $errors = $original['errors'];
                }
            }

            $jsonResponse = response()->json([
                'success' => false,
                'message' => $message,
                'data' => null,
                'errors' => $errors,
            ], $status);

            // Conservar los encabezados necesarios.
            foreach (['Allow', 'Retry-After'] as $header) {
                if ($response->headers->has($header)) {
                    $jsonResponse->headers->set(
                        $header,
                        $response->headers->get($header)
                    );
                }
            }

            return $jsonResponse;
        });
    })
    ->create();
