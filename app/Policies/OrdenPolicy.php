<?php

namespace App\Policies;

use App\Models\Orden;
use App\Models\Usuario;

class OrdenPolicy
{
    public function view(Usuario $cliente, Orden $orden): bool
    {
        return (int) $orden->usuario_id === (int) $cliente->id;
    }

    public function cancel(Usuario $cliente, Orden $orden): bool
    {
        return $this->view($cliente, $orden);
    }
}
