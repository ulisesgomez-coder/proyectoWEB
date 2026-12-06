<?php

namespace Tests\Feature;

use App\Models\Usuario;
use App\Models\Producto;
use App\Models\Orden;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProyectoFinalTest extends TestCase
{
    private Usuario $a;
    private Usuario $b;
    private Producto $producto;

    protected function setUp(): void
    {
        parent::setUp();
        // Estas pruebas solo crean datos dentro de una conexión SQLite en memoria.
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:'
        ]);
        DB::purge('sqlite');
        if (DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new \RuntimeException('La prueba requiere SQLite en memoria.');
        }
        $this->artisan('migrate', ['--database' => 'sqlite', '--force' => true])->assertExitCode(0);
        $rol = DB::table('roles')->insertGetId(['nombre' => 'cliente']);
        $this->a = Usuario::create([
            'rol_id' => $rol,
            'nombres' => 'Cliente',
            'apellidos' => 'A',
            'correo' => 'a@example.com',
            'contrasena' => 'hash-prueba',
            'estado' => 'activo'
        ]);
        $this->b = Usuario::create([
            'rol_id' => $rol,
            'nombres' => 'Cliente',
            'apellidos' => 'B',
            'correo' => 'b@example.com',
            'contrasena' => 'hash-prueba',
            'estado' => 'activo'
        ]);
        $huerto = DB::table('huertos')->insertGetId([
            'propietario_id' => $this->a->id,
            'nombre' => 'Huerto prueba',
            'direccion' => 'Dirección prueba',
            'estado' => 'activo'
        ]);
        $this->producto = Producto::create([
            'huerto_id' => $huerto,
            'nombre' => 'Jitomates prueba',
            'unidad' => 'kg',
            'precio_unitario' => '25.50',
            'existencias' => '10.000',
            'estado' => 'disponible'
        ]);
    }

    private function crear(): int
    {
        Sanctum::actingAs($this->a, ['client']);
        return $this->postJson('/api/v1/client/mis-registros', ['producto_id' => $this->producto->id, 'cantidad' => '2.000'])
            ->assertCreated()->json('data.id');
    }

    private function admin(int $nivel = 3)
    {
        $admin = \App\Models\Administrador::create([
            'nombre_completo' => 'Administrador de prueba', 'usuario' => 'admin'.$nivel,
            'email' => 'admin'.$nivel.'@example.com', 'password' => bcrypt('Prueba12345'),
            'activo' => true, 'nivel' => $nivel,
        ]);
        $this->actingAs($admin, 'admin');
        return $admin;
    }

    public function test_panel_exige_sesion_y_permisos(): void
    {
        $this->get('/administracion/productos')->assertRedirect();
        $this->admin(1);
        $this->get('/administracion/productos')->assertOk();
        $this->get('/administracion/productos/nuevo')->assertForbidden();
        $this->get('/administracion/usuarios')->assertForbidden();
        $this->delete('/administracion/productos/'.$this->producto->id)->assertForbidden();
    }

    public function test_admin_puede_ver_los_modulos_y_formularios(): void
    {
        $this->admin();
        foreach (['', '/usuarios', '/usuarios/nuevo', '/productos', '/productos/nuevo', '/productos/'.$this->producto->id.'/editar', '/usuarios/'.$this->a->id.'/editar'] as $ruta) {
            $this->get('/administracion'.$ruta)->assertOk();
        }
        $this->get('/administracion')->assertDontSee('Próximamente');
    }

    public function test_creacion_cliente_auditada_con_password_protegido(): void
    {
        $this->admin();
        $this->post('/administracion/usuarios', [
            'nombres' => 'Nuevo', 'apellidos' => 'Cliente', 'correo' => 'nuevo@example.com',
            'estado' => 'activo', 'password' => 'Prueba12345', 'password_confirmation' => 'Prueba12345',
            'rol_id' => 999,
        ])->assertRedirect(route('admin.usuarios.index'));
        $cuenta = Usuario::where('correo', 'nuevo@example.com')->firstOrFail();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('Prueba12345', $cuenta->contrasena));
        $this->assertSame($this->a->rol_id, $cuenta->rol_id);
        $this->assertDatabaseHas('registros_actividad', ['accion' => 'usuario.creado']);
    }

    public function test_desactivar_cliente_revoca_tokens(): void
    {
        $this->a->createToken('prueba', ['client']);
        $this->admin();
        $this->put('/administracion/usuarios/'.$this->a->id, [
            'nombres' => 'Cliente', 'apellidos' => 'Prueba', 'correo' => $this->a->correo, 'estado' => 'inactivo',
        ])->assertRedirect(route('admin.usuarios.index'));
        $this->assertSame(0, $this->a->tokens()->count());
    }

    public function test_producto_registra_ajuste_y_borrado_logico(): void
    {
        $this->admin();
        $this->put('/administracion/productos/'.$this->producto->id, [
            'huerto_id' => $this->producto->huerto_id, 'nombre' => 'Producto editado', 'unidad' => 'kg',
            'precio_unitario' => '30.00', 'existencias' => '12.000', 'estado' => 'disponible',
        ])->assertRedirect(route('admin.productos.index'));
        $this->assertDatabaseHas('movimientos_inventario', ['producto_id' => $this->producto->id, 'tipo' => 'ajuste', 'cantidad' => 2]);
        $this->delete('/administracion/productos/'.$this->producto->id)->assertRedirect();
        $this->assertNotNull($this->producto->fresh()->eliminado_en);
    }

    public function test_recaptcha_rechaza_sin_prueba_y_host_incorrecto(): void
    {
        config(['integraciones.recaptcha_enabled' => true, 'integraciones.recaptcha_secret' => 'prueba', 'integraciones.recaptcha_hosts' => ['localhost']]);
        $this->postJson('/api/v1/client/register', [])->assertUnprocessable();
        \Illuminate\Support\Facades\Http::fake(['www.google.com/*' => \Illuminate\Support\Facades\Http::response(['success' => true, 'hostname' => 'ajeno.test'])]);
        $this->postJson('/api/v1/client/register', ['recaptcha_token' => 'prueba'])->assertUnprocessable();
    }

    public function test_recaptcha_valido_permite_registro(): void
    {
        config(['integraciones.recaptcha_enabled' => true, 'integraciones.recaptcha_secret' => 'prueba', 'integraciones.recaptcha_hosts' => ['localhost']]);
        \Illuminate\Support\Facades\Http::fake(['www.google.com/*' => \Illuminate\Support\Facades\Http::response(['success' => true, 'hostname' => 'localhost'])]);
        $this->postJson('/api/v1/client/register', ['recaptcha_token' => 'prueba', 'nombres' => 'Nuevo', 'apellidos' => 'Cliente', 'correo' => 'captcha@example.com', 'password' => 'Prueba12345', 'password_confirmation' => 'Prueba12345'])->assertCreated();
    }

    public function test_avatar_cloudinary_se_firma_y_se_asocia_al_token(): void
    {
        config(['integraciones.cloudinary' => ['cloud' => 'demo', 'key' => 'key-prueba', 'secret' => 'secret-prueba']]);
        \Illuminate\Support\Facades\Http::fake(['api.cloudinary.com/*' => \Illuminate\Support\Facades\Http::response(['secure_url' => 'https://res.cloudinary.com/demo/image/upload/v1/avatar.jpg'])]);
        Sanctum::actingAs($this->a, ['client']);
        $imagen = \Illuminate\Http\UploadedFile::fake()->createWithContent('avatar.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jN1sAAAAASUVORK5CYII='));
        $this->post('/api/v1/client/perfil/avatar', ['imagen' => $imagen], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.cliente.avatar_url', 'https://res.cloudinary.com/demo/image/upload/c_fill,g_auto,w_320,h_320,f_auto,q_auto/v1/avatar.jpg');
        $this->assertNull($this->b->fresh()->avatar_url);
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => str_contains($r->url(), 'api.cloudinary.com') && str_contains($r->body(), 'name="signature"') && !str_contains($r->body(), 'secret-prueba'));
    }

    public function test_avatar_sin_token_es_401(): void
    {
        $this->postJson('/api/v1/client/perfil/avatar', [])->assertUnauthorized();
    }

    public function test_oauth_ticket_exige_verificador_y_solo_se_usa_una_vez(): void
    {
        config(['integraciones.google_enabled' => true]);
        $codigo = str_repeat('a', 64);
        $verifier = str_repeat('b', 64);
        \Illuminate\Support\Facades\Cache::put('oauth:'.hash('sha256', $codigo), ['id' => $this->a->id, 'challenge' => hash('sha256', $verifier)], 90);
        $this->postJson('/api/v1/client/oauth/exchange', ['codigo' => $codigo, 'verifier' => str_repeat('c', 64)])->assertUnauthorized();
        $this->postJson('/api/v1/client/oauth/exchange', compact('codigo', 'verifier'))->assertOk()->assertJsonPath('data.cliente.id', $this->a->id);
        $this->postJson('/api/v1/client/oauth/exchange', compact('codigo', 'verifier'))->assertUnauthorized();
    }

    private function sesionStripe(array $datos): array
    {
        return ['id' => 'cs_test_prueba', 'livemode' => false, 'metadata' => $datos['metadata'],
            'client_reference_id' => $datos['client_reference_id'], 'amount_total' => $datos['line_items'][0]['price_data']['unit_amount'],
            'currency' => 'mxn', 'status' => 'open', 'payment_status' => 'unpaid', 'url' => 'https://checkout.stripe.com/prueba'];
    }

    public function test_checkout_no_paga_hasta_confirmar_y_no_descuenta_dos_veces(): void
    {
        config(['integraciones.stripe_enabled' => true]);
        $id = $this->crear();
        $sesion = [];
        $mock = \Mockery::mock(\App\Services\StripeGateway::class);
        $mock->shouldReceive('crear')->once()->andReturnUsing(function ($datos) use (&$sesion) {
            return $sesion = $this->sesionStripe($datos);
        });
        $mock->shouldReceive('consultar')->once()->andReturnUsing(function () use (&$sesion) {
            return [...$sesion, 'status' => 'complete', 'payment_status' => 'paid'];
        });
        $this->app->instance(\App\Services\StripeGateway::class, $mock);
        $pid = $this->postJson('/api/v1/client/stripe/checkout', ['orden_id' => $id, 'clave_operacion' => (string)\Illuminate\Support\Str::uuid()])
            ->assertOk()->assertJsonPath('data.pago.estado', 'procesando')->json('data.pago.id');
        $this->assertSame('procesando_pago', Orden::find($id)->estado);
        $this->postJson('/api/v1/client/pagos/'.$pid.'/confirmar')->assertOk()->assertJsonPath('data.estado', 'aprobado');
        $this->postJson('/api/v1/client/pagos/'.$pid.'/confirmar')->assertOk();
        $this->assertSame('pagado', Orden::find($id)->estado);
        $this->assertSame('8.000', $this->producto->fresh()->existencias);
    }

    public function test_stripe_impide_pedido_ajeno_y_monto_inyectado(): void
    {
        config(['integraciones.stripe_enabled' => true]);
        $id = $this->crear();
        Sanctum::actingAs($this->b, ['client']);
        $this->postJson('/api/v1/client/stripe/checkout', ['orden_id' => $id, 'clave_operacion' => (string)\Illuminate\Support\Str::uuid()])->assertForbidden();
        Sanctum::actingAs($this->a, ['client']);
        $this->postJson('/api/v1/client/stripe/checkout', ['orden_id' => $id, 'clave_operacion' => (string)\Illuminate\Support\Str::uuid(), 'monto' => 1])->assertUnprocessable();
    }

    public function test_webhook_sin_firma_no_modifica_pagos(): void
    {
        config(['integraciones.stripe_enabled' => true, 'integraciones.stripe_webhook_secret' => 'whsec_prueba']);
        $this->postJson('/api/v1/stripe/webhook', ['type' => 'checkout.session.completed'])->assertBadRequest();
        $this->assertSame(0, \App\Models\Pago::count());
    }

    public function test_google_crea_cliente_verificado_y_no_vincula_correo_existente(): void
    {
        config(['integraciones.google_enabled' => true, 'integraciones.frontend_url' => 'http://localhost:4201']);
        $google = new \Laravel\Socialite\Two\User();
        $google->map(['id' => 'google-prueba', 'email' => 'social@example.com', 'name' => 'Cliente Google']);
        $google->setRaw(['email_verified' => true, 'given_name' => 'Cliente', 'family_name' => 'Google']);
        $driver = \Mockery::mock();
        $driver->shouldReceive('user')->andReturn($google);
        \Laravel\Socialite\Facades\Socialite::shouldReceive('driver')->with('google')->andReturn($driver);
        $this->withSession(['google_challenge' => str_repeat('a', 64)])->get('/oauth/google/callback')
            ->assertRedirectContains('/oauth/retorno#codigo=');
        $this->assertDatabaseHas('usuarios', ['google_id' => 'google-prueba', 'correo' => 'social@example.com']);
        $google->map(['id' => 'google-otro', 'email' => $this->a->correo, 'name' => 'Otro']);
        $this->withSession(['google_challenge' => str_repeat('a', 64)])->get('/oauth/google/callback')
            ->assertRedirect('http://localhost:4201/login?motivo=google');
        $this->assertNull($this->a->fresh()->google_id);
    }

    public function test_webhook_firmado_confirma_una_sola_vez(): void
    {
        config(['integraciones.stripe_enabled' => true, 'integraciones.stripe_webhook_secret' => 'whsec_prueba']);
        $id = $this->crear();
        $sesion = [];
        $mock = \Mockery::mock(\App\Services\StripeGateway::class);
        $mock->shouldReceive('crear')->once()->andReturnUsing(function ($datos) use (&$sesion) {
            return $sesion = $this->sesionStripe($datos);
        });
        $this->app->instance(\App\Services\StripeGateway::class, $mock);
        $this->postJson('/api/v1/client/stripe/checkout', ['orden_id' => $id, 'clave_operacion' => (string)\Illuminate\Support\Str::uuid()])->assertOk();
        $sesion['object'] = 'checkout.session';
        $sesion['payment_status'] = 'paid';
        $sesion['status'] = 'complete';
        $payload = json_encode(['id' => 'evt_test', 'object' => 'event', 'livemode' => false, 'type' => 'checkout.session.completed', 'data' => ['object' => $sesion]]);
        $tiempo = time();
        $firma = 't='.$tiempo.',v1='.hash_hmac('sha256', $tiempo.'.'.$payload, 'whsec_prueba');
        for ($i = 0; $i < 2; $i++) {
            $this->call('POST', '/api/v1/stripe/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $firma], $payload)->assertOk();
        }
        $this->assertSame('pagado', Orden::find($id)->estado);
        $this->assertSame(1, \App\Models\Pago::where('estado', 'aprobado')->count());
    }
}
