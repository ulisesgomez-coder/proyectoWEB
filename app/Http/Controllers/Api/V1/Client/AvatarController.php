<?php

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Client\ClienteResource;
use App\Services\ImagenCloudinary;
use Illuminate\Http\Request;

class AvatarController extends Controller
{
    public function store(Request $request, ImagenCloudinary $imagenes)
    {
        $request->validate(['imagen' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096', 'dimensions:max_width=6000,max_height=6000']]);
        $cliente = $request->user();
        $cliente->avatar_url = $imagenes->subir($request->file('imagen'));
        $cliente->save();
        return response()->json(['success' => true, 'data' => ['cliente' => (new ClienteResource($cliente))->resolve($request)], 'errors' => null]);
    }
}
