import { Component, DestroyRef, inject, signal } from '@angular/core';
import { CurrencyPipe, DatePipe } from '@angular/common';
import { RouterLink } from '@angular/router';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { PagosService, HistorialPagos, errorPago } from '../services/pagos.service';
@Component({
  selector: 'app-mis-pagos',
  imports: [CurrencyPipe, DatePipe, RouterLink],
  templateUrl: './mis-pagos.html',
})
export class MisPagosPage {
  private api = inject(PagosService);
  private destroy = inject(DestroyRef);
  lista = signal<HistorialPagos | null>(null);
  cargando = signal(false);
  error = signal('');
  constructor() {
    this.cargar();
  }
  cargar(page = 1) {
    if (this.cargando()) return;
    this.cargando.set(true);
    this.error.set('');
    this.api
      .listar(page)
      .pipe(takeUntilDestroyed(this.destroy))
      .subscribe({
        next: (d) => {
          this.lista.set(d);
          this.cargando.set(false);
        },
        error: (e) => {
          this.error.set(errorPago(e));
          this.cargando.set(false);
        },
      });
  }
}
