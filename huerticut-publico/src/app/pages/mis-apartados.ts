import { Component, DestroyRef, inject, signal } from '@angular/core';
import { CurrencyPipe, DatePipe } from '@angular/common';
import { RouterLink } from '@angular/router';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { PedidosService, ListaPedidos, errorPedido } from '../services/pedidos.service';
@Component({
  selector: 'app-mis-apartados',
  imports: [CurrencyPipe, DatePipe, RouterLink],
  templateUrl: './mis-apartados.html',
})
export class MisApartadosPage {
  private api = inject(PedidosService);
  private destroy = inject(DestroyRef);
  lista = signal<ListaPedidos | null>(null);
  error = signal('');
  ocupado = signal(false);
  confirmar = signal<number | null>(null);
  constructor() {
    this.cargar();
  }
  cargar(page = 1) {
    this.ocupado.set(true);
    this.error.set('');
    this.api
      .listarApartados(page)
      .pipe(takeUntilDestroyed(this.destroy))
      .subscribe({
        next: (r) => {
          this.lista.set(r);
          this.ocupado.set(false);
        },
        error: (e) => {
          this.error.set(errorPedido(e));
          this.ocupado.set(false);
        },
      });
  }
  cancelar(id: number) {
    if (this.ocupado()) return;
    this.ocupado.set(true);
    this.error.set('');
    this.api
      .cancelarApartado(id)
      .pipe(takeUntilDestroyed(this.destroy))
      .subscribe({
        next: () => {
          this.confirmar.set(null);
          this.cargar(this.lista()?.paginacion.pagina_actual);
        },
        error: (e) => {
          this.error.set(errorPedido(e));
          this.ocupado.set(false);
        },
      });
  }
}
