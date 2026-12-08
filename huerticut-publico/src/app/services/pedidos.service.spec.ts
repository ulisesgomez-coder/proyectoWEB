import { TestBed } from '@angular/core/testing';
import { provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideRouter, Router } from '@angular/router';
import { PedidosService, errorPedido } from './pedidos.service';
import { SesionClienteService, CLAVE_SESION_CLIENTE } from './sesion-cliente.service';
import { clienteInterceptor } from '../auth/cliente.interceptor';
import { API_BASE } from '../config/api.config';
describe('Pedidos del cliente', () => {
  let api: PedidosService;
  let http: HttpTestingController;
  let sesion: SesionClienteService;
  let router: Router;
  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [
        provideRouter([]),
        provideHttpClient(withInterceptors([clienteInterceptor])),
        provideHttpClientTesting(),
      ],
    });
    api = TestBed.inject(PedidosService);
    http = TestBed.inject(HttpTestingController);
    sesion = TestBed.inject(SesionClienteService);
    router = TestBed.inject(Router);
    vi.spyOn(router, 'navigate').mockResolvedValue(true);
    sesion.guardar({
      token: 'token-prueba',
      expires_at: new Date(Date.now() + 60000).toISOString(),
      cliente: {
        id: 3,
        nombres: 'Cliente',
        apellidos: 'A',
        correo: 'a@example.com',
        telefono: null,
        estado: 'activo',
      },
    });
  });
  afterEach(() => {
    http.verify();
    sessionStorage.removeItem(CLAVE_SESION_CLIENTE);
  });
  it('lista pedidos con Bearer y paginación, sin enviar usuario_id', () => {
    api.listar(2).subscribe();
    const req = http.expectOne((r) => r.url === `${API_BASE}/mis-registros`);
    expect(req.request.headers.get('Authorization')).toBe('Bearer token-prueba');
    expect(req.request.params.get('page')).toBe('2');
    expect(req.request.params.has('usuario_id')).toBe(false);
    req.flush({ data: { registros: [] } });
  });
  it('crea enviando producto, cantidad y notas sin precio ni propietario', () => {
    api.crear(5, 2, 'Prueba').subscribe();
    const req = http.expectOne(`${API_BASE}/mis-registros`);
    expect(req.request.method).toBe('POST');
    expect(req.request.body).toEqual({ producto_id: 5, cantidad: 2, notas: 'Prueba' });
    req.flush({ data: { id: 10 } });
  });
  it('un pedido ajeno con 403 cierra sesión y redirige', () => {
    api.detalle('8').subscribe({ error: () => {} });
    http
      .expectOne(`${API_BASE}/mis-registros/8`)
      .flush({}, { status: 403, statusText: 'Forbidden' });
    expect(sesion.token()).toBeNull();
    expect(router.navigate).toHaveBeenCalled();
  });
  it('cancela con PATCH y token', () => {
    api.cancelar(10).subscribe();
    const req = http.expectOne(`${API_BASE}/mis-registros/10/cancelar`);
    expect(req.request.method).toBe('PATCH');
    expect(req.request.headers.get('Authorization')).toBe('Bearer token-prueba');
    req.flush({ data: { id: 10, estado: 'cancelado' } });
  });
  it('un conflicto al cancelar muestra un mensaje y conserva la sesión', () => {
    api
      .cancelar(10)
      .subscribe({ error: (e) => expect(errorPedido(e)).toContain('ya no está pendiente') });
    http
      .expectOne(`${API_BASE}/mis-registros/10/cancelar`)
      .flush({}, { status: 409, statusText: 'Conflict' });
    expect(sesion.token()).not.toBeNull();
  });
});
