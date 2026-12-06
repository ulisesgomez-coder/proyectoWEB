import { inject, Injectable } from '@angular/core';
import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { map, timeout } from 'rxjs';
import { API_BASE } from '../config/api.config';
import { Pedido } from './pedidos.service';
import { mensajeAutenticacion } from './auth-cliente.service';
export interface Pago {
  id: number;
  usuario_id: number;
  orden_id: number;
  folio: string;
  tipo_operacion: string;
  estado_operacion: string;
  serie: string;
  referencia: string | null;
  metodo: string;
  monto: string;
  moneda: string;
  estado: string;
  pasarela: string;
  simulado: boolean;
  creado_en: string;
  pagado_en: string | null;
  mensaje: string;
  codigo: string | null;
}
export interface ConsultaPago {
  operacion: Pedido;
  ultimo_pago: Pago | null;
  simulado: boolean;
}
export interface HistorialPagos {
  registros: Pago[];
  paginacion: { pagina_actual: number; ultima_pagina: number; total: number };
}
interface Respuesta<T> {
  data: T;
}
export function errorPago(e: unknown): string {
  if (e instanceof HttpErrorResponse) {
    if (e.status === 409)
      return 'El pedido ya fue pagado, cancelado o tiene un pago en curso. Actualiza su información antes de continuar.';
    if (e.status === 404) return 'No existe la operación o el pago solicitado.';
    if (e.status === 401) return 'Tu sesión terminó. Inicia sesión nuevamente.';
    if (e.status === 403) return 'No tienes permiso para consultar o pagar esta operación.';
    if (e.status === 0)
      return 'No se pudo conectar con la API. No inicies otro pago: consulta primero el estado del intento.';
  }
  return mensajeAutenticacion(e);
}
@Injectable({ providedIn: 'root' })
export class PagosService {
  private http = inject(HttpClient);
  private opciones = { headers: { Accept: 'application/json' } };
  operacion(id: string) {
    return this.http
      .get<Respuesta<ConsultaPago>>(
        `${API_BASE}/operaciones/${encodeURIComponent(id)}/pago`,
        this.opciones,
      )
      .pipe(
        timeout(15000),
        map((r) => r.data),
      );
  }
  pagar(orden_id: number, metodo: string, instrumento_prueba: string, clave_operacion: string) {
    return this.http
      .post<Respuesta<Pago>>(
        `${API_BASE}/pagos`,
        { orden_id, metodo, instrumento_prueba, clave_operacion },
        this.opciones,
      )
      .pipe(
        timeout(15000),
        map((r) => r.data),
      );
  }
  confirmar(id: number) {
    return this.http
      .post<Respuesta<Pago>>(`${API_BASE}/pagos/${id}/confirmar`, {}, this.opciones)
      .pipe(
        timeout(15000),
        map((r) => r.data),
      );
  }
  listar(page = 1) {
    return this.http
      .get<Respuesta<HistorialPagos>>(`${API_BASE}/pagos`, { ...this.opciones, params: { page } })
      .pipe(
        timeout(15000),
        map((r) => r.data),
      );
  }
}
