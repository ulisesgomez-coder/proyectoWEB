<?php

namespace App\Http\Controllers;

use App\Models\Producto;
use App\Models\Huerto;
use App\Services\AuditoriaAdministrativa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProductoWebController extends Controller
{
    public function index(Request $request)
    {
        $q = $request->validate(['q' => ['nullable', 'string', 'max:150']])['q'] ?? '';
        $productos = Producto::whereNull('eliminado_en')->with('huerto')
            ->when($q !== '', fn ($query) => $query->where('nombre', 'like', '%'.$q.'%'))
            ->orderByDesc('id')->paginate(12)->withQueryString();
        return view('administracion.productos.index', compact('productos', 'q'));
    }

    public function create()
    {
        return $this->formulario(new Producto(['unidad' => 'kg', 'estado' => 'disponible', 'existencias' => 0]));
    }

    public function edit(string $id)
    {
        return $this->formulario(Producto::whereNull('eliminado_en')->findOrFail($id));
    }

    private function formulario(Producto $producto)
    {
        $huertos = Huerto::whereNull('eliminado_en')->where('estado', 'activo')->orderBy('nombre')->get();
        return view('administracion.productos.formulario', compact('producto', 'huertos'));
    }

    public function store(Request $request)
    {
        return $this->guardar($request);
    }

    public function update(Request $request, string $id)
    {
        return $this->guardar($request, $id);
    }

    private function guardar(Request $request, ?string $id = null)
    {
        $datos = $request->validate([
            'huerto_id' => ['required', 'integer', Rule::exists('huertos', 'id')->whereNull('eliminado_en')->where('estado', 'activo')],
            'nombre' => ['required', 'string', 'min:3', 'max:150'],
            'descripcion' => ['nullable', 'string', 'max:5000'],
            'unidad' => ['required', Rule::in(['kg', 'g', 'pieza', 'manojo'])],
            'precio_unitario' => ['required', 'numeric', 'between:0.01,99999999.99', 'decimal:0,2'],
            'existencias' => ['required', 'numeric', 'between:0,999999999.999', 'decimal:0,3'],
            'estado' => ['required', Rule::in(['disponible', 'agotado', 'inactivo'])],
            'fecha_cosecha' => ['nullable', 'date_format:Y-m-d'],
            'disponible_hasta' => ['nullable', 'date_format:Y-m-d'],
            'imagen' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);
        if (!empty($datos['fecha_cosecha']) && !empty($datos['disponible_hasta']) && $datos['disponible_hasta'] < $datos['fecha_cosecha']) {
            throw \Illuminate\Validation\ValidationException::withMessages(['disponible_hasta' => 'La disponibilidad debe terminar después de la cosecha.']);
        }
        if (in_array($datos['unidad'], ['pieza', 'manojo']) && bccomp($datos['existencias'], (string)(int)$datos['existencias'], 3) !== 0) {
            throw \Illuminate\Validation\ValidationException::withMessages(['existencias' => 'Esta unidad requiere cantidades enteras.']);
        }
        unset($datos['imagen']);
        if ($request->hasFile('imagen')) {
            $datos['ruta_imagen'] = app(\App\Services\ImagenCloudinary::class)
            ->subir($request->file('imagen'), 'productos');
        }
        DB::transaction(function () use ($datos, $id) {
            $producto = $id ? Producto::whereNull('eliminado_en')->lockForUpdate()->findOrFail($id) : new Producto();
            $antes = $producto->existencias ?? '0';
            $producto->fill($datos)->save();
            DB::table('movimientos_inventario')->insert([
                'producto_id' => $producto->id, 'tipo' => 'ajuste',
                'cantidad' => bcsub($datos['existencias'], $antes, 3),
                'existencias_resultantes' => $datos['existencias'],
                'motivo' => 'Ajuste desde administración. Administrador '.auth('admin')->id(),
                'creado_en' => now(), 'actualizado_en' => now(),
            ]);
            AuditoriaAdministrativa::registrar($id ? 'producto.actualizado' : 'producto.creado', $producto);
        });
        return redirect()->route('admin.productos.index')->with('exito', 'Producto guardado correctamente.');
    }

    public function destroy(string $id)
    {
        DB::transaction(function () use ($id) {
            $producto = Producto::whereNull('eliminado_en')->lockForUpdate()->findOrFail($id);
            $producto->eliminado_en = now();
            $producto->estado = 'inactivo';
            $producto->save();
            AuditoriaAdministrativa::registrar('producto.eliminado', $producto);
        });
        return redirect()->route('admin.productos.index')->with('exito', 'Producto retirado del catálogo. Sus pedidos se conservan.');
    }
}
