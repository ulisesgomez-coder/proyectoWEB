import { computed, DestroyRef, effect, untracked, inject, Injectable, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { SesionClienteService } from './sesion-cliente.service';
import { tap, timer } from 'rxjs';
import { CatalogoService, Producto } from './catalogo.service';

export const CLAVE_SELECCIONES = 'huerticut.visitante.selecciones.v1';
export const DURACION_SESION = 24 * 60 * 60 * 1000;
export const DURACION_APARTADO = 30 * 60 * 1000;
export type TipoSeleccion = 'carrito' | 'favoritos' | 'apartados';
export interface Seleccion {
  id: number;
  cantidad: number;
  agregado: number;
  vence: number | null;
}
export interface EstadoSelecciones {
  version: 1;
  creado: number;
  carrito: Seleccion[];
  favoritos: Seleccion[];
  apartados: Seleccion[];
}
export function cantidadValida(cantidad: number, p: Producto): boolean {
  return (
    Number.isFinite(cantidad) &&
    cantidad > 0 &&
    cantidad <= Math.min(1000, Number(p.existencias)) &&
    Math.abs(cantidad * 1000 - Math.round(cantidad * 1000)) < 0.000001 &&
    (!['pieza', 'manojo'].includes(p.unidad) || Number.isInteger(cantidad))
  );
}
export function importeCentavos(p: Producto, cantidad: number): number {
  return Math.round(
    (Math.round(Number(p.precio_unitario) * 100) * Math.round(cantidad * 1000)) / 1000,
  );
}
@Injectable({ providedIn: 'root' })
export class SeleccionesService {
  private api = inject(CatalogoService);
  private sesion = inject(SesionClienteService);
  private propietario: number | null = null;
  private clave(): string {
    return this.propietario === null
      ? CLAVE_SELECCIONES
      : CLAVE_SELECCIONES + '.cliente.' + this.propietario;
  }
  private destroy = inject(DestroyRef);
  readonly aviso = signal('');
  readonly ahora = signal(Date.now());
  private estado = signal<EstadoSelecciones>(this.leer());
  readonly datos = this.estado.asReadonly();
  readonly numeroCarrito = computed(() => this.datos().carrito.length);
  readonly numeroFavoritos = computed(() => this.datos().favoritos.length);
  readonly numeroApartados = computed(
    () => this.datos().apartados.filter((x) => (x.vence ?? 0) > this.ahora()).length,
  );

  constructor() {
    this.sincronizarCuenta();
    effect(() => {
      const id = this.sesion.sesion()?.cliente.id ?? null;
      untracked(() => this.cambiarCuenta(id));
    });
    timer(15000, 15000)
      .pipe(takeUntilDestroyed(this.destroy))
      .subscribe(() => this.comprobarTiempo());
  }
  sincronizarCuenta(): void {
    this.sesion.token();
    this.cambiarCuenta(this.sesion.sesion()?.cliente.id ?? null);
  }
  private cambiarCuenta(id: number | null): void {
    if (id === this.propietario) return;
    const visitante = this.propietario === null ? this.estado() : null;
    this.propietario = id;
    const guardado = this.leer();
    this.estado.set(guardado);
    // Importar una selección visitante una sola vez, sin mezclar cuentas anteriores.
    if (id !== null && visitante && Date.now() - visitante.creado < DURACION_SESION) {
      const combinado = { ...guardado };
      for (const tipo of ['carrito', 'favoritos', 'apartados'] as const) {
        const ids = new Set(guardado[tipo].map((x) => x.id));
        combinado[tipo] = [
          ...guardado[tipo],
          ...visitante[tipo].filter((x) => !ids.has(x.id)),
        ].slice(0, 50);
      }
      combinado.creado = Math.min(visitante.creado, guardado.creado);
      try {
        this.guardar(combinado);
        sessionStorage.removeItem(CLAVE_SELECCIONES);
      } catch {
        this.aviso.set('No se pudo asociar la selección visitante. Revisa el almacenamiento.');
      }
    }
  }
  private vacio(): EstadoSelecciones {
    return { version: 1, creado: Date.now(), carrito: [], favoritos: [], apartados: [] };
  }
  private leer(): EstadoSelecciones {
    try {
      const raw = sessionStorage.getItem(this.clave());
      if (!raw) return this.vacio();
      const d = JSON.parse(raw);
      if (d.version !== 1 || !Number.isFinite(d.creado) || d.creado > Date.now()) throw new Error();
      if (Date.now() - d.creado >= DURACION_SESION) {
        sessionStorage.removeItem(this.clave());
        this.aviso.set('Tu selección temporal venció. Puedes comenzar una nueva.');
        return this.vacio();
      }
      for (const tipo of ['carrito', 'favoritos', 'apartados'] as const) {
        if (!Array.isArray(d[tipo]) || d[tipo].length > 50) throw new Error();
        const ids = new Set<number>();
        d[tipo] = d[tipo].map((x: Seleccion) => {
          if (
            !Number.isSafeInteger(x.id) ||
            x.id < 1 ||
            ids.has(x.id) ||
            !Number.isFinite(x.cantidad) ||
            x.cantidad <= 0 ||
            x.cantidad > 1000 ||
            Math.abs(x.cantidad * 1000 - Math.round(x.cantidad * 1000)) > 0.000001 ||
            !Number.isFinite(x.agregado) ||
            x.agregado < d.creado ||
            x.agregado > Date.now() ||
            (tipo === 'apartados' &&
              (!Number.isFinite(x.vence) || x.vence !== x.agregado + DURACION_APARTADO))
          )
            throw new Error();
          ids.add(x.id);
          // Solo conservamos los campos permitidos, no objetos de producto ni precios persistidos.
          return {
            id: x.id,
            cantidad: tipo === 'favoritos' ? 1 : x.cantidad,
            agregado: x.agregado,
            vence: tipo === 'apartados' ? x.vence : null,
          };
        });
      }
      return {
        version: 1,
        creado: d.creado,
        carrito: d.carrito,
        favoritos: d.favoritos,
        apartados: d.apartados,
      };
    } catch {
      this.aviso.set(
        'No se pudo recuperar la selección anterior. Puedes volver a agregar productos.',
      );
      return this.vacio();
    }
  }
  comprobarTiempo(): void {
    this.ahora.set(Date.now());
    if (Date.now() - this.estado().creado >= DURACION_SESION) {
      this.estado.set(this.vacio());
      try {
        sessionStorage.removeItem(this.clave());
      } catch {
        /* Se mantiene el estado vacío en memoria. */
      }
      this.aviso.set('Tu selección temporal venció. Puedes comenzar una nueva.');
    }
  }
  private guardar(estado: EstadoSelecciones): void {
    try {
      sessionStorage.setItem(this.clave(), JSON.stringify(estado));
    } catch {
      throw new Error(
        'El navegador no permitió guardar la selección. Revisa el almacenamiento y vuelve a intentarlo.',
      );
    }
    this.estado.set(estado);
    this.aviso.set('');
  }
  contieneFavorito(id: number): boolean {
    return this.datos().favoritos.some((x) => x.id === id);
  }
  guardarProducto(tipo: TipoSeleccion, id: number, cantidad = 1, reemplazar = false) {
    this.sincronizarCuenta();
    const propietario = this.propietario;
    // Revalidar existencia, precio y disponibilidad antes de aceptar una selección.
    return this.api.getDetalleRecurso(id).pipe(
      tap((p) => {
        this.sincronizarCuenta();
        if (propietario !== this.propietario)
          throw new Error('La cuenta cambió. Vuelve a seleccionar el producto.');
        this.comprobarTiempo();
        if (
          p.id !== id ||
          !Number.isFinite(Number(p.precio_unitario)) ||
          Number(p.precio_unitario) < 0 ||
          Number(p.existencias) <= 0
        ) {
          throw new Error('El producto no tiene información válida o ya no está disponible.');
        }
        const estado = this.estado();
        const lista = estado[tipo];
        const previo = lista.find((x) => x.id === id);
        const nuevaCantidad =
          tipo === 'favoritos'
            ? 1
            : tipo === 'carrito' && previo && !reemplazar
              ? Math.round((previo.cantidad + cantidad) * 1000) / 1000
              : cantidad;
        if (
          tipo !== 'favoritos' &&
          (!cantidadValida(cantidad, p) || !cantidadValida(nuevaCantidad, p))
        ) {
          throw new Error(
            'Revisa la cantidad: debe ser positiva, respetar las existencias y tener como máximo tres decimales. Piezas y manojos requieren enteros.',
          );
        }
        if (!previo && lista.length >= 50)
          throw new Error('Puedes guardar hasta 50 productos diferentes en cada lista.');
        if (tipo === 'favoritos' && previo) return;
        const agregado = tipo === 'apartados' ? Date.now() : (previo?.agregado ?? Date.now());
        const nuevo = {
          id,
          cantidad: nuevaCantidad,
          agregado,
          vence: tipo === 'apartados' ? agregado + DURACION_APARTADO : null,
        };
        this.guardar({
          ...estado,
          [tipo]: previo ? lista.map((x) => (x.id === id ? nuevo : x)) : [...lista, nuevo],
        });
      }),
    );
  }
  quitar(tipo: TipoSeleccion, id: number): void {
    this.comprobarTiempo();
    this.guardar({ ...this.estado(), [tipo]: this.estado()[tipo].filter((x) => x.id !== id) });
  }
  vaciar(tipo: TipoSeleccion): void {
    this.comprobarTiempo();
    this.guardar({ ...this.estado(), [tipo]: [] });
  }
}
