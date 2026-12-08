import { inject, Injectable } from '@angular/core';
import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { map, timeout } from 'rxjs';
import { API_BASE } from '../config/api.config';
import { mensajeAutenticacion } from './auth-cliente.service';
export interface Pedido {
  id: number;
  folio: string;
  usuario_id?: number;
  tipo?: string;
  fecha_limite?: string | null;
  estado: string;
  total: string;
  subtotal: string;
  notas: string | null;
  fecha_solicitud: string;
  fecha_finalizacion: string | null;
  detalles: {
    producto_id: number;
    nombre_producto: string;
    unidad: string;
    cantidad: string;
    precio_unitario: string;
    total_partida: string;
  }[];
}
export interface ListaPedidos {
  registros: Pedido[];
  paginacion: { pagina_actual: number; ultima_pagina: number; total: number };
}
interface Respuesta<T> {
  data: T;
  success: boolean;
  message: string;
}
export function errorPedido(e: unknown): string {
  if (e instanceof HttpErrorResponse) {
    if (e.status === 404) return 'No se encontró el pedido solicitado.';
    if (e.status === 409)
      return 'El pedido ya no está pendiente y no se puede cancelar. Actualiza la información.';
  }
  return mensajeAutenticacion(e);
}
@Injectable({ providedIn: 'root' })
export class PedidosService {
  private http = inject(HttpClient);
  private opciones = { headers: { Accept: 'application/json' } };
  listar(page = 1) {
    return this.http
      .get<Respuesta<ListaPedidos>>(`${API_BASE}/mis-registros`, {
        ...this.opciones,
        params: { page },
      })
      .pipe(
        timeout(15000),
        map((r) => r.data),
      );
  }
  detalle(id: string) {
    return this.http
      .get<Respuesta<Pedido>>(`${API_BASE}/mis-registros/${encodeURIComponent(id)}`, this.opciones)
      .pipe(
        timeout(15000),
        map((r) => r.data),
      );
  }
  crear(producto_id: number, cantidad: number, notas: string) {
    return this.http
      .post<Respuesta<Pedido>>(
        `${API_BASE}/mis-registros`,
        { producto_id, cantidad, notas },
        this.opciones,
      )
      .pipe(
        timeout(15000),
        map((r) => r.data),
      );
  }
  crearSeleccion(
    items: { producto_id: number; cantidad: number }[],
    notas: string,
    clave_operacion: string,
    fecha_limite?: string,
  ) {
    const ruta = fecha_limite ? 'mis-apartados' : 'mis-registros';
    return this.http
      .post<Respuesta<Pedido>>(
        `${API_BASE}/${ruta}`,
        { items, notas, clave_operacion, ...(fecha_limite ? { fecha_limite } : {}) },
        this.opciones,
      )
      .pipe(
        timeout(15000),
        map((r) => r.data),
      );
  }
  listarApartados(page = 1) {
    return this.http
      .get<Respuesta<ListaPedidos>>(`${API_BASE}/mis-apartados`, {
        ...this.opciones,
        params: { page },
      })
      .pipe(
        timeout(15000),
        map((r) => r.data),
      );
  }
  cancelarApartado(id: number) {
    return this.http
      .patch<Respuesta<Pedido>>(`${API_BASE}/mis-apartados/${id}/cancelar`, {}, this.opciones)
      .pipe(
        timeout(15000),
        map((r) => r.data),
      );
  }
  cancelar(id: number) {
    return this.http
      .patch<Respuesta<Pedido>>(`${API_BASE}/mis-registros/${id}/cancelar`, {}, this.opciones)
      .pipe(
        timeout(15000),
        map((r) => r.data),
      );
  }
}
