import { TestBed } from '@angular/core/testing';
import { provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideRouter, Router } from '@angular/router';
import { AuthClienteService } from '../services/auth-cliente.service';
import { CatalogoService } from '../services/catalogo.service';
import { CLAVE_SESION_CLIENTE, SesionClienteService } from '../services/sesion-cliente.service';
import { API_BASE } from '../config/api.config';
import { clienteInterceptor } from './cliente.interceptor';
import { clienteGuard } from './cliente.guard';

describe('Autenticación del cliente', () => {
  let api: AuthClienteService;
  let http: HttpTestingController;
  let sesion: SesionClienteService;
  let router: Router;
  const ejemplo = () => ({
    token: 'token-ficticio-prueba',
    expires_at: new Date(Date.now() + 60000).toISOString(),
    cliente: {
      id: 7,
      nombres: 'Cliente',
      apellidos: 'Prueba',
      correo: 'prueba@example.com',
      telefono: null,
      estado: 'activo',
    },
  });
  beforeEach(() => {
    sessionStorage.removeItem(CLAVE_SESION_CLIENTE);
    TestBed.configureTestingModule({
      providers: [
        provideRouter([]),
        provideHttpClient(withInterceptors([clienteInterceptor])),
        provideHttpClientTesting(),
      ],
    });
    api = TestBed.inject(AuthClienteService);
    http = TestBed.inject(HttpTestingController);
    sesion = TestBed.inject(SesionClienteService);
    router = TestBed.inject(Router);
    vi.spyOn(router, 'navigate').mockResolvedValue(true);
  });
  afterEach(() => {
    http.verify();
    sessionStorage.removeItem(CLAVE_SESION_CLIENTE);
  });
  it('registra sin token y sin asignar permisos desde el cliente', () => {
    api
      .registrar({
        nombres: 'Cliente',
        apellidos: 'Prueba',
        correo: 'prueba@example.com',
        telefono: '',
        password: 'Ejemplo123',
        password_confirmation: 'Ejemplo123',
      })
      .subscribe();
    const req = http.expectOne(`${API_BASE}/register`);
    expect(req.request.headers.has('Authorization')).toBe(false);
    expect(req.request.body.rol_id).toBeUndefined();
    req.flush({ success: true, data: { cliente: ejemplo().cliente } });
    expect(sesion.token()).toBeNull();
  });
  it('guarda la sesión al iniciar sin almacenar la contraseña', () => {
    api.login('prueba@example.com', 'Ejemplo123').subscribe();
    const req = http.expectOne(`${API_BASE}/login`);
    expect(req.request.headers.has('Authorization')).toBe(false);
    req.flush({ success: true, data: ejemplo() });
    expect(sesion.token()).toBe('token-ficticio-prueba');
    expect(sessionStorage.getItem(CLAVE_SESION_CLIENTE)).not.toContain('Ejemplo123');
  });
  it('no redirige por una contraseña incorrecta en login', () => {
    api.login('prueba@example.com', 'incorrecta').subscribe({ error: () => {} });
    http.expectOne(`${API_BASE}/login`).flush({}, { status: 401, statusText: 'Unauthorized' });
    expect(router.navigate).not.toHaveBeenCalled();
    expect(sesion.token()).toBeNull();
  });
  it('envía Bearer para consultar el perfil', () => {
    sesion.guardar(ejemplo());
    api.perfil().subscribe();
    const req = http.expectOne(`${API_BASE}/perfil`);
    expect(req.request.headers.get('Authorization')).toBe('Bearer token-ficticio-prueba');
    req.flush({ success: true, data: { cliente: ejemplo().cliente } });
  });
  it('mantiene el catálogo público sin token aun con sesión', () => {
    sesion.guardar(ejemplo());
    TestBed.inject(CatalogoService).getCatalogoPublico().subscribe();
    const req = http.expectOne((r) => r.url === `${API_BASE}/catalogo`);
    expect(req.request.headers.has('Authorization')).toBe(false);
    req.flush({ success: true, data: { registros: [] } });
  });
  for (const status of [401, 403]) {
    it(`limpia la sesión y redirige por ${status} privado`, () => {
      sesion.guardar(ejemplo());
      api.perfil().subscribe({ error: () => {} });
      http.expectOne(`${API_BASE}/perfil`).flush({}, { status, statusText: 'Acceso rechazado' });
      expect(sesion.token()).toBeNull();
      expect(router.navigate).toHaveBeenCalled();
    });
  }
  it('el guard bloquea después de eliminar el almacenamiento', () => {
    sesion.guardar(ejemplo());
    sessionStorage.removeItem(CLAVE_SESION_CLIENTE);
    const result = TestBed.runInInjectionContext(() => clienteGuard({} as never, {} as never));
    expect(String(result)).toContain('/login');
  });
  it('rechaza una sesión vencida', () => {
    sesion.guardar({ ...ejemplo(), expires_at: '2020-01-01T00:00:00Z' });
    expect(sesion.token()).toBeNull();
  });
  it('logout envía el token y limpia tras confirmación del servidor', () => {
    sesion.guardar(ejemplo());
    api.logout().subscribe();
    const req = http.expectOne(`${API_BASE}/logout`);
    expect(req.request.headers.get('Authorization')).toBe('Bearer token-ficticio-prueba');
    expect(sesion.token()).not.toBeNull();
    req.flush({ success: true, data: null });
    expect(sesion.token()).toBeNull();
  });
  it('conserva la sesión si el servidor falla al revocar', () => {
    sesion.guardar(ejemplo());
    api.logout().subscribe({ error: () => {} });
    http.expectOne(`${API_BASE}/logout`).flush({}, { status: 500, statusText: 'Error' });
    expect(sesion.token()).not.toBeNull();
  });
});
