<?php

namespace App\Http\Controllers;

use App\Models\Usuario;
use App\Models\Administrador;
use App\Services\AuditoriaAdministrativa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UsuarioWebController extends Controller
{
    public function index()
    {
        $usuarios = Usuario::whereNull('eliminado_en')->orderByDesc('id')->paginate(15);
        $administradores = Administrador::orderBy('id')->get();
        return view('administracion.usuarios.index', compact('usuarios', 'administradores'));
    }

    public function create()
    {
        return view('administracion.usuarios.formulario', ['usuario' => new Usuario(['estado' => 'activo'])]);
    }

    public function edit(string $id)
    {
        return view('administracion.usuarios.formulario', ['usuario' => Usuario::whereNull('eliminado_en')->findOrFail($id)]);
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
        $request->merge(['correo' => mb_strtolower(trim((string)$request->input('correo')))]);
        $datos = $request->validate([
            'nombres' => ['required', 'string', 'min:2', 'max:100'],
            'apellidos' => ['required', 'string', 'min:2', 'max:100'],
            'correo' => ['required', 'email', 'max:255', Rule::unique('usuarios', 'correo')->ignore($id)],
            'telefono' => ['nullable', 'string', 'max:25'],
            'estado' => ['required', Rule::in(['activo', 'inactivo'])],
            'password' => [$id ? 'nullable' : 'required', 'string', 'max:72', 'confirmed', Password::min(8)->letters()->numbers()],
        ]);
        DB::transaction(function () use ($datos, $id) {
            $usuario = $id ? Usuario::whereNull('eliminado_en')->lockForUpdate()->findOrFail($id) : new Usuario();
            $cambioCredenciales = $usuario->correo !== $datos['correo'] || !empty($datos['password']);
            $usuario->fill(collect($datos)->except('password')->all());
            if (!$id) {
                $usuario->rol_id = DB::table('roles')->where('nombre', 'cliente')->value('id');
                abort_unless($usuario->rol_id, 503, 'Falta configurar el rol cliente.');
            }
            if (!empty($datos['password'])) {
                $usuario->contrasena = Hash::make($datos['password']);
            }
            $usuario->save();
            if ($cambioCredenciales || $usuario->estado !== 'activo') {
                $usuario->tokens()->delete();
            }
            AuditoriaAdministrativa::registrar($id ? 'usuario.actualizado' : 'usuario.creado', $usuario);
        });
        return redirect()->route('admin.usuarios.index')->with('exito', 'Cuenta guardada correctamente.');
    }
}
