<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class VerificarRecaptcha
{
    public function handle(Request $request, Closure $next)
    {
        if (!config('integraciones.recaptcha_enabled')) {
            // Nunca desactivar silenciosamente la protección en producción.
            abort_unless(app()->environment(['local', 'testing']), 503);
            return $next($request);
        }
        abort_unless(config('integraciones.recaptcha_secret'), 503);
        $datos = $request->validate(['recaptcha_token' => ['required', 'string', 'max:4096']]);
        try {
            $resultado = Http::asForm()->connectTimeout(3)->timeout(10)
                ->post('https://www.google.com/recaptcha/api/siteverify', [
                    'secret' => config('integraciones.recaptcha_secret'),
                    'response' => $datos['recaptcha_token'],
                    'remoteip' => $request->ip(),
                ])->throw()->json();
        } catch (\Throwable $error) {
            abort(503, 'No se pudo verificar reCAPTCHA.');
        }
        if (($resultado['success'] ?? false) !== true ||
            !in_array($resultado['hostname'] ?? '', config('integraciones.recaptcha_hosts'), true)) {
            throw ValidationException::withMessages(['recaptcha_token' => 'Completa nuevamente la verificación reCAPTCHA.']);
        }
        return $next($request);
    }
}
