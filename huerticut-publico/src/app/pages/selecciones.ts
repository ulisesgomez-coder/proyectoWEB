import { Component, computed, DestroyRef, effect, inject, signal } from '@angular/core';
import { CurrencyPipe, DatePipe } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { catchError, forkJoin, of, Subscription } from 'rxjs';
import {
  CatalogoService,
  Producto,
  imagenPublica,
  IMAGEN_RESPALDO,
} from '../services/catalogo.service';
import {
  cantidadValida,
  importeCentavos,
  SeleccionesService,
  TipoSeleccion,
} from '../services/selecciones.service';
import { errorSeleccion } from '../components/acciones-producto';

@Component({
  selector: 'app-selecciones',
  imports: [CurrencyPipe, DatePipe, FormsModule, RouterLink],
  templateUrl: './selecciones.html',
})
export class SeleccionesPage {
  readonly seleccion = inject(SeleccionesService);
  private api = inject(CatalogoService);
  private destroy = inject(DestroyRef);
  readonly tipo = inject(ActivatedRoute).snapshot.data['tipo'] as TipoSeleccion;
  readonly titulo =
    this.tipo === 'carrito'
      ? 'Mi carrito'
      : this.tipo === 'favoritos'
        ? 'Mis favoritos'
        : 'Mis apartados';
  readonly elementos = computed(() => this.seleccion.datos()[this.tipo]);
  readonly ids = computed(() =>
    this.elementos()
      .map((x) => x.id)
      .join(','),
  );
  readonly productos = signal<Record<number, Producto>>({});
  readonly fallos = signal<Record<number, string>>({});
  readonly cargando = signal(false);
  readonly ocupado = signal<number | null>(null);
  readonly error = signal('');
  readonly mensaje = signal('');
  confirmarVacio = signal(false);
  cantidades: Record<number, number> = {};
  imagen = imagenPublica;
  private consulta?: Subscription;
  readonly total = computed(
    () =>
      this.elementos().reduce((total, x) => {
        const p = this.productos()[x.id];
        return total + (p && cantidadValida(x.cantidad, p) ? importeCentavos(p, x.cantidad) : 0);
      }, 0) / 100,
  );
  readonly incompleto = computed(() =>
    this.elementos().some(
      (x) => !this.productos()[x.id] || !cantidadValida(x.cantidad, this.productos()[x.id]),
    ),
  );
  constructor() {
    effect(() => {
      this.ids();
      this.cargar();
    });
    this.destroy.onDestroy(() => this.consulta?.unsubscribe());
  }
  cargar() {
    this.consulta?.unsubscribe();
    const lista = this.elementos();
    this.productos.set({});
    this.fallos.set({});
    this.cargando.set(lista.length > 0);
    if (!lista.length) return;
    this.consulta = forkJoin(
      lista.map((x) =>
        this.api.getDetalleRecurso(x.id).pipe(catchError((e) => of({ fallo: errorSeleccion(e) }))),
      ),
    ).subscribe((resultados) => {
      const productos: Record<number, Producto> = {};
      const fallos: Record<number, string> = {};
      resultados.forEach((r, i) => {
        const id = lista[i].id;
        if ('fallo' in r) fallos[id] = r.fallo;
        else if (r.id === id && Number.isFinite(Number(r.precio_unitario))) productos[id] = r;
        else fallos[id] = 'El producto no tiene datos válidos.';
        this.cantidades[id] = lista[i].cantidad;
      });
      this.productos.set(productos);
      this.fallos.set(fallos);
      this.cargando.set(false);
    });
  }
  disponible(id: number, cantidad: number) {
    const p = this.productos()[id];
    return !!p && cantidadValida(cantidad, p);
  }
  vencido(vence: number | null) {
    return (vence ?? 0) <= this.seleccion.ahora();
  }
  paso(p: Producto) {
    return ['pieza', 'manojo'].includes(p.unidad) ? 1 : 0.001;
  }
  importe(p: Producto, cantidad: number) {
    return importeCentavos(p, cantidad) / 100;
  }
  cambiar(id: number) {
    this.guardar(this.tipo, id, this.cantidades[id], true);
  }
  agregarCarrito(id: number, cantidad = 1) {
    this.guardar('carrito', id, cantidad);
  }
  renovar(id: number, cantidad: number) {
    this.guardar('apartados', id, cantidad, true);
  }
  private guardar(tipo: TipoSeleccion, id: number, cantidad: number, reemplazar = false) {
    if (this.ocupado() !== null) return;
    this.error.set('');
    this.mensaje.set('');
    this.ocupado.set(id);
    this.seleccion
      .guardarProducto(tipo, id, cantidad, reemplazar)
      .pipe(takeUntilDestroyed(this.destroy))
      .subscribe({
        next: (p) => {
          this.productos.update((datos) => ({ ...datos, [p.id]: p }));
          this.ocupado.set(null);
          this.mensaje.set('Selección actualizada correctamente.');
        },
        error: (e) => {
          this.ocupado.set(null);
          this.error.set(errorSeleccion(e));
        },
      });
  }
  quitar(id: number) {
    try {
      this.seleccion.quitar(this.tipo, id);
      this.error.set('');
      this.mensaje.set('Producto eliminado de la lista.');
    } catch (e) {
      this.error.set(errorSeleccion(e));
    }
  }
  vaciar() {
    try {
      this.seleccion.vaciar(this.tipo);
      this.confirmarVacio.set(false);
      this.error.set('');
      this.mensaje.set('Lista vaciada.');
    } catch (e) {
      this.error.set(errorSeleccion(e));
    }
  }
  respaldo(event: Event) {
    const img = event.target as HTMLImageElement;
    if (!img.src.endsWith(IMAGEN_RESPALDO)) img.src = IMAGEN_RESPALDO;
  }
}
