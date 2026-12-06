<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class ImagenCloudinary
{
    public function subir(UploadedFile $archivo): string
    {
        $config = config('integraciones.cloudinary');
        abort_unless(preg_match('/^[a-zA-Z0-9_-]+$/', $config['cloud'] ?? '') && $config['key'] && $config['secret'], 503);
        $parametros = ['folder' => 'huerticut/avatares', 'public_id' => (string) Str::uuid(), 'timestamp' => time()];
        $texto = collect($parametros)->map(fn ($valor, $clave) => $clave.'='.$valor)->implode('&');
        $firma = sha1($texto.$config['secret']);
        $respuesta = Http::connectTimeout(5)->timeout(30)
            ->attach('file', file_get_contents($archivo->getRealPath()), 'avatar.'.$archivo->extension())
            ->post('https://api.cloudinary.com/v1_1/'.$config['cloud'].'/image/upload', [
                ...$parametros, 'api_key' => $config['key'], 'signature' => $firma,
            ])->throw()->json();
        $url = $respuesta['secure_url'] ?? '';
        abort_unless(str_starts_with($url, 'https://res.cloudinary.com/'.$config['cloud'].'/image/upload/'), 502);
        // Transformación dinámica: recorte cuadrado, formato y calidad automáticos.
        return str_replace('/image/upload/', '/image/upload/c_fill,g_auto,w_320,h_320,f_auto,q_auto/', $url);
    }
}
