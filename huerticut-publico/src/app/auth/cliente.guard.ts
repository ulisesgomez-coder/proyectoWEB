import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { SesionClienteService } from '../services/sesion-cliente.service';

// El servidor comprueba la validez real del token y los permisos de cada petición.
export const clienteGuard: CanActivateFn = (_route, state) => {
  const sesion = inject(SesionClienteService);
  return sesion.token()
    ? true
    : inject(Router).createUrlTree(['/login'], {
        queryParams: { motivo: 'sesion', volver: state.url },
      });
};
