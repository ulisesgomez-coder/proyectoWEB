<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class ImagenCloudinary
{
    public function subir(
        UploadedFile $archivo,
        string $categoria = 'avatares'
    ): string {
        if (!in_array($categoria, ['avatares', 'huertos', 'productos'], true)) {
            throw new \InvalidArgumentException('Categoría de imagen inválida.');
        }

        $config = config('integraciones.cloudinary', []);

        abort_unless(
            preg_match('/^[a-zA-Z0-9_-]+$/', $config['cloud'] ?? '')
            && !empty($config['key'])
            && !empty($config['secret']),
            503,
            'Cloudinary no está configurado.'
        );

        $parametros = [
            'folder' => 'huerticut/'.$categoria,
            'public_id' => (string) Str::uuid(),
            'timestamp' => time(),
        ];

        ksort($parametros);

        $texto = collect($parametros)
            ->map(fn ($valor, $clave) => $clave.'='.$valor)
            ->implode('&');

        $firma = sha1($texto.$config['secret']);

        $respuesta = Http::connectTimeout(5)
            ->timeout(30)
            ->attach(
                'file',
                file_get_contents($archivo->getRealPath()),
                'imagen.'.$archivo->extension()
            )
            ->post(
                'https://api.cloudinary.com/v1_1/'
                    .$config['cloud'].'/image/upload',
                [
                    ...$parametros,
                    'api_key' => $config['key'],
                    'signature' => $firma,
                ]
            )
            ->throw()
            ->json();

        $url = $respuesta['secure_url'] ?? '';

        abort_unless(
            is_string($url)
            && str_starts_with(
                $url,
                'https://res.cloudinary.com/'
                    .$config['cloud'].'/image/upload/'
            ),
            502,
            'Cloudinary no devolvió una dirección de imagen válida.'
        );

        if ($categoria === 'avatares') {
            return str_replace(
                '/image/upload/',
                '/image/upload/c_fill,g_auto,w_320,h_320,f_auto,q_auto/',
                $url
            );
        }

        return $url;
    }
}