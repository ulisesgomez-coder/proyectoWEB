import { TestBed } from '@angular/core/testing';
import { provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideRouter } from '@angular/router';
import { clienteInterceptor } from '../auth/cliente.interceptor';
import { API_BASE } from '../config/api.config';
import {
  CLAVE_SELECCIONES,
  DURACION_APARTADO,
  DURACION_SESION,
  SeleccionesService,
  cantidadValida,
  importeCentavos,
} from './selecciones.service';
import { Producto } from './catalogo.service';

describe('Selecciones temporales del visitante', () => {
  let service: SeleccionesService;
  let http: HttpTestingController;
  const producto: Producto = {
    id: 5,
    nombre: 'Jitomates',
    descripcion: null,
    unidad: 'kg',
    precio_unitario: '25.50',
    existencias: '10.000',
    fecha_cosecha: null,
    disponible_hasta: null,
    imagen_url: '/storage/prueba.jpg',
    huerto: null,
  };
  beforeEach(() => {
    sessionStorage.removeItem(CLAVE_SELECCIONES);
    TestBed.configureTestingModule({
      providers: [
        provideRouter([]),
        provideHttpClient(withInterceptors([clienteInterceptor])),
        provideHttpClientTesting(),
      ],
    });
    service = TestBed.inject(SeleccionesService);
    http = TestBed.inject(HttpTestingController);
  });
  afterEach(() => {
    http.verify();
    sessionStorage.removeItem(CLAVE_SELECCIONES);
    vi.restoreAllMocks();
  });
  function respuesta(p = producto) {
    const req = http.expectOne(`${API_BASE}/catalogo/${p.id}`);
    expect(req.request.method).toBe('GET');
    expect(req.request.headers.has('Authorization')).toBe(false);
    req.flush({ success: true, data: p });
  }
  function agregar() {
    service.guardarProducto('carrito', 5, 2).subscribe();
    respuesta();
  }
  it('agrega sin sesión ni token, almacenando referencias en lugar del producto completo', () => {
    agregar();
    const guardado = JSON.parse(sessionStorage.getItem(CLAVE_SELECCIONES)!);
    expect(guardado.carrito[0].id).toBe(5);
    expect(guardado.carrito[0].cantidad).toBe(2);
    expect(guardado.carrito[0].nombre).toBeUndefined();
    expect(guardado.carrito[0].precio_unitario).toBeUndefined();
    expect(service.numeroCarrito()).toBe(1);
  });
  it('suma cantidades del mismo producto sin duplicar filas', () => {
    agregar();
    service.guardarProducto('carrito', 5, 1).subscribe();
    respuesta();
    expect(service.datos().carrito.length).toBe(1);
    expect(service.datos().carrito[0].cantidad).toBe(3);
  });
  it('modifica la cantidad con información actualizada', () => {
    agregar();
    service.guardarProducto('carrito', 5, 0.5, true).subscribe();
    respuesta();
    expect(service.datos().carrito[0].cantidad).toBe(0.5);
  });
  it('rechaza cero y cantidades superiores al stock sin perder la selección', () => {
    agregar();
    for (const cantidad of [0, -1, 11, 1.0001]) {
      let fallo = false;
      service
        .guardarProducto('carrito', 5, cantidad, true)
        .subscribe({ error: () => (fallo = true) });
      respuesta();
      expect(fallo).toBe(true);
    }
    expect(service.datos().carrito[0].cantidad).toBe(2);
  });
  it('impide que la suma de cantidades supere las existencias', () => {
    agregar();
    let fallo = false;
    service.guardarProducto('carrito', 5, 9).subscribe({ error: () => (fallo = true) });
    respuesta();
    expect(fallo).toBe(true);
    expect(service.datos().carrito[0].cantidad).toBe(2);
  });
  it('exige enteros para piezas y manojos', () => {
    expect(cantidadValida(0.5, { ...producto, unidad: 'pieza' })).toBe(false);
    expect(cantidadValida(2, { ...producto, unidad: 'manojo' })).toBe(true);
  });
  it('un 404 no agrega productos inexistentes', () => {
    service.guardarProducto('carrito', 999, 1).subscribe({ error: () => {} });
    http.expectOne(`${API_BASE}/catalogo/999`).flush({}, { status: 404, statusText: 'Not Found' });
    expect(service.numeroCarrito()).toBe(0);
  });
  it('elimina y vacía sin modificar otras listas', () => {
    agregar();
    service.guardarProducto('favoritos', 5).subscribe();
    respuesta();
    service.quitar('carrito', 5);
    expect(service.numeroCarrito()).toBe(0);
    expect(service.numeroFavoritos()).toBe(1);
    service.vaciar('favoritos');
    expect(service.numeroFavoritos()).toBe(0);
  });
  it('favoritos no admite duplicados', () => {
    for (let i = 0; i < 2; i++) {
      service.guardarProducto('favoritos', 5).subscribe();
      respuesta();
    }
    expect(service.numeroFavoritos()).toBe(1);
  });
  it('recupera el carrito después de reconstruir el servicio como en una recarga', () => {
    agregar();
    const nuevo = TestBed.runInInjectionContext(() => new SeleccionesService());
    expect(nuevo.datos().carrito[0].cantidad).toBe(2);
  });
  it('se recupera de contenido corrupto sin afectar la sesión del cliente', () => {
    sessionStorage.setItem(CLAVE_SELECCIONES, 'texto-no-json');
    sessionStorage.setItem('otra-clave', 'conservar');
    const nuevo = TestBed.runInInjectionContext(() => new SeleccionesService());
    expect(nuevo.numeroCarrito()).toBe(0);
    expect(nuevo.aviso()).not.toBe('');
    expect(sessionStorage.getItem('otra-clave')).toBe('conservar');
    sessionStorage.removeItem('otra-clave');
  });
  it('un apartado vence a los 30 minutos y se conserva para mostrar su estado', () => {
    service.guardarProducto('apartados', 5, 2).subscribe();
    respuesta();
    const item = service.datos().apartados[0];
    expect(item.vence).toBe(item.agregado + DURACION_APARTADO);
    expect(service.numeroApartados()).toBe(1);
    vi.spyOn(Date, 'now').mockReturnValue(item.vence! + 1);
    service.comprobarTiempo();
    expect(service.numeroApartados()).toBe(0);
    expect(service.datos().apartados.length).toBe(1);
  });
  it('la selección completa caduca después de 24 horas', () => {
    agregar();
    vi.spyOn(Date, 'now').mockReturnValue(service.datos().creado + DURACION_SESION + 1);
    service.comprobarTiempo();
    expect(service.numeroCarrito()).toBe(0);
    expect(sessionStorage.getItem(CLAVE_SELECCIONES)).toBeNull();
  });
  it('si el almacenamiento falla no informa una selección guardada', () => {
    vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
      throw new Error('Cuota excedida');
    });
    let mensaje = '';
    service.guardarProducto('carrito', 5, 1).subscribe({ error: (e) => (mensaje = e.message) });
    respuesta();
    expect(service.numeroCarrito()).toBe(0);
    expect(mensaje).toContain('navegador');
  });
  it('calcula el importe a centavos con cantidades fraccionarias', () => {
    expect(importeCentavos(producto, 0.333)).toBe(849);
  });
});
