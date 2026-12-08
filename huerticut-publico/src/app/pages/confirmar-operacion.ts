import { Component, DestroyRef, inject, signal } from '@angular/core';
import { CurrencyPipe } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { forkJoin } from 'rxjs';
import { CatalogoService, Producto } from '../services/catalogo.service';
import {
  SeleccionesService,
  cantidadValida,
  importeCentavos,
} from '../services/selecciones.service';
import { SesionClienteService } from '../services/sesion-cliente.service';
import { PedidosService, Pedido, errorPedido } from '../services/pedidos.service';

@Component({
  selector: 'app-confirmar-operacion',
  imports: [CurrencyPipe, FormsModule, RouterLink],
  templateUrl: './confirmar-operacion.html',
})
export class ConfirmarOperacionPage {
  readonly apartado = inject(ActivatedRoute).snapshot.data['apartado'] === true;
  readonly sesion = inject(SesionClienteService);
  private seleccion = inject(SeleccionesService);
  private catalogo = inject(CatalogoService);
  private api = inject(PedidosService);
  private destroy = inject(DestroyRef);
  productos = signal<Producto[]>([]);
  items: { producto_id: number; cantidad: number }[] = [];
  cargando = signal(true);
  enviando = signal(false);
  error = signal('');
  resultado = signal<Pedido | null>(null);
  total = signal(0);
  notas = '';
  fecha = '';
  acepto = false;
  private clave = crypto.randomUUID();
  private enviado: {
    items: { producto_id: number; cantidad: number }[];
    notas: string;
    fecha?: string;
  } | null = null;
  readonly cuenta = this.sesion.sesion()?.cliente.id;
  constructor() {
    this.cargar();
  }
  cargar() {
    this.seleccion.sincronizarCuenta();
    this.seleccion.comprobarTiempo();
    const lista = this.apartado
      ? this.seleccion.datos().apartados.filter((x) => (x.vence ?? 0) > Date.now())
      : this.seleccion.datos().carrito;
    this.items = lista.map((x) => ({ producto_id: x.id, cantidad: x.cantidad }));
    this.error.set('');
    this.productos.set([]);
    if (!this.items.length) {
      this.cargando.set(false);
      this.error.set('Tu selección está vacía o venció. Agrega productos antes de continuar.');
      return;
    }
    this.cargando.set(true);
    forkJoin(this.items.map((x) => this.catalogo.getDetalleRecurso(x.producto_id)))
      .pipe(takeUntilDestroyed(this.destroy))
      .subscribe({
        next: (productos) => {
          this.cargando.set(false);
          if (
            productos.some(
              (p, i) =>
                p.id !== this.items[i].producto_id || !cantidadValida(this.items[i].cantidad, p),
            )
          ) {
            this.error.set('La disponibilidad cambió. Ajusta las cantidades en tu selección.');
            return;
          }
          this.productos.set(productos);
          this.total.set(
            productos.reduce((s, p, i) => s + importeCentavos(p, this.items[i].cantidad), 0) / 100,
          );
        },
        error: (e) => {
          this.cargando.set(false);
          this.error.set(errorPedido(e));
        },
      });
  }
  confirmar() {
    if (this.enviando() || this.resultado() || !this.acepto || !this.productos().length) return;
    if (!this.sesion.token() || this.cuenta !== this.sesion.sesion()?.cliente.id) {
      this.error.set('La sesión cambió. Inicia sesión y vuelve a revisar la selección.');
      return;
    }
    if (!this.enviado) {
      const limite = new Date(this.fecha).getTime();
      if (
        this.apartado &&
        (!Number.isFinite(limite) || limite <= Date.now() || limite > Date.now() + 86400000)
      ) {
        this.error.set('Elige una fecha futura dentro de las próximas 24 horas.');
        return;
      }
      if (this.notas.length > 1000) {
        this.error.set('Las observaciones admiten hasta 1000 caracteres.');
        return;
      }
      this.enviado = {
        items: this.items,
        notas: this.notas.trim(),
        fecha: this.apartado ? new Date(limite).toISOString() : undefined,
      };
    }
    this.enviando.set(true);
    this.error.set('');
    const datos = this.enviado;
    this.api
      .crearSeleccion(datos.items, datos.notas, this.clave, datos.fecha)
      .pipe(takeUntilDestroyed(this.destroy))
      .subscribe({
        next: (pedido) => {
          this.enviando.set(false);
          if (this.cuenta !== this.sesion.sesion()?.cliente.id) return;
          this.resultado.set(pedido);
          try {
            for (const item of datos.items)
              this.seleccion.quitar(this.apartado ? 'apartados' : 'carrito', item.producto_id);
          } catch {
            this.error.set(
              'La operación está registrada, pero no se pudo limpiar la selección local. No la envíes nuevamente.',
            );
          }
        },
        error: (e) => {
          this.enviando.set(false);
          this.error.set(errorPedido(e));
          // Un error de validación confirma que no se creó: permite corregir los datos.
          if (e.status === 422) this.enviado = null;
        },
      });
  }
}
