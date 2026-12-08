<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class VerificarProduccion extends Command
{
    protected $signature = 'huerticut:verificar-produccion';
    protected $description = 'Comprueba configuración de publicación sin imprimir claves ni contraseñas.';

    public function handle(): int
    {
        $pruebas = [
            'Ambiente production' => app()->environment('production'),
            'Depuración desactivada' => !config('app.debug'),
            'API con HTTPS' => str_starts_with(config('app.url'), 'https://'),
            'Frontend con HTTPS' => str_starts_with(config('integraciones.frontend_url'), 'https://'),
            'Google configurado' => config('integraciones.google_enabled') && config('services.google.client_id') && config('services.google.client_secret') && config('services.google.redirect'),
            'reCAPTCHA configurado' => config('integraciones.recaptcha_enabled') && config('integraciones.recaptcha_secret') && config('integraciones.recaptcha_hosts'),
            'Cloudinary configurado' => config('integraciones.cloudinary.cloud') && config('integraciones.cloudinary.key') && config('integraciones.cloudinary.secret'),
            'Stripe Test y webhook configurados' => config('integraciones.stripe_enabled') && str_starts_with((string)config('integraciones.stripe_secret'), 'sk_test_') && config('integraciones.stripe_webhook_secret'),
            'Cookie segura de OAuth' => config('session.secure'),
        ];
        foreach ($pruebas as $nombre => $ok) {
            $this->line(($ok ? 'OK: ' : 'FALTA: ').$nombre);
        }
        $this->comment('Esta comprobación no sustituye las pruebas en vivo de las cuatro APIs.');
        return in_array(false, array_map('boolval', $pruebas), true) ? self::FAILURE : self::SUCCESS;
    }
}
