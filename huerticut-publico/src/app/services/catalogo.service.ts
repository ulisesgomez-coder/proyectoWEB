import { inject, Injectable } from '@angular/core';
import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { map, timeout } from 'rxjs';
import { API_BASE } from '../config/api.config';

export interface Producto {
  id: number;
  nombre: string;
  descripcion: string | null;
  unidad: string;
  precio_unitario: string | number;
  existencias: string | number;
  fecha_cosecha: string | null;
  disponible_hasta: string | null;
  imagen_url: string | null;
  huerto: { id: number; nombre: string; ciudad: string } | null;
}
export interface Catalogo {
  registros: Producto[];
  paginacion: { pagina_actual: number; ultima_pagina: number; total: number; por_pagina: number };
}
export interface Informacion {
  productos_disponibles: number;
  huertos_participantes: number;
}
interface Respuesta<T> {
  success: boolean;
  data: T;
  message: string;
}

export const IMAGEN_RESPALDO = '/producto-sin-imagen.svg';
export function imagenPublica(url: string | null): string {
  if (!url) return IMAGEN_RESPALDO;
  try {
    const parsed = new URL(url, API_BASE);
    return ['http:', 'https:'].includes(parsed.protocol) ? parsed.href : IMAGEN_RESPALDO;
  } catch {
    return IMAGEN_RESPALDO;
  }
}
export function errorPublico(error: unknown): string {
  if (error instanceof HttpErrorResponse) {
    if (error.status === 404) return 'Este producto no existe o ya no está disponible.';
    if (error.status === 0)
      return 'No pudimos conectar con el servidor. Revisa tu conexión e inténtalo otra vez.';
    if (error.status >= 500)
      return 'El servidor no puede atender la consulta en este momento. Inténtalo más tarde.';
  }
  return 'No pudimos completar la consulta a tiempo. Vuelve a intentarlo.';
}

@Injectable({ providedIn: 'root' })
export class CatalogoService {
  private readonly http = inject(HttpClient);
  // Consultas públicas: no se adjuntan credenciales ni tokens.
  getCatalogoPublico(page = 1) {
    return this.http
      .get<Respuesta<Catalogo>>(`${API_BASE}/catalogo`, {
        params: { page, per_page: 6 },
        headers: { Accept: 'application/json' },
      })
      .pipe(
        timeout(15000),
        map((r) => r.data),
      );
  }
  getDetalleRecurso(id: number) {
    return this.http
      .get<Respuesta<Producto>>(`${API_BASE}/catalogo/${id}`, {
        headers: { Accept: 'application/json' },
      })
      .pipe(
        timeout(15000),
        map((r) => r.data),
      );
  }
  getInformacionSecciones() {
    return this.http
      .get<Respuesta<Informacion>>(`${API_BASE}/informacion`, {
        headers: { Accept: 'application/json' },
      })
      .pipe(
        timeout(15000),
        map((r) => r.data),
      );
  }
}
