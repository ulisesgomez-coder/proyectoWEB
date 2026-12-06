import { Component, DestroyRef, inject, signal } from '@angular/core';
import { CurrencyPipe } from '@angular/common';
import { RouterLink } from '@angular/router';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import {
  Catalogo,
  CatalogoService,
  errorPublico,
  imagenPublica,
  IMAGEN_RESPALDO,
} from '../services/catalogo.service';
@Component({
  selector: 'app-catalogo',
  imports: [RouterLink, CurrencyPipe],
  template: `
    <section class="intro">
      <p class="etiqueta">CULTIVADO CERCA DE TI</p>
      <h1>
        Lo bueno empieza
        <br />
        en el huerto.
      </h1>
      <p>Descubre productos de nuestra comunidad y conoce el lugar donde crecen.</p>
    </section>
    <section aria-labelledby="titulo">
      <div class="encabezado">
        <h2 id="titulo">Explora el catálogo</h2>
        <button
          (click)="cargar(pagina())"
          [disabled]="cargando()"
        >
          Actualizar
        </button>
      </div>
      @if (cargando()) {
        <p
          role="status"
          class="estado"
        >
          Consultando los productos disponibles…
        </p>
      } @else if (error()) {
        <div
          role="alert"
          class="estado error"
        >
          <p>{{ error() }}</p>
          <button (click)="cargar(pagina())">Reintentar</button>
        </div>
      } @else if (datos(); as lista) {
        <p class="muted">
          {{ lista.paginacion.total }} productos disponibles · Página
          {{ lista.paginacion.pagina_actual }} de {{ lista.paginacion.ultima_pagina }}
        </p>
        @if (!lista.registros.length) {
          <p class="estado">No hay productos disponibles en este momento.</p>
        }
        <div class="grid">
          @for (p of lista.registros; track p.id) {
            <article class="tarjeta">
              <a
                [routerLink]="['/catalogo', p.id]"
                [attr.aria-label]="'Ver ' + p.nombre"
              >
                <img
                  [src]="imagen(p.imagen_url)"
                  [alt]="p.nombre"
                  loading="lazy"
                  width="600"
                  height="420"
                  (error)="respaldo($event)"
                />
              </a>
              <div class="contenido">
                <span class="badge">Disponible</span>
                <h3>
                  <a [routerLink]="['/catalogo', p.id]">{{ p.nombre }}</a>
                </h3>
                <p class="muted">
                  {{ p.huerto?.nombre || 'Huerto de la comunidad' }} · {{ p.huerto?.ciudad }}
                </p>
                <p class="resumen">
                  {{ p.descripcion || 'Conoce los detalles de este producto.' }}
                </p>
                <div class="pie-tarjeta">
                  <strong>
                    {{ p.precio_unitario | currency: 'MXN' : 'symbol' : '1.2-2' }} MXN /
                    {{ p.unidad }}
                  </strong>
                  <a [routerLink]="['/catalogo', p.id]">Ver detalle →</a>
                </div>
              </div>
            </article>
          }
        </div>
        @if (lista.paginacion.ultima_pagina > 1) {
          <nav
            class="paginacion"
            aria-label="Páginas del catálogo"
          >
            <button
              [disabled]="pagina() <= 1"
              (click)="cargar(pagina() - 1)"
            >
              ← Anterior
            </button>
            <span>{{ pagina() }} / {{ lista.paginacion.ultima_pagina }}</span>
            <button
              [disabled]="pagina() >= lista.paginacion.ultima_pagina"
              (click)="cargar(pagina() + 1)"
            >
              Siguiente →
            </button>
          </nav>
        }
      }
    </section>
  `,
})
export class CatalogoPage {
  private api = inject(CatalogoService);
  private destroy = inject(DestroyRef);
  datos = signal<Catalogo | null>(null);
  cargando = signal(false);
  error = signal('');
  pagina = signal(1);
  imagen = imagenPublica;
  constructor() {
    this.cargar();
  }
  cargar(page = 1) {
    this.pagina.set(page);
    this.cargando.set(true);
    this.error.set('');
    this.api
      .getCatalogoPublico(page)
      .pipe(takeUntilDestroyed(this.destroy))
      .subscribe({
        next: (data) => {
          this.datos.set(data);
          this.cargando.set(false);
        },
        error: (e) => {
          this.error.set(errorPublico(e));
          this.cargando.set(false);
        },
      });
  }
  respaldo(event: Event) {
    const img = event.target as HTMLImageElement;
    img.onerror = null;
    if (!img.src.endsWith(IMAGEN_RESPALDO)) img.src = IMAGEN_RESPALDO;
  }
}
