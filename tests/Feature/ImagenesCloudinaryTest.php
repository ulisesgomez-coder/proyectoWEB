<?php

namespace Tests\Feature;

use App\Services\ImagenCloudinary;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ImagenesCloudinaryTest extends TestCase
{
    public function test_huertos_y_productos_se_suben_sin_recorte_de_avatar(): void
    {
        config([
            'integraciones.cloudinary.cloud' => 'nube-prueba',
            'integraciones.cloudinary.key' => 'clave-prueba',
            'integraciones.cloudinary.secret' => 'secreto-prueba',
        ]);

        Http::preventStrayRequests();

        $url = 'https://res.cloudinary.com/nube-prueba/image/upload/v1/foto.webp';

        Http::fake([
            'https://api.cloudinary.com/*' => Http::response([
                'secure_url' => $url,
            ], 200),
        ]);

        foreach (['huertos', 'productos'] as $categoria) {
            $archivo = UploadedFile::fake()
                ->create('foto.webp', 20, 'image/webp');

            $resultado = app(ImagenCloudinary::class)
                ->subir($archivo, $categoria);

            $this->assertSame($url, $resultado);

            Http::assertSent(function (Request $request) use ($categoria) {
                $cuerpo = $request->body();

                return $request->method() === 'POST'
                    && $request->url()
                        === 'https://api.cloudinary.com/v1_1/nube-prueba/image/upload'
                    && str_contains($cuerpo, 'name="folder"')
                    && str_contains($cuerpo, 'huerticut/'.$categoria)
                    && str_contains($cuerpo, 'name="signature"');
            });
        }

        Http::assertSentCount(2);
    }
}