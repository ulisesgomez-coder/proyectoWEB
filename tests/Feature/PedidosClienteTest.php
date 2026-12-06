<?php

namespace Tests\Feature;

use App\Models\Usuario;
use App\Models\Producto;
use App\Models\Orden;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PedidosClienteTest extends TestCase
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

    public function test_crea_con_propietario_del_token_precio_real_y_reserva(): void
    {
        $id = $this->crear();
        $orden = Orden::findOrFail($id);
        $this->assertSame($this->a->id, (int)$orden->usuario_id);
        $this->assertSame('51.00', $orden->total);
        $this->assertSame('8.000', $this->producto->fresh()->existencias);
        $this->assertSame(1, DB::table('movimientos_inventario')->where('tipo', 'salida')->count());
        $this->getJson('/api/v1/client/mis-registros/'.$id)->assertOk()->assertJsonPath('data.detalles.0.nombre_producto', 'Jitomates prueba');
    }

    public function test_b_no_ve_ni_cancela_pedidos_de_a_y_su_lista_es_independiente(): void
    {
        $id = $this->crear();
        Sanctum::actingAs($this->b, ['client']);
        $this->getJson('/api/v1/client/mis-registros?usuario_id='.$this->a->id)->assertOk()->assertJsonCount(0, 'data.registros');
        $this->getJson('/api/v1/client/mis-registros/'.$id)->assertForbidden();
        $this->patchJson('/api/v1/client/mis-registros/'.$id.'/cancelar')->assertForbidden();
        $this->assertSame('pendiente', Orden::findOrFail($id)->estado);
        $this->assertSame('8.000', $this->producto->fresh()->existencias);
        $idB = $this->postJson('/api/v1/client/mis-registros', ['producto_id' => $this->producto->id, 'cantidad' => 1])->assertCreated()->json('data.id');
        $this->getJson('/api/v1/client/mis-registros')->assertJsonCount(1, 'data.registros')->assertJsonPath('data.registros.0.id', $idB);
        Sanctum::actingAs($this->a, ['client']);
        $this->getJson('/api/v1/client/mis-registros')->assertJsonCount(1, 'data.registros')->assertJsonPath('data.registros.0.id', $id);
    }

    public function test_no_acepta_suplantar_usuario_o_enviar_precio(): void
    {
        Sanctum::actingAs($this->a, ['client']);
        $this->postJson('/api/v1/client/mis-registros', [
            'producto_id' => $this->producto->id,
            'cantidad' => 1,
            'usuario_id' => $this->b->id,
            'total' => 0
        ])
            ->assertUnprocessable()->assertJsonValidationErrors(['usuario_id', 'total']);
        $this->assertSame(0, Orden::count());
    }

    public function test_stock_insuficiente_no_crea_pedido_ni_movimiento(): void
    {
        Sanctum::actingAs($this->a, ['client']);
        $this->postJson('/api/v1/client/mis-registros', ['producto_id' => $this->producto->id, 'cantidad' => 11])
            ->assertUnprocessable()->assertJsonValidationErrors('cantidad');
        $this->assertSame(0, Orden::count());
        $this->assertSame(0, DB::table('movimientos_inventario')->count());
        $this->assertSame('10.000', $this->producto->fresh()->existencias);
    }

    public function test_cancelacion_restituye_stock_solo_una_vez(): void
    {
        $id = $this->crear();
        $this->patchJson('/api/v1/client/mis-registros/'.$id.'/cancelar')->assertOk()->assertJsonPath('data.estado', 'cancelado');
        $this->assertSame('10.000', $this->producto->fresh()->existencias);
        $this->patchJson('/api/v1/client/mis-registros/'.$id.'/cancelar')->assertConflict();
        $this->assertSame('10.000', $this->producto->fresh()->existencias);
        $this->assertSame(1, DB::table('movimientos_inventario')->where('tipo', 'entrada')->count());
    }

    public function test_producto_vencido_o_huerto_inactivo_no_admite_pedidos(): void
    {
        Sanctum::actingAs($this->a, ['client']);
        $this->producto->update(['disponible_hasta' => now()->subDay()->toDateString()]);
        $body = ['producto_id' => $this->producto->id, 'cantidad' => 1];
        $this->postJson('/api/v1/client/mis-registros', $body)->assertUnprocessable();
        $this->producto->update(['disponible_hasta' => null]);
        DB::table('huertos')->where('id', $this->producto->huerto_id)->update(['estado' => 'inactivo']);
        $this->postJson('/api/v1/client/mis-registros', $body)->assertUnprocessable();
        $this->assertSame(0, Orden::count());
    }

    public function test_piezas_no_admiten_fracciones_y_cantidad_debe_ser_positiva(): void
    {
        Sanctum::actingAs($this->a, ['client']);
        $this->producto->update(['unidad' => 'pieza']);
        foreach ([0, -1, '0.500', '1.0001'] as $cantidad) {
            $this->postJson('/api/v1/client/mis-registros', ['producto_id' => $this->producto->id, 'cantidad' => $cantidad])->assertUnprocessable();
        }
        $this->assertSame(0, Orden::count());
    }

    public function test_cantidad_decimal_redondea_total_a_centavos(): void
    {
        Sanctum::actingAs($this->a, ['client']);
        $this->postJson('/api/v1/client/mis-registros', ['producto_id' => $this->producto->id, 'cantidad' => '0.333'])
            ->assertCreated()->assertJsonPath('data.total', '8.49');
        $this->assertSame('9.667', $this->producto->fresh()->existencias);
    }

    public function test_endpoints_requieren_autenticacion(): void
    {
        $this->getJson('/api/v1/client/mis-registros')->assertUnauthorized();
        $this->postJson('/api/v1/client/mis-registros', [])->assertUnauthorized();
        $this->getJson('/api/v1/client/mis-registros/1')->assertUnauthorized();
        $this->patchJson('/api/v1/client/mis-registros/1/cancelar')->assertUnauthorized();
    }

    public function test_pedido_inexistente_devuelve_404(): void
    {
        Sanctum::actingAs($this->a, ['client']);
        $this->getJson('/api/v1/client/mis-registros/99999')->assertNotFound();
    }

    public function test_carrito_varios_productos_total_y_cancelacion_completa(): void
    {
        Sanctum::actingAs($this->a, ['client']);
        $otro = $this->producto->replicate();
        $otro->nombre = 'Otro producto';
        $otro->save();
        $id = $this->postJson('/api/v1/client/mis-registros', ['items' => [
            ['producto_id' => $this->producto->id, 'cantidad' => 2],
            ['producto_id' => $otro->id, 'cantidad' => 1],
        ]])->assertCreated()->assertJsonPath('data.total', '76.50')->assertJsonCount(2, 'data.detalles')->json('data.id');
        $this->assertSame('8.000', $this->producto->fresh()->existencias);
        $this->assertSame('9.000', $otro->fresh()->existencias);
        $this->patchJson('/api/v1/client/mis-registros/'.$id.'/cancelar')->assertOk();
        $this->assertSame('10.000', $otro->fresh()->existencias);
        $this->assertSame('10.000', $this->producto->fresh()->existencias);
    }

    public function test_carrito_fallido_no_reserva_ninguna_partida(): void
    {
        Sanctum::actingAs($this->a, ['client']);
        $this->postJson('/api/v1/client/mis-registros', ['items' => [
            ['producto_id' => $this->producto->id, 'cantidad' => 2],
            ['producto_id' => 999999, 'cantidad' => 1],
        ]])->assertUnprocessable();
        $this->assertSame(0, Orden::count());
        $this->assertSame('10.000', $this->producto->fresh()->existencias);
        $this->assertSame(0, DB::table('movimientos_inventario')->count());
    }

    public function test_rechaza_carrito_vacio_duplicado_y_precio_inyectado(): void
    {
        Sanctum::actingAs($this->a, ['client']);
        $item = ['producto_id' => $this->producto->id, 'cantidad' => 1];
        foreach ([[], [$item, $item], [array_merge($item, ['precio_unitario' => 0])]] as $items) {
            $this->postJson('/api/v1/client/mis-registros', ['items' => $items])->assertUnprocessable();
        }
        $this->assertSame(0, Orden::count());
    }

    public function test_reintento_con_misma_clave_no_duplica_pedido_ni_stock(): void
    {
        Sanctum::actingAs($this->a, ['client']);
        $body = ['items' => [['producto_id' => $this->producto->id, 'cantidad' => 2]], 'clave_operacion' => (string)\Illuminate\Support\Str::uuid()];
        $id = $this->postJson('/api/v1/client/mis-registros', $body)->assertCreated()->json('data.id');
        $this->postJson('/api/v1/client/mis-registros', $body)->assertCreated()->assertJsonPath('data.id', $id);
        $this->assertSame(1, Orden::count());
        $this->assertSame('8.000', $this->producto->fresh()->existencias);
    }

    public function test_apartado_privado_propiedad_fechas_y_cancelacion(): void
    {
        Sanctum::actingAs($this->a, ['client']);
        $id = $this->postJson('/api/v1/client/mis-apartados', [
            'items' => [['producto_id' => $this->producto->id, 'cantidad' => 2]],
            'fecha_limite' => now()->addHour()->toIso8601String(),
        ])->assertCreated()->assertJsonPath('data.tipo', 'apartado')->json('data.id');
        $this->getJson('/api/v1/client/mis-registros')->assertJsonCount(0, 'data.registros');
        Sanctum::actingAs($this->b, ['client']);
        $this->getJson('/api/v1/client/mis-apartados')->assertJsonCount(0, 'data.registros');
        $this->getJson('/api/v1/client/mis-apartados/'.$id)->assertForbidden();
        $this->patchJson('/api/v1/client/mis-apartados/'.$id.'/cancelar')->assertForbidden();
        Sanctum::actingAs($this->a, ['client']);
        $this->getJson('/api/v1/client/mis-apartados/'.$id)->assertOk();
        $this->patchJson('/api/v1/client/mis-apartados/'.$id.'/cancelar')->assertOk();
        $this->patchJson('/api/v1/client/mis-apartados/'.$id.'/cancelar')->assertConflict();
        $this->assertSame('10.000', $this->producto->fresh()->existencias);
    }

    public function test_apartado_expirado_libera_stock_una_sola_vez(): void
    {
        Sanctum::actingAs($this->a, ['client']);
        $id = $this->postJson('/api/v1/client/mis-apartados', [
            'producto_id' => $this->producto->id, 'cantidad' => 2,
            'fecha_limite' => now()->addMinute()->toIso8601String(),
        ])->assertCreated()->json('data.id');
        $this->travel(2)->minutes();
        $this->artisan('apartados:expirar')->assertExitCode(0);
        $this->artisan('apartados:expirar')->assertExitCode(0);
        $this->getJson('/api/v1/client/mis-apartados/'.$id)->assertJsonPath('data.estado', 'expirado');
        $this->assertSame('10.000', $this->producto->fresh()->existencias);
        $this->assertSame(1, DB::table('movimientos_inventario')->where('tipo', 'entrada')->count());
        $this->travelBack();
    }

    public function test_apartados_rechazan_fechas_invalidas(): void
    {
        Sanctum::actingAs($this->a, ['client']);
        foreach ([null, 'incorrecta', now()->subMinute()->toIso8601String(), now()->addDays(2)->toIso8601String()] as $fecha) {
            $this->postJson('/api/v1/client/mis-apartados', ['producto_id' => $this->producto->id, 'cantidad' => 1, 'fecha_limite' => $fecha])->assertUnprocessable();
        }
        $this->assertSame(0, Orden::count());
    }

    public function test_apartados_requieren_token(): void
    {
        $this->getJson('/api/v1/client/mis-apartados')->assertUnauthorized();
        $this->postJson('/api/v1/client/mis-apartados', [])->assertUnauthorized();
        $this->getJson('/api/v1/client/mis-apartados/1')->assertUnauthorized();
        $this->patchJson('/api/v1/client/mis-apartados/1/cancelar')->assertUnauthorized();
    }
}
