import { Component, DestroyRef, inject, signal } from '@angular/core';
import { CurrencyPipe } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { catchError, of, switchMap, tap } from 'rxjs';
import { CatalogoService, Producto, errorPublico } from '../services/catalogo.service';
import { PedidosService, errorPedido } from '../services/pedidos.service';
@Component({
  selector: 'app-nuevo-pedido',
  imports: [FormsModule, RouterLink, CurrencyPipe],
  template: `
    <a
      class="volver"
      routerLink="/catalogo"
    >
      ← Volver al catálogo
    </a>
    <section class="cuenta-form">
      <h1>Crear pedido</h1>
      @if (cargando()) {
        <p
          class="estado"
          role="status"
        >
          Consultando disponibilidad…
        </p>
      } @else if (producto(); as p) {
        <h2>{{ p.nombre }}</h2>
        <p>
          {{ p.precio_unitario | currency: 'MXN' : 'symbol' : '1.2-2' }} MXN / {{ p.unidad }} ·
          Disponibles: {{ p.existencias }} {{ p.unidad }}
        </p>
        <form
          #form="ngForm"
          (ngSubmit)="crear(form.valid === true)"
        >
          <label for="cantidad-pedido">Cantidad ({{ p.unidad }})</label>
          <input
            id="cantidad-pedido"
            type="number"
            name="cantidad"
            [(ngModel)]="cantidad"
            required
            [min]="paso()"
            [step]="paso()"
            [max]="maximo()"
            [disabled]="enviando()"
          />
          <label for="notas-pedido">Notas (opcional)</label>
          <textarea
            id="notas-pedido"
            name="notas"
            [(ngModel)]="notas"
            maxlength="1000"
            rows="3"
            [disabled]="enviando()"
          ></textarea>
          <p>
            Total estimado:
            <strong>{{ estimado() | currency: 'MXN' : 'symbol' : '1.2-2' }} MXN</strong>
          </p>
          <p>
            Al confirmar se reservarán las existencias. Puedes cancelar mientras el pedido esté
            pendiente. Este paso no realiza ningún cobro.
          </p>
          <button
            type="submit"
            [disabled]="enviando() || incierto()"
          >
            {{ enviando() ? 'Creando pedido…' : 'Confirmar pedido' }}
          </button>
        </form>
      }
      @if (error()) {
        <p
          role="alert"
          class="estado error"
        >
          {{ error() }}
        </p>
      }
      @if (incierto()) {
        <p>
          Consulta tus pedidos antes de intentar crear otro; la solicitud pudo haberse guardado.
        </p>
        <a routerLink="/mis-pedidos">Revisar mis pedidos</a>
      }
    </section>
  `,
})
export class NuevoPedidoPage {
  private catalogo = inject(CatalogoService);
  private api = inject(PedidosService);
  private route = inject(ActivatedRoute);
  private router = inject(Router);
  private destroy = inject(DestroyRef);
  producto = signal<Producto | null>(null);
  cargando = signal(true);
  enviando = signal(false);
  error = signal('');
  incierto = signal(false);
  cantidad = 1;
  notas = '';
  constructor() {
    this.route.paramMap
      .pipe(
        tap(() => {
          this.cargando.set(true);
          this.error.set('');
          this.producto.set(null);
        }),
        switchMap((params) => {
          const raw = params.get('id') ?? '';
          const id = Number(raw);
          if (!/^\d+$/.test(raw) || !Number.isSafeInteger(id) || id < 1) {
            this.error.set('El producto no es válido.');
            return of(null);
          }
          return this.catalogo.getDetalleRecurso(id).pipe(
            catchError((e) => {
              this.error.set(errorPublico(e));
              return of(null);
            }),
          );
        }),
        takeUntilDestroyed(this.destroy),
      )
      .subscribe((p) => {
        this.producto.set(p);
        this.cargando.set(false);
        this.cantidad = Math.min(1, Number(p?.existencias ?? 1));
      });
  }
  paso() {
    return ['pieza', 'manojo'].includes(this.producto()?.unidad ?? '') ? 1 : 0.001;
  }
  maximo() {
    return Math.min(1000, Number(this.producto()?.existencias ?? 0));
  }
  estimado() {
    return Number(this.producto()?.precio_unitario ?? 0) * (Number(this.cantidad) || 0);
  }
  crear(valido: boolean) {
    if (this.enviando() || this.incierto()) return;
    this.error.set('');
    const p = this.producto();
    if (
      !p ||
      !valido ||
      !Number.isFinite(this.cantidad) ||
      this.cantidad <= 0 ||
      this.cantidad > this.maximo() ||
      (this.paso() === 1 && !Number.isInteger(this.cantidad))
    ) {
      this.error.set('Revisa la cantidad y las existencias disponibles.');
      return;
    }
    this.enviando.set(true);
    this.api
      .crear(p.id, this.cantidad, this.notas)
      .pipe(takeUntilDestroyed(this.destroy))
      .subscribe({
        next: (pedido) => {
          this.enviando.set(false);
          void this.router.navigate(['/mis-pedidos', pedido.id], { replaceUrl: true });
        },
        error: (e) => {
          this.enviando.set(false);
          this.error.set(errorPedido(e));
          if (!e.status || e.status >= 500) this.incierto.set(true);
        },
      });
  }
}
