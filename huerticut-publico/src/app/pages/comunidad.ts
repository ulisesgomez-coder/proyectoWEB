import { Component, DestroyRef, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { CatalogoService, Informacion, errorPublico } from '../services/catalogo.service';
@Component({
  selector: 'app-comunidad',
  template: `
    <section class="intro">
      <p class="etiqueta">NUESTRA COMUNIDAD</p>
      <h1>Crecemos juntos.</h1>
      <p>Conoce la disponibilidad actual de nuestro catálogo.</p>
    </section>
    @if (cargando()) {
      <p
        role="status"
        class="estado"
      >
        Consultando la información…
      </p>
    } @else if (error()) {
      <div
        role="alert"
        class="estado error"
      >
        <p>{{ error() }}</p>
        <button (click)="cargar()">Reintentar</button>
      </div>
    } @else if (datos(); as info) {
      <div class="estadisticas">
        <article>
          <strong>{{ info.productos_disponibles }}</strong>
          <h2>Productos disponibles</h2>
          <p>Con existencias y vigencia actual.</p>
        </article>
        <article>
          <strong>{{ info.huertos_participantes }}</strong>
          <h2>Huertos participantes</h2>
          <p>Huertos activos con productos en el catálogo.</p>
        </article>
      </div>
      <p class="muted">Las cifras se consultan al abrir esta página.</p>
      <button (click)="cargar()">Actualizar cifras</button>
    }
  `,
})
export class ComunidadPage {
  private api = inject(CatalogoService);
  private destroy = inject(DestroyRef);
  datos = signal<Informacion | null>(null);
  cargando = signal(false);
  error = signal('');
  constructor() {
    this.cargar();
  }
  cargar() {
    this.cargando.set(true);
    this.error.set('');
    this.api
      .getInformacionSecciones()
      .pipe(takeUntilDestroyed(this.destroy))
      .subscribe({
        next: (d) => {
          this.datos.set(d);
          this.cargando.set(false);
        },
        error: (e) => {
          this.error.set(errorPublico(e));
          this.cargando.set(false);
        },
      });
  }
}
