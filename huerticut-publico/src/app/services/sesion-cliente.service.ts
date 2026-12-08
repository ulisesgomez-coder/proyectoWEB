import { Injectable, signal } from '@angular/core';

export interface Cliente {
  avatar_url?: string | null;
  id: number;
  nombres: string;
  apellidos: string;
  correo: string;
  telefono: string | null;
  estado: string;
}
export interface SesionCliente {
  cliente: Cliente;
  token: string;
  expires_at: string;
}
export const CLAVE_SESION_CLIENTE = 'huerticut.cliente.sesion';

@Injectable({ providedIn: 'root' })
export class SesionClienteService {
  private readonly estado = signal<SesionCliente | null>(this.leer());
  readonly sesion = this.estado.asReadonly();

  private leer(): SesionCliente | null {
    try {
      const raw = sessionStorage.getItem(CLAVE_SESION_CLIENTE);
      if (!raw) return null;
      const dato = JSON.parse(raw) as SesionCliente;
      if (
        typeof dato?.token !== 'string' ||
        !dato.token.trim() ||
        !Number.isInteger(dato.cliente?.id) ||
        typeof dato.cliente?.correo !== 'string' ||
        !Number.isFinite(Date.parse(dato.expires_at)) ||
        Date.parse(dato.expires_at) <= Date.now()
      ) {
        sessionStorage.removeItem(CLAVE_SESION_CLIENTE);
        return null;
      }
      return dato;
    } catch {
      return null;
    }
  }
  token(): string | null {
    const actual = this.leer();
    if (!actual) this.estado.set(null);
    return actual?.token ?? null;
  }
  guardar(sesion: SesionCliente): void {
    // Se guarda únicamente el token, perfil y vencimiento, nunca la contraseña.
    sessionStorage.setItem(CLAVE_SESION_CLIENTE, JSON.stringify(sesion));
    this.estado.set(sesion);
  }
  actualizarCliente(cliente: Cliente, tokenEsperado: string | null): void {
    const actual = this.leer();
    // Una respuesta tardía no debe restaurar una sesión cerrada o reemplazada.
    if (actual && actual.token === tokenEsperado && actual.cliente.id === cliente.id) {
      this.guardar({ ...actual, cliente });
    }
  }
  limpiar(): void {
    try {
      sessionStorage.removeItem(CLAVE_SESION_CLIENTE);
    } finally {
      this.estado.set(null);
    }
  }
}
