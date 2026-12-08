import { Component, DestroyRef, inject, signal } from '@angular/core';
import { CurrencyPipe, DatePipe } from '@angular/common';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { catchError, of, switchMap, tap } from 'rxjs';
import { Pedido, PedidosService, errorPedido } from '../services/pedidos.service';
@Component({
  selector: 'app-pedido-detalle',
  imports: [RouterLink, CurrencyPipe, DatePipe],
  template: `
    <a
      class="volver"
      routerLink="/mis-pedidos"
    >
      ← Mis pedidos
    </a>
    @if (cargando()) {
      <p
        role="status"
        class="estado"
      >
        Consultando el pedido…
      </p>
    } @else if (pedido(); as p) {
      <section class="cuenta-form perfil">
        <span class="badge">{{ p.estado }}</span>
        <h1>Pedido #{{ p.id }}</h1>
        <p class="folio">{{ p.folio }}</p>
        <p>{{ p.fecha_solicitud | date: 'dd/MM/yyyy HH:mm' }}</p>
        @for (d of p.detalles; track d.producto_id) {
          <h2>{{ d.nombre_producto }}</h2>
          <p>
            {{ d.cantidad }} {{ d.unidad }} ×
            {{ d.precio_unitario | currency: 'MXN' : 'symbol' : '1.2-2' }} MXN · Importe:
            {{ d.total_partida | currency: 'MXN' }} MXN
          </p>
        }
        <h2>Total: {{ p.total | currency: 'MXN' : 'symbol' : '1.2-2' }} MXN</h2>
        <p>{{ p.notas || 'Sin notas adicionales.' }}</p>
        @if (exito()) {
          <p
            class="estado"
            role="status"
          >
            {{ exito() }}
          </p>
        }
        @if (p.estado === 'pendiente' || p.estado === 'procesando_pago' || p.estado === 'pagado') {
          <p>
            <a [routerLink]="['/pagar', p.id]">
              {{ p.estado === 'pendiente' ? 'Pagar con el simulador' : 'Consultar pago' }}
            </a>
          </p>
        }
        @if (p.estado === 'pendiente') {
          @if (confirmando()) {
            <p>
              ¿Quieres cancelar este pedido? Las existencias reservadas se devolverán al catálogo.
            </p>
            <button
              (click)="cancelar()"
              [disabled]="enviando()"
            >
              {{ enviando() ? 'Cancelando…' : 'Sí, cancelar pedido' }}
            </button>
            <button
              (click)="confirmando.set(false)"
              [disabled]="enviando()"
            >
              Conservar pedido
            </button>
          } @else {
            <button (click)="confirmando.set(true)">Cancelar pedido</button>
          }
        }
      </section>
    }
    @if (error()) {
      <div
        class="estado error"
        role="alert"
      >
        <p>{{ error() }}</p>
        <button (click)="recargar()">Actualizar información</button>
      </div>
    }
  `,
})
export class PedidoDetallePage {
  private api = inject(PedidosService);
  private route = inject(ActivatedRoute);
  private destroy = inject(DestroyRef);
  pedido = signal<Pedido | null>(null);
  cargando = signal(true);
  error = signal('');
  exito = signal('');
  enviando = signal(false);
  confirmando = signal(false);
  constructor() {
    this.route.paramMap
      .pipe(
        tap(() => {
          this.cargando.set(true);
          this.pedido.set(null);
          this.error.set('');
          this.exito.set('');
          this.confirmando.set(false);
        }),
        switchMap((params) =>
          this.api.detalle(params.get('id') ?? '').pipe(
            catchError((e) => {
              this.error.set(errorPedido(e));
              return of(null);
            }),
          ),
        ),
        takeUntilDestroyed(this.destroy),
      )
      .subscribe((p) => {
        this.pedido.set(p);
        this.cargando.set(false);
      });
  }
  cancelar() {
    const p = this.pedido();
    if (!p || this.enviando()) return;
    this.enviando.set(true);
    this.error.set('');
    this.api
      .cancelar(p.id)
      .pipe(takeUntilDestroyed(this.destroy))
      .subscribe({
        next: (d) => {
          this.pedido.set(d);
          this.enviando.set(false);
          this.confirmando.set(false);
          this.exito.set('Pedido cancelado. Las existencias fueron devueltas.');
        },
        error: (e) => {
          this.enviando.set(false);
          this.error.set(errorPedido(e));
        },
      });
  }
  recargar() {
    window.location.reload();
  }
}
