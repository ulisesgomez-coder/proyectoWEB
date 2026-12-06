import { inject, Injectable } from '@angular/core';
import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { map, tap, timeout } from 'rxjs';
import { API_BASE } from '../config/api.config';
import { Cliente, SesionCliente, SesionClienteService } from './sesion-cliente.service';

export interface RegistroCliente {
  recaptcha_token?: string;
  nombres: string;
  apellidos: string;
  correo: string;
  password: string;
  password_confirmation: string;
  telefono: string;
}
export type DatosPerfil = Pick<Cliente, 'nombres' | 'apellidos' | 'correo' | 'telefono'>;
interface Respuesta<T> {
  success: boolean;
  message: string;
  data: T;
}
export function mensajeAutenticacion(error: unknown): string {
  if (error instanceof HttpErrorResponse) {
    if (error.status === 0) return 'No pudimos conectar con el servidor. Inténtalo nuevamente.';
    if (error.status === 422) {
      const errores = error.error?.errors;
      if (errores && typeof errores === 'object') {
        return (
          Object.values(errores)
            .flat()
            .filter((m) => typeof m === 'string')
            .join(' ') || 'Revisa los datos enviados.'
        );
      }
    }
    if (error.status === 401) return 'El correo o la contraseña son incorrectos.';
    if (error.status === 403) return 'Esta cuenta no tiene acceso al área de clientes.';
    if (error.status === 429)
      return 'Has realizado muchos intentos. Espera un minuto y vuelve a intentarlo.';
    if (error.status >= 500) return 'El servidor no puede procesar la solicitud en este momento.';
  }
  return 'No se pudo completar la operación. Revisa la conexión y que el navegador permita guardar la sesión.';
}
@Injectable({ providedIn: 'root' })
export class AuthClienteService {
  private http = inject(HttpClient);
  private sesion = inject(SesionClienteService);
  registrar(datos: RegistroCliente) {
    return this.http
      .post<Respuesta<{ cliente: Cliente }>>(`${API_BASE}/register`, datos, {
        headers: { Accept: 'application/json' },
      })
      .pipe(timeout(15000));
  }
  login(correo: string, password: string) {
    return this.http
      .post<Respuesta<SesionCliente>>(
        `${API_BASE}/login`,
        { correo, password },
        { headers: { Accept: 'application/json' } },
      )
      .pipe(
        timeout(15000),
        map((r) => r.data),
        tap((d) =>
          this.sesion.guardar({
            cliente: d.cliente,
            token: d.token,
            expires_at: d.expires_at,
          }),
        ),
      );
  }
  perfil() {
    return this.http
      .get<Respuesta<{ cliente: Cliente }>>(`${API_BASE}/perfil`, {
        headers: { Accept: 'application/json' },
      })
      .pipe(
        timeout(15000),
        map((r) => r.data.cliente),
      );
  }
  actualizarPerfil(datos: DatosPerfil) {
    const tokenEsperado = this.sesion.token();
    // Solo campos editables: la identidad del propietario se obtiene del token en Laravel.
    const cuerpo: DatosPerfil = {
      nombres: datos.nombres.trim(),
      apellidos: datos.apellidos.trim(),
      correo: datos.correo.trim().toLowerCase(),
      telefono: datos.telefono?.trim() || null,
    };
    return this.http
      .patch<Respuesta<{ cliente: Cliente }>>(`${API_BASE}/perfil`, cuerpo, {
        headers: { Accept: 'application/json' },
      })
      .pipe(
        timeout(15000),
        map((r) => r.data.cliente),
        tap((cliente) => this.sesion.actualizarCliente(cliente, tokenEsperado)),
      );
  }
  logout() {
    return this.http
      .post<Respuesta<null>>(`${API_BASE}/logout`, {}, { headers: { Accept: 'application/json' } })
      .pipe(
        timeout(15000),
        tap(() => this.sesion.limpiar()),
      );
  }
}
