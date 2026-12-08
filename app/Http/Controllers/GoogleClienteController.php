<?php

namespace App\Http\Controllers;

use App\Models\Usuario;
use App\Http\Resources\Api\Client\ClienteResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class GoogleClienteController extends Controller
{
    public function iniciar(Request $request)
    {
        abort_unless(config('integraciones.google_enabled') && config('services.google.client_id') && config('services.google.client_secret'), 503);
        $datos = $request->validate(['challenge' => ['required', 'regex:/^[a-f0-9]{64}$/']]);
        $request->session()->put('google_challenge', $datos['challenge']);
        // Socialite conserva y verifica state en la sesión del servidor.
        return Socialite::driver('google')->scopes(['openid', 'email', 'profile'])->redirect();
    }

    public function retorno(Request $request)
    {
        $frontend = rtrim(config('integraciones.frontend_url'), '/');
        try {
            abort_unless(config('integraciones.google_enabled'), 503);
            $challenge = $request->session()->pull('google_challenge');
            abort_unless(is_string($challenge) && preg_match('/^[a-f0-9]{64}$/', $challenge), 401);
            $google = Socialite::driver('google')->user();
            $verificado = $google->user['email_verified'] ?? $google->user['verified_email'] ?? false;
            abort_unless($verificado === true && $google->getId() && filter_var($google->getEmail(), FILTER_VALIDATE_EMAIL), 401);
            $cliente = DB::transaction(function () use ($google) {
                $cliente = Usuario::where('google_id', $google->getId())->lockForUpdate()->first();
                if (!$cliente) {
                    // No vincular una cuenta existente solamente por coincidencia de correo.
                    abort_if(Usuario::where('correo', mb_strtolower($google->getEmail()))->exists(), 409);
                    $rol = DB::table('roles')->where('nombre', 'cliente')->value('id');
                    abort_unless($rol, 503);
                    $cliente = Usuario::create([
                        'google_id' => $google->getId(), 'rol_id' => $rol,
                        'nombres' => mb_substr($google->user['given_name'] ?? $google->getName() ?? 'Cliente', 0, 100),
                        'apellidos' => mb_substr($google->user['family_name'] ?? '', 0, 100),
                        'correo' => mb_strtolower($google->getEmail()),
                        'contrasena' => Hash::make(Str::random(64)),
                        'correo_verificado_en' => now(), 'estado' => 'activo',
                    ]);
                }
                $this->verificarCliente($cliente);
                return $cliente;
            });
            $codigo = Str::random(64);
            Cache::put('oauth:'.hash('sha256', $codigo), ['id' => $cliente->id, 'challenge' => $challenge], 90);
            // El fragmento contiene un código de un solo uso, nunca el token Sanctum.
            return redirect()->away($frontend.'/oauth/retorno#codigo='.$codigo);
        } catch (\Throwable $error) {
            return redirect()->away($frontend.'/login?motivo=google');
        }
    }

    public function intercambiar(Request $request)
    {
        abort_unless(config('integraciones.google_enabled'), 503);
        $datos = $request->validate([
            'codigo' => ['required', 'regex:/^[a-zA-Z0-9]{64}$/'],
            'verifier' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]);
        $key = 'oauth:'.hash('sha256', $datos['codigo']);
        return Cache::lock($key.':lock', 10)->block(3, function () use ($key, $datos, $request) {
            $ticket = Cache::get($key);
            abort_unless($ticket && hash_equals($ticket['challenge'], hash('sha256', $datos['verifier'])), 401);
            Cache::forget($key);
            $cliente = Usuario::findOrFail($ticket['id']);
            $this->verificarCliente($cliente);
            $expira = now()->addHours(8);
            return response()->json(['success' => true, 'data' => [
                'cliente' => (new ClienteResource($cliente))->resolve($request),
                'token' => $cliente->createToken('google-client', ['client'], $expira)->plainTextToken,
                'expires_at' => $expira->toIso8601String(), 'token_type' => 'Bearer',
            ], 'message' => 'Sesión iniciada con Google.', 'errors' => null]);
        });
    }

    private function verificarCliente(Usuario $cliente): void
    {
        abort_unless(!$cliente->eliminado_en && $cliente->estado === 'activo' &&
            DB::table('roles')->where('id', $cliente->rol_id)->where('nombre', 'cliente')->exists(), 403);
    }
}
