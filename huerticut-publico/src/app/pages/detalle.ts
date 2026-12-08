import { AccionesProducto } from '../components/acciones-producto';
import { Component, DestroyRef, inject, signal } from '@angular/core';
import { CurrencyPipe } from '@angular/common';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { catchError, of, switchMap, tap } from 'rxjs';
import {
  CatalogoService,
  Producto,
  errorPublico,
  imagenPublica,
  IMAGEN_RESPALDO,
} from '../services/catalogo.service';
@Component({
  selector: 'app-detalle',
  imports: [RouterLink, CurrencyPipe, AccionesProducto],
  template: `
    <a
      class="volver"
      routerLink="/catalogo"
    >
      ← Volver al catálogo
    </a>
    @if (cargando()) {
      <p
        role="status"
        class="estado"
      >
        Cargando el producto…
      </p>
    } @else if (error()) {
      <div
        role="alert"
        class="estado error"
      >
        <h1>No pudimos mostrar el producto</h1>
        <p>{{ error() }}</p>
        <button (click)="reintentar()">Reintentar</button>
      </div>
    } @else if (producto(); as p) {
      <section class="detalle">
        <div>
          <button
            class="foto"
            (click)="ampliada.showModal()"
            aria-label="Ampliar imagen del producto"
          >
            <img
              [src]="imagen(p.imagen_url)"
              [alt]="p.nombre"
              (error)="respaldo($event)"
            />
          </button>
          <p class="muted">Selecciona la imagen para ampliarla.</p>
        </div>
        <div>
          <span class="badge">Disponible</span>
          <h1>{{ p.nombre }}</h1>
          <p class="precio">
            {{ p.precio_unitario | currency: 'MXN' : 'symbol' : '1.2-2' }} MXN
            <small>/ {{ p.unidad }}</small>
          </p>
          <p>{{ p.descripcion || 'Este producto aún no tiene descripción.' }}</p>
          <dl>
            <dt>Huerto</dt>
            <dd>{{ p.huerto?.nombre || 'Sin especificar' }}</dd>
            <dt>Ciudad</dt>
            <dd>{{ p.huerto?.ciudad || 'Sin especificar' }}</dd>
            <dt>Existencias</dt>
            <dd>{{ p.existencias }} {{ p.unidad }}</dd>
            <dt>Fecha de cosecha</dt>
            <dd>{{ p.fecha_cosecha || 'Sin especificar' }}</dd>
            <dt>Disponible hasta</dt>
            <dd>{{ p.disponible_hasta || 'Sin fecha límite indicada' }}</dd>
          </dl>
          <app-acciones-producto [producto]="p" />
          <p><a [routerLink]="['/mis-pedidos/nuevo', p.id]">Solicitar este producto →</a></p>
        </div>
      </section>
      <dialog #ampliada>
        <button
          autofocus
          (click)="ampliada.close()"
        >
          Cerrar imagen ×
        </button>
        <img
          [src]="imagen(p.imagen_url)"
          [alt]="p.nombre"
          (error)="respaldo($event)"
        />
      </dialog>
    }
  `,
})
export class DetallePage {
  private api = inject(CatalogoService);
  private route = inject(ActivatedRoute);
  private destroy = inject(DestroyRef);
  producto = signal<Producto | null>(null);
  cargando = signal(true);
  error = signal('');
  imagen = imagenPublica;
  constructor() {
    this.route.paramMap
      .pipe(
        tap(() => {
          this.cargando.set(true);
          this.error.set('');
          this.producto.set(null);
        }),
        switchMap((params) => {
          const raw = params.get('id') || '';
          const id = Number(raw);
          if (!/^\d+$/.test(raw) || !Number.isSafeInteger(id) || id < 1) {
            this.error.set('El identificador del producto no es válido.');
            return of(null);
          }
          return this.api.getDetalleRecurso(id).pipe(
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
      });
  }
  reintentar() {
    window.location.reload();
  }
  respaldo(event: Event) {
    const img = event.target as HTMLImageElement;
    if (!img.src.endsWith(IMAGEN_RESPALDO)) img.src = IMAGEN_RESPALDO;
  }
}
