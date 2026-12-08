import { TestBed } from '@angular/core/testing';
import { provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import {
  provideRouter,
  Router,
  ActivatedRouteSnapshot,
  RouterStateSnapshot,
} from '@angular/router';
import { clienteInterceptor } from '../auth/cliente.interceptor';
import { clienteGuard } from '../auth/cliente.guard';
import { API_BASE } from '../config/api.config';
import { SesionClienteService } from './sesion-cliente.service';
import { SeleccionesService, CLAVE_SELECCIONES } from './selecciones.service';
import { PedidosService } from './pedidos.service';

describe('Operaciones privadas del carrito', () => {
  let http: HttpTestingController;
  let sesion: SesionClienteService;
  let seleccion: SeleccionesService;
  const producto = {
    id: 5,
    nombre: 'Jitomate',
    unidad: 'kg',
    precio_unitario: '25.50',
    existencias: '10.000',
    descripcion: null,
    fecha_cosecha: null,
    disponible_hasta: null,
    imagen_url: null,
    huerto: null,
  };
  beforeEach(() => {
    sessionStorage.clear();
    TestBed.configureTestingModule({
      providers: [
        provideRouter([]),
        provideHttpClient(withInterceptors([clienteInterceptor])),
        provideHttpClientTesting(),
      ],
    });
    http = TestBed.inject(HttpTestingController);
    sesion = TestBed.inject(SesionClienteService);
    seleccion = TestBed.inject(SeleccionesService);
  });
  afterEach(() => {
    http.verify();
    sessionStorage.clear();
  });
  function entrar(id: number) {
    sesion.guardar({
      cliente: {
        id,
        nombres: 'Cliente',
        apellidos: String(id),
        correo: `${id}@example.com`,
        telefono: null,
        estado: 'activo',
      },
      token: `token-${id}`,
      expires_at: new Date(Date.now() + 3600000).toISOString(),
    });
    seleccion.sincronizarCuenta();
  }
  function agregar() {
    seleccion.guardarProducto('carrito', 5, 2).subscribe();
    http.expectOne(`${API_BASE}/catalogo/5`).flush({ data: producto });
  }
  it('importa el carrito visitante a la cuenta una sola vez', () => {
    agregar();
    entrar(1);
    expect(seleccion.datos().carrito[0].cantidad).toBe(2);
    expect(sessionStorage.getItem(CLAVE_SELECCIONES)).toBeNull();
    expect(sessionStorage.getItem(CLAVE_SELECCIONES + '.cliente.1')).not.toBeNull();
    seleccion.sincronizarCuenta();
    expect(seleccion.datos().carrito).toHaveLength(1);
  });
  it('el cliente B no hereda el carrito de A y A lo recupera', () => {
    entrar(1);
    agregar();
    entrar(2);
    expect(seleccion.datos().carrito).toHaveLength(0);
    entrar(1);
    expect(seleccion.datos().carrito[0].cantidad).toBe(2);
  });
  it('cerrar sesión oculta las selecciones de la cuenta', () => {
    entrar(1);
    agregar();
    sesion.limpiar();
    seleccion.sincronizarCuenta();
    expect(seleccion.datos().carrito).toHaveLength(0);
  });
  it('una respuesta tardía no agrega un producto a otra cuenta', () => {
    entrar(1);
    let fallo = '';
    seleccion.guardarProducto('carrito', 5, 1).subscribe({ error: (e) => (fallo = e.message) });
    entrar(2);
    http.expectOne(`${API_BASE}/catalogo/5`).flush({ data: producto });
    expect(fallo).toContain('cuenta cambió');
    expect(seleccion.datos().carrito).toHaveLength(0);
  });
  it('el pedido envía partidas y referencia con token, sin propietario ni precios', () => {
    entrar(1);
    const items = [
      { producto_id: 5, cantidad: 2 },
      { producto_id: 6, cantidad: 1 },
    ];
    TestBed.inject(PedidosService).crearSeleccion(items, 'Prueba', 'referencia').subscribe();
    const req = http.expectOne(`${API_BASE}/mis-registros`);
    expect(req.request.headers.get('Authorization')).toBe('Bearer token-1');
    expect(req.request.body).toEqual({ items, notas: 'Prueba', clave_operacion: 'referencia' });
    req.flush({ data: { id: 1 } });
  });
  it('el apartado envía fecha y token a su endpoint privado', () => {
    entrar(1);
    const fecha = new Date(Date.now() + 3600000).toISOString();
    TestBed.inject(PedidosService)
      .crearSeleccion([{ producto_id: 5, cantidad: 1 }], '', 'ref', fecha)
      .subscribe();
    const req = http.expectOne(`${API_BASE}/mis-apartados`);
    expect(req.request.headers.get('Authorization')).toBe('Bearer token-1');
    expect(req.request.body.fecha_limite).toBe(fecha);
    req.flush({ data: { id: 1 } });
  });
  it('el guard conserva la ruta de confirmación al enviar al login', () => {
    const result = TestBed.runInInjectionContext(() =>
      clienteGuard(
        {} as ActivatedRouteSnapshot,
        { url: '/confirmar-pedido' } as RouterStateSnapshot,
      ),
    );
    expect(TestBed.inject(Router).serializeUrl(result as any)).toContain(
      'volver=%2Fconfirmar-pedido',
    );
  });
  it('conserva favoritos al importar y al volver a iniciar sesión', () => {
    seleccion.guardarProducto('favoritos', 5).subscribe();
    http.expectOne(`${API_BASE}/catalogo/5`).flush({ data: producto });
    entrar(1);
    sesion.limpiar();
    seleccion.sincronizarCuenta();
    entrar(1);
    expect(seleccion.contieneFavorito(5)).toBe(true);
  });
});
