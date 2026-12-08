import { Component, DestroyRef, inject, input, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { HttpErrorResponse } from '@angular/common/http';
import { Producto, errorPublico } from '../services/catalogo.service';
import { SeleccionesService, TipoSeleccion } from '../services/selecciones.service';
export function errorSeleccion(e: unknown): string {
  return e instanceof HttpErrorResponse
    ? errorPublico(e)
    : e instanceof Error
      ? e.message
      : 'No se pudo guardar la selección.';
}
@Component({
  selector: 'app-acciones-producto',
  imports: [FormsModule, RouterLink],
  templateUrl: './acciones-producto.html',
})
export class AccionesProducto {
  producto = input.required<Producto>();
  readonly seleccion = inject(SeleccionesService);
  private destroy = inject(DestroyRef);
  cantidad = 1;
  ocupado = signal(false);
  mensaje = signal('');
  error = signal('');
  paso() {
    return ['pieza', 'manojo'].includes(this.producto().unidad) ? 1 : 0.001;
  }
  agregar(tipo: TipoSeleccion) {
    if (this.ocupado()) return;
    this.error.set('');
    this.mensaje.set('');
    this.ocupado.set(true);
    this.seleccion
      .guardarProducto(tipo, this.producto().id, this.cantidad)
      .pipe(takeUntilDestroyed(this.destroy))
      .subscribe({
        next: () => {
          this.ocupado.set(false);
          this.mensaje.set(
            tipo === 'carrito'
              ? 'Producto agregado al carrito.'
              : tipo === 'favoritos'
                ? 'Producto guardado en favoritos.'
                : 'Apartado temporal guardado durante 30 minutos.',
          );
        },
        error: (e) => {
          this.ocupado.set(false);
          this.error.set(errorSeleccion(e));
        },
      });
  }
  favorito() {
    if (this.seleccion.contieneFavorito(this.producto().id)) {
      try {
        this.seleccion.quitar('favoritos', this.producto().id);
        this.error.set('');
        this.mensaje.set('Producto eliminado de favoritos.');
      } catch (e) {
        this.error.set(errorSeleccion(e));
      }
    } else this.agregar('favoritos');
  }
}
