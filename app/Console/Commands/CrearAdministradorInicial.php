<?php

namespace App\Console\Commands;

use App\Models\Administrador;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CrearAdministradorInicial extends Command
{
    protected $signature = 'huerticut:crear-admin';
    protected $description = 'Crea una cuenta administrativa nueva mediante entrada interactiva, sin mostrar contraseñas.';

    public function handle(): int
    {
        $datos = [
            'nombre_completo' => $this->ask('Nombre completo'),
            'usuario' => $this->ask('Nombre de usuario nuevo'),
            'email' => $this->ask('Correo electrónico'),
            'password' => $this->secret('Contraseña (mínimo 12 caracteres, letras y números)'),
            'password_confirmation' => $this->secret('Confirma la contraseña'),
        ];
        $validacion = Validator::make($datos, [
            'nombre_completo' => ['required', 'string', 'max:100'],
            'usuario' => ['required', 'string', 'max:50', 'unique:administradors,usuario'],
            'email' => ['required', 'email', 'max:255', 'unique:administradors,email'],
            'password' => ['required', 'confirmed', 'max:72', Password::min(12)->letters()->numbers()],
        ]);
        if ($validacion->fails()) {
            foreach ($validacion->errors()->all() as $error) {
                $this->error($error);
            }
            return self::FAILURE;
        }
        DB::transaction(function () use ($datos) {
            DB::table('roles')->insertOrIgnore(['nombre' => 'cliente']);
            Administrador::create([
                'nombre_completo' => $datos['nombre_completo'], 'usuario' => $datos['usuario'],
                'email' => $datos['email'], 'password' => Hash::make($datos['password']),
                'activo' => true, 'nivel' => 3,
            ]);
        });
        $this->info('Administrador creado. No se modificaron las cuentas existentes.');
        return self::SUCCESS;
    }
}
