<?php

namespace App\Services;

use Stripe\StripeClient;

class StripeGateway
{
    private function cliente(): StripeClient
    {
        $secret = (string) config('integraciones.stripe_secret');
        abort_unless(config('integraciones.stripe_enabled') && str_starts_with($secret, 'sk_test_'), 503);
        return new StripeClient(['api_key' => $secret, 'max_network_retries' => 2]);
    }

    public function crear(array $datos, string $clave): array
    {
        return $this->cliente()->checkout->sessions->create($datos, ['idempotency_key' => $clave])->toArray();
    }

    public function consultar(string $id): array
    {
        return $this->cliente()->checkout->sessions->retrieve($id)->toArray();
    }
}
