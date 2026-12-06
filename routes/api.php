<?php

use App\Http\Controllers\Api\V1\Admin\AuthController;
use App\Http\Controllers\Api\V1\Admin\UsuarioAdminController;
use App\Http\Controllers\Api\V1\Client\AuthController as ClienteAuthController;
use App\Http\Controllers\Api\V1\Client\CatalogoController;
use App\Http\Controllers\Api\V1\Client\PerfilController;
use App\Http\Controllers\Api\V1\HuertoApiController;
use App\Http\Controllers\Api\V1\ProductoApiController;
use App\Http\Controllers\Api\V1\Client\PedidoController;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;

Route::prefix('v1')->group(function () {

    // Comprobar el funcionamiento de la API.
    Route::get('/estado', function () {
        return response()->json([
            'success' => true,
            'message' => 'La API de HuertiCUT está funcionando.',
            'data' => [
                'version' => 'v1',
            ],
            'errors' => null,
        ], 200);
    });

    Route::get('/client/informacion', [CatalogoController::class, 'informacion'])
        ->name('api.client.informacion');

    // Catálogo público del cliente.
    Route::get('/client/catalogo', [CatalogoController::class, 'index'])
        ->name('api.client.catalogo.index');

    Route::get('/client/catalogo/{id}', [CatalogoController::class, 'show'])
        ->name('api.client.catalogo.show');

    // Registro de clientes.
    Route::post('/client/register', [ClienteAuthController::class, 'register'])
        ->middleware('throttle:10,1')
        ->middleware(\App\Http\Middleware\VerificarRecaptcha::class)
        ->name('api.client.register');

    // Inicio de sesión de clientes.
    Route::post('/client/login', [ClienteAuthController::class, 'login'])
        ->middleware('throttle:10,1')
        ->name('api.client.login');

    // Inicio de sesión administrativo.
    Route::post('/admin/login', [AuthController::class, 'login'])
        ->middleware('throttle:10,1')
        ->name('api.admin.login');

    // Área protegida del cliente.
    Route::prefix('client')
        ->name('api.client.')
        ->middleware([
            'auth:sanctum',
            \App\Http\Middleware\VerificarCliente::class,
            CheckAbilities::class . ':client',
        ])
        ->group(function () {

            Route::get('/pagos', [\App\Http\Controllers\Api\V1\Client\PagoController::class, 'index'])->name('pagos.index');
            Route::get('/operaciones/{id}/pago', [\App\Http\Controllers\Api\V1\Client\PagoController::class, 'operacion'])->whereNumber('id')->name('pagos.operacion');
            Route::post('/pagos', [\App\Http\Controllers\Api\V1\Client\PagoController::class, 'store'])->middleware('throttle:20,1')->name('pagos.store');
            Route::get('/pagos/{id}', [\App\Http\Controllers\Api\V1\Client\PagoController::class, 'show'])->whereNumber('id')->name('pagos.show');
            Route::post('/pagos/{id}/confirmar', [\App\Http\Controllers\Api\V1\Client\PagoController::class, 'confirmar'])->whereNumber('id')->middleware('throttle:20,1')->name('pagos.confirmar');
            Route::get('/mis-apartados', [PedidoController::class, 'index'])->name('apartados.index');
            Route::post('/mis-apartados', [PedidoController::class, 'store'])->middleware('throttle:20,1')->name('apartados.store');
            Route::get('/mis-apartados/{id}', [PedidoController::class, 'show'])->whereNumber('id')->name('apartados.show');
            Route::patch('/mis-apartados/{id}/cancelar', [PedidoController::class, 'cancel'])->whereNumber('id')->name('apartados.cancel');
            Route::get('/mis-registros', [PedidoController::class, 'index'])->name('pedidos.index');
            Route::post('/mis-registros', [PedidoController::class, 'store'])->middleware('throttle:20,1')->name('pedidos.store');
            Route::get('/mis-registros/{id}', [PedidoController::class, 'show'])->whereNumber('id')->name('pedidos.show');
            Route::patch('/mis-registros/{id}/cancelar', [PedidoController::class, 'cancel'])->whereNumber('id')->name('pedidos.cancel');

            Route::get('/perfil', [ClienteAuthController::class, 'perfil'])
                ->name('perfil');

            Route::match(
                ['put', 'patch'],
                '/perfil',
                [PerfilController::class, 'update']
            )->name('perfil.update');

            Route::post('/logout', [ClienteAuthController::class, 'logout'])
                ->name('logout');
        });

    Route::prefix('admin')
        ->name('api.admin.')
        ->middleware([
            'auth:sanctum',
            'can:consultar',
            CheckAbilities::class . ':admin',
        ])
        ->group(function () {

            Route::get('/huertos', [HuertoApiController::class, 'index'])
                ->name('huertos.index');

            Route::get('/huertos/{id}', [HuertoApiController::class, 'show'])
                ->name('huertos.show');
        });

    // Área administrativa protegida.
    Route::prefix('admin')
        ->name('api.admin.')
        ->middleware([
            'auth:sanctum',
            'can:consultar',
            CheckAbilities::class . ':admin',
        ])
        ->group(function () {

            // Cuenta administrativa autenticada.
            Route::get('/me', [AuthController::class, 'me'])
                ->name('me');

            Route::post('/logout', [AuthController::class, 'logout'])
                ->name('logout');

            // Administración de cuentas: exclusivamente nivel 3.
            Route::middleware('can:administrar-cuentas')
                ->group(function () {

                    Route::get(
                        '/usuarios',
                        [UsuarioAdminController::class, 'index']
                    )->name('usuarios.index');

                    Route::patch(
                        '/usuarios/{id}/estado',
                        [UsuarioAdminController::class, 'updateEstado']
                    )->name('usuarios.estado');

                    Route::get(
                        '/roles',
                        [UsuarioAdminController::class, 'roles']
                    )->name('roles.index');
                });

            // Huertos: creación, actualización y eliminación protegidas.
            Route::post('/huertos', [HuertoApiController::class, 'store'])
                ->middleware('can:crear')
                ->name('huertos.store');

            Route::match(
                ['put', 'patch'],
                '/huertos/{id}',
                [HuertoApiController::class, 'update']
            )
                ->middleware('can:editar')
                ->name('huertos.update');

            Route::delete('/huertos/{id}', [HuertoApiController::class, 'destroy'])
                ->middleware('can:eliminar')
                ->name('huertos.destroy');

            // Productos: consultas y operaciones protegidas.
            Route::get('/productos', [ProductoApiController::class, 'index'])
                ->name('productos.index');

            Route::get('/productos/{id}', [ProductoApiController::class, 'show'])
                ->name('productos.show');

            Route::post('/productos', [ProductoApiController::class, 'store'])
                ->middleware('can:crear')
                ->name('productos.store');

            Route::match(
                ['put', 'patch'],
                '/productos/{id}',
                [ProductoApiController::class, 'update']
            )
                ->middleware('can:editar')
                ->name('productos.update');

            Route::delete(
                '/productos/{id}',
                [ProductoApiController::class, 'destroy']
            )
                ->middleware('can:eliminar')
                ->name('productos.destroy');
        });
});

Route::post('/v1/client/oauth/exchange', [\App\Http\Controllers\GoogleClienteController::class, 'intercambiar'])->middleware('throttle:10,1');
Route::post('/v1/stripe/webhook', [\App\Http\Controllers\Api\V1\Client\StripeController::class, 'webhook']);
Route::prefix('v1/client')->middleware(['auth:sanctum', \App\Http\Middleware\VerificarCliente::class, CheckAbilities::class.':client'])->group(function () {
    Route::post('/perfil/avatar', [\App\Http\Controllers\Api\V1\Client\AvatarController::class, 'store'])->middleware('throttle:5,1');
    Route::post('/stripe/checkout', [\App\Http\Controllers\Api\V1\Client\StripeController::class, 'checkout'])->middleware('throttle:10,1');
});
