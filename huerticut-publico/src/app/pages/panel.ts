import { Component, DestroyRef, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { forkJoin } from 'rxjs';
import { SesionClienteService } from '../services/sesion-cliente.service';
import { PedidosService, errorPedido } from '../services/pedidos.service';
@Component({
  selector: 'app-panel',
  imports: [RouterLink],
  template: `
    <section class="intro">
      <h1>Hola, {{ sesion.sesion()?.cliente?.nombres }}</h1>
      <p>{{ sesion.sesion()?.cliente?.correo }}</p>
      <p>Tu espacio para revisar operaciones antes del pago.</p>
    </section>
    @if (error()) {
      <p
        role="alert"
        class="estado error"
      >
        {{ error() }}
      </p>
    }
    @if (resumen(); as r) {
      <p class="estado">{{ r.pedidos }} pedidos · {{ r.apartados }} apartados en tu historial.</p>
    }
    <nav
      class="botones-seleccion"
      aria-label="Mi cuenta"
    >
      <a routerLink="/mi-cuenta">Editar perfil</a>
      <a routerLink="/carrito">Mi carrito</a>
      <a routerLink="/mis-pagos">Mis pagos</a>
      <a routerLink="/mis-pedidos">Mis pedidos</a>
      <a routerLink="/mis-apartados">Mis apartados privados</a>
      <a routerLink="/favoritos">Mis favoritos</a>
    </nav>
    <button
      (click)="cargar()"
      [disabled]="cargando()"
    >
      Actualizar resumen
    </button>
  `,
})
export class PanelPage {
  readonly sesion = inject(SesionClienteService);
  private api = inject(PedidosService);
  private destroy = inject(DestroyRef);
  resumen = signal<{ pedidos: number; apartados: number } | null>(null);
  error = signal('');
  cargando = signal(false);
  constructor() {
    this.cargar();
  }
  cargar() {
    this.cargando.set(true);
    this.error.set('');
    forkJoin([this.api.listar(), this.api.listarApartados()])
      .pipe(takeUntilDestroyed(this.destroy))
      .subscribe({
        next: ([p, a]) => {
          this.resumen.set({ pedidos: p.paginacion.total, apartados: a.paginacion.total });
          this.cargando.set(false);
        },
        error: (e) => {
          this.error.set(errorPedido(e));
          this.cargando.set(false);
        },
      });
  }
}
