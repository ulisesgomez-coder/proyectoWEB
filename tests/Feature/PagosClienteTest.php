<?php

namespace Tests\Feature;

use App\Models\Usuario;
use App\Models\Producto;
use App\Models\Orden;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PagosClienteTest extends TestCase
{
    public function test_integracion_http_con_simulador_local(): void
    {
        if (getenv('PROBAR_PASARELA_HTTP') !== '1') {
            $this->markTestSkipped('Requiere iniciar tools/pasarela_simulada.py y PROBAR_PASARELA_HTTP=1.');
        }
        config(['pagos.clave_archivo' => storage_path('app/private/pasarela-simulada/clave.txt')]);
        \Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory());
        $id = $this->crear();
        $this->postJson('/api/v1/client/pagos', $this->cuerpo($id))
            ->assertOk()->assertJsonPath('data.estado', 'aprobado')
            ->assertJsonPath('data.estado_operacion', 'pagado');
        $this->assertSame(1, \App\Models\Pago::count());
    }

    private string $claveArchivo;
    private Usuario $a;
    private Usuario $b;
    private Producto $producto;

    protected function setUp(): void
    {
        parent::setUp();
        $this->claveArchivo = tempnam(sys_get_temp_dir(), 'pasarela-test-');
        file_put_contents($this->claveArchivo, str_repeat('a', 64));
        config(['pagos.clave_archivo' => $this->claveArchivo, 'pagos.url' => 'http://127.0.0.1:8091']);
        \Illuminate\Support\Facades\Http::preventStrayRequests();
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

    protected function tearDown(): void
    {
        if (isset($this->claveArchivo) && is_file($this->claveArchivo)) {
            unlink($this->claveArchivo);
        }
        parent::tearDown();
    }

    private function cuerpo(int $id, string $instrumento = 'aprobacion'): array
    {
        return ['orden_id' => $id, 'metodo' => 'tarjeta', 'instrumento_prueba' => $instrumento,
            'clave_operacion' => (string)\Illuminate\Support\Str::uuid()];
    }

    private function pasarela(string $estado = 'aprobado', string $codigo = 'aprobado', bool $montoIncorrecto = false): void
    {
        \Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory());
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        \Illuminate\Support\Facades\Http::fake(function ($r) use ($estado, $codigo, $montoIncorrecto) {
            return \Illuminate\Support\Facades\Http::response([
                'serie' => $r['serie'], 'orden_id' => $r['orden_id'],
                'monto' => $montoIncorrecto ? '0.01' : $r['monto'], 'moneda' => 'MXN',
                'metodo' => $r['metodo'], 'estado' => $estado,
                'referencia' => 'SIM-'.strtoupper(substr(hash('sha256', $r['serie']), 0, 32)),
                'mensaje' => 'Resultado simulado: '.$codigo, 'codigo' => $codigo,
                'pagado_en' => $estado === 'aprobado' ? now()->toIso8601String() : null,
            ], 200);
        });
    }

    public function test_aprobado_guarda_identidad_serie_fecha_respuesta_y_actualiza_pedido(): void
    {
        $id = $this->crear();
        $this->pasarela();
        $r = $this->postJson('/api/v1/client/pagos', $this->cuerpo($id))->assertOk()
            ->assertJsonPath('data.estado', 'aprobado')->assertJsonPath('data.estado_operacion', 'pagado')
            ->assertJsonPath('data.usuario_id', $this->a->id)->assertJsonPath('data.monto', '51.00');
        $p = \App\Models\Pago::findOrFail($r->json('data.id'));
        $this->assertStringStartsWith('TXN-', $p->serie);
        $this->assertStringStartsWith('SIM-', $p->referencia);
        $this->assertNotNull($p->pagado_en);
        $this->assertSame('51.00', $p->respuesta_pasarela['monto']);
        $this->assertSame('8.000', $this->producto->fresh()->existencias);
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => $r['monto'] === '51.00' && $r->hasHeader('X-Simulador-Clave'));
    }

    public function test_rechazo_y_sin_fondos_conservan_pedido_sin_pago(): void
    {
        $id = $this->crear();
        foreach (['rechazado', 'fondos_insuficientes'] as $codigo) {
            $this->pasarela('rechazado', $codigo);
            $this->postJson('/api/v1/client/pagos', $this->cuerpo($id, $codigo === 'rechazado' ? 'rechazo' : 'sin_fondos'))
                ->assertOk()->assertJsonPath('data.estado', 'rechazado')->assertJsonPath('data.codigo', $codigo)
                ->assertJsonPath('data.pagado_en', null)->assertJsonPath('data.estado_operacion', 'pendiente');
        }
        $this->assertSame('8.000', $this->producto->fresh()->existencias);
    }

    public function test_repetir_misma_referencia_no_duplica_ni_vuelve_a_llamar_pasarela(): void
    {
        $id = $this->crear();
        $this->pasarela();
        $body = $this->cuerpo($id);
        $pid = $this->postJson('/api/v1/client/pagos', $body)->assertOk()->json('data.id');
        $this->postJson('/api/v1/client/pagos', $body)->assertOk()->assertJsonPath('data.id', $pid);
        $this->postJson('/api/v1/client/pagos', $this->cuerpo($id))->assertConflict();
        $this->assertSame(1, \App\Models\Pago::count());
        \Illuminate\Support\Facades\Http::assertSentCount(1);
    }

    public function test_no_admite_modificar_monto_usuario_estado_serie_o_referencia(): void
    {
        $id = $this->crear();
        foreach (['monto' => 1, 'usuario_id' => $this->b->id, 'estado' => 'aprobado', 'serie' => 'fake', 'referencia' => 'fake'] as $campo => $valor) {
            $this->postJson('/api/v1/client/pagos', array_merge($this->cuerpo($id), [$campo => $valor]))
                ->assertUnprocessable()->assertJsonValidationErrors($campo);
        }
        $this->assertSame(0, \App\Models\Pago::count());
        \Illuminate\Support\Facades\Http::assertNothingSent();
    }

    public function test_cliente_b_no_paga_ni_consulta_pagos_del_cliente_a(): void
    {
        $id = $this->crear();
        $this->pasarela();
        $pid = $this->postJson('/api/v1/client/pagos', $this->cuerpo($id))->assertOk()->json('data.id');
        Sanctum::actingAs($this->b, ['client']);
        $this->postJson('/api/v1/client/pagos', $this->cuerpo($id))->assertForbidden();
        $this->getJson('/api/v1/client/operaciones/'.$id.'/pago')->assertForbidden();
        $this->getJson('/api/v1/client/pagos/'.$pid)->assertForbidden();
        $this->postJson('/api/v1/client/pagos/'.$pid.'/confirmar')->assertForbidden();
        $this->getJson('/api/v1/client/pagos?usuario_id='.$this->a->id)->assertOk()->assertJsonCount(0, 'data.registros');
    }

    public function test_historial_solo_incluye_pagos_propios_y_no_secretos(): void
    {
        $id = $this->crear();
        $this->pasarela();
        $this->postJson('/api/v1/client/pagos', $this->cuerpo($id))->assertOk();
        $this->getJson('/api/v1/client/pagos')->assertOk()->assertJsonCount(1, 'data.registros')
            ->assertJsonPath('data.registros.0.orden_id', $id)->assertJsonMissingPath('data.registros.0.clave_operacion');
    }

    public function test_sin_token_no_hay_acceso(): void
    {
        $this->postJson('/api/v1/client/pagos', [])->assertUnauthorized();
        $this->getJson('/api/v1/client/pagos')->assertUnauthorized();
        $this->getJson('/api/v1/client/operaciones/1/pago')->assertUnauthorized();
        $this->getJson('/api/v1/client/pagos/1')->assertUnauthorized();
        $this->postJson('/api/v1/client/pagos/1/confirmar')->assertUnauthorized();
    }

    public function test_no_paga_inexistentes_cancelados_o_ya_pagados(): void
    {
        $id = $this->crear();
        $this->postJson('/api/v1/client/pagos', $this->cuerpo(999999))->assertNotFound();
        $this->patchJson('/api/v1/client/mis-registros/'.$id.'/cancelar')->assertOk();
        $this->postJson('/api/v1/client/pagos', $this->cuerpo($id))->assertConflict();
        \Illuminate\Support\Facades\Http::assertNothingSent();
    }

    public function test_pago_aprobado_no_se_puede_cancelar_como_pedido(): void
    {
        $id = $this->crear();
        $this->pasarela();
        $this->postJson('/api/v1/client/pagos', $this->cuerpo($id))->assertOk();
        $this->patchJson('/api/v1/client/mis-registros/'.$id.'/cancelar')->assertConflict();
        $this->assertSame('8.000', $this->producto->fresh()->existencias);
    }

    public function test_desconexion_conserva_intento_y_concilia_sin_duplicar(): void
    {
        $id = $this->crear();
        \Illuminate\Support\Facades\Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('Prueba sin conexión'));
        $pid = $this->postJson('/api/v1/client/pagos', $this->cuerpo($id))->assertOk()
            ->assertJsonPath('data.estado', 'procesando')->assertJsonPath('data.estado_operacion', 'procesando_pago')->json('data.id');
        $this->patchJson('/api/v1/client/mis-registros/'.$id.'/cancelar')->assertConflict();
        $this->pasarela();
        $this->postJson('/api/v1/client/pagos/'.$pid.'/confirmar')->assertOk()->assertJsonPath('data.estado', 'aprobado');
        $this->assertSame(1, \App\Models\Pago::count());
    }

    public function test_respuesta_con_monto_incorrecto_no_aprueba(): void
    {
        $id = $this->crear();
        $this->pasarela('aprobado', 'aprobado', true);
        $this->postJson('/api/v1/client/pagos', $this->cuerpo($id))->assertOk()->assertJsonPath('data.estado', 'procesando');
        $this->assertSame('procesando_pago', Orden::findOrFail($id)->estado);
    }

    public function test_apartado_pagado_no_expira_ni_devuelve_stock(): void
    {
        Sanctum::actingAs($this->a, ['client']);
        $id = $this->postJson('/api/v1/client/mis-apartados', ['producto_id' => $this->producto->id, 'cantidad' => 2,
            'fecha_limite' => now()->addMinute()->toIso8601String()])->assertCreated()->json('data.id');
        $this->pasarela();
        $this->postJson('/api/v1/client/pagos', $this->cuerpo($id))->assertOk()->assertJsonPath('data.estado_operacion', 'pagado');
        $this->travel(2)->minutes();
        app(\App\Services\ExpirarApartados::class)->ejecutar();
        $this->assertSame('pagado', Orden::findOrFail($id)->estado);
        $this->assertSame('8.000', $this->producto->fresh()->existencias);
        $this->travelBack();
    }

    public function test_apartado_expirado_no_admite_pago(): void
    {
        Sanctum::actingAs($this->a, ['client']);
        $id = $this->postJson('/api/v1/client/mis-apartados', ['producto_id' => $this->producto->id, 'cantidad' => 2,
            'fecha_limite' => now()->addMinute()->toIso8601String()])->assertCreated()->json('data.id');
        $this->travel(2)->minutes();
        $this->postJson('/api/v1/client/pagos', $this->cuerpo($id))->assertConflict();
        $this->assertSame('10.000', $this->producto->fresh()->existencias);
        $this->travelBack();
        \Illuminate\Support\Facades\Http::assertNothingSent();
    }

    public function test_no_acepta_metodos_ni_instrumentos_arbitrarios(): void
    {
        $id = $this->crear();
        $body = $this->cuerpo($id);
        $body['metodo'] = 'efectivo';
        $body['instrumento_prueba'] = 'forzar';
        $this->postJson('/api/v1/client/pagos', $body)->assertUnprocessable()->assertJsonValidationErrors(['metodo', 'instrumento_prueba']);
    }
}
