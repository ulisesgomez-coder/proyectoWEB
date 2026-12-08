import { Component, DestroyRef, inject, signal } from '@angular/core';
import { CurrencyPipe, DatePipe } from '@angular/common';
import { RouterLink } from '@angular/router';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { PedidosService, ListaPedidos, errorPedido } from '../services/pedidos.service';
@Component({
  selector: 'app-mis-pedidos',
  imports: [RouterLink, CurrencyPipe, DatePipe],
  template: `
    <section class="intro">
      <p class="etiqueta">ÁREA DEL CLIENTE</p>
      <h1>Mis pedidos</h1>
      <p>Consulta los pedidos que has realizado en HuertiCUT.</p>
      <a routerLink="/catalogo">Elegir un producto →</a>
    </section>
    <button
      (click)="cargar(pagina())"
      [disabled]="cargando()"
    >
      Actualizar pedidos
    </button>
    @if (cargando()) {
      <p
        role="status"
        class="estado"
      >
        Consultando tus pedidos…
      </p>
    } @else if (error()) {
      <p
        role="alert"
        class="estado error"
      >
        {{ error() }}
      </p>
    } @else if (datos(); as lista) {
      @if (!lista.registros.length) {
        <p class="estado">
          Todavía no tienes pedidos. Elige un producto del catálogo para comenzar.
        </p>
      }
      @for (p of lista.registros; track p.id) {
        <article class="estado">
          <span class="badge">{{ p.estado }}</span>
          <p>{{ p.folio }}</p>
          <h2>
            <a [routerLink]="['/mis-pedidos', p.id]">Pedido #{{ p.id }}</a>
          </h2>
          <p>
            {{ p.fecha_solicitud | date: 'dd/MM/yyyy HH:mm' }} ·
            {{ p.total | currency: 'MXN' : 'symbol' : '1.2-2' }} MXN
          </p>
          @for (d of p.detalles; track d.producto_id) {
            <p>{{ d.nombre_producto }} · {{ d.cantidad }} {{ d.unidad }}</p>
          }
          <a [routerLink]="['/mis-pedidos', p.id]">Ver pedido →</a>
        </article>
      }
      @if (lista.paginacion.ultima_pagina > 1) {
        <nav
          class="paginacion"
          aria-label="Páginas de pedidos"
        >
          <button
            [disabled]="pagina() <= 1"
            (click)="cargar(pagina() - 1)"
          >
            Anterior
          </button>
          <span>{{ pagina() }} / {{ lista.paginacion.ultima_pagina }}</span>
          <button
            [disabled]="pagina() >= lista.paginacion.ultima_pagina"
            (click)="cargar(pagina() + 1)"
          >
            Siguiente
          </button>
        </nav>
      }
    }
  `,
})
export class MisPedidosPage {
  private api = inject(PedidosService);
  private destroy = inject(DestroyRef);
  datos = signal<ListaPedidos | null>(null);
  pagina = signal(1);
  cargando = signal(false);
  error = signal('');
  constructor() {
    this.cargar();
  }
  cargar(page = 1) {
    this.pagina.set(page);
    this.cargando.set(true);
    this.error.set('');
    this.api
      .listar(page)
      .pipe(takeUntilDestroyed(this.destroy))
      .subscribe({
        next: (d) => {
          this.datos.set(d);
          this.cargando.set(false);
        },
        error: (e) => {
          this.error.set(errorPedido(e));
          this.cargando.set(false);
        },
      });
  }
}
