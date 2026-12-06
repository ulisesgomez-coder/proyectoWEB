import { inject } from '@angular/core';
import { HttpErrorResponse, HttpInterceptorFn } from '@angular/common/http';
import { Router } from '@angular/router';
import { catchError, throwError } from 'rxjs';
import { API_BASE } from '../config/api.config';
import { SesionClienteService } from '../services/sesion-cliente.service';

export const clienteInterceptor: HttpInterceptorFn = (request, next) => {
  const base = new URL(API_BASE);
  const url = new URL(request.url, base.origin);
  const privada =
    url.origin === base.origin &&
    [
      '/perfil',
      '/logout',
      '/mis-registros',
      '/mis-apartados',
      '/pagos',
      '/operaciones',
      '/stripe',
    ].some(
      (ruta) =>
        url.pathname === base.pathname + ruta ||
        url.pathname.startsWith(base.pathname + ruta + '/'),
    );
  // Registro, login, catálogo e imágenes siguen sin token.
  if (!privada) return next(request);
  const sesion = inject(SesionClienteService);
  const router = inject(Router);
  const token = sesion.token();
  const enviada = token
    ? request.clone({ setHeaders: { Authorization: `Bearer ${token}` } })
    : request;
  return next(enviada).pipe(
    catchError((error: unknown) => {
      if (
        error instanceof HttpErrorResponse &&
        [401, 403].includes(error.status) &&
        sesion.token() === token
      ) {
        sesion.limpiar();
        void router.navigate(['/login'], {
          replaceUrl: true,
          queryParams: { motivo: error.status === 403 ? 'permiso' : 'sesion' },
        });
      }
      return throwError(() => error);
    }),
  );
};
