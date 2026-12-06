import { TestBed } from '@angular/core/testing';
import { provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideRouter } from '@angular/router';
import { MiCuentaPage } from './mi-cuenta';
import { clienteInterceptor } from '../auth/cliente.interceptor';
import { API_BASE } from '../config/api.config';
import { CLAVE_SESION_CLIENTE, SesionClienteService } from '../services/sesion-cliente.service';

describe('Edición del perfil del cliente', () => {
  const cliente = {
    id: 7,
    nombres: 'Cliente',
    apellidos: 'Prueba',
    correo: 'cliente@example.com',
    telefono: '3312345678',
    estado: 'activo',
  };
  let http: HttpTestingController;
  let sesion: SesionClienteService;
  beforeEach(() => {
    sessionStorage.removeItem(CLAVE_SESION_CLIENTE);
    TestBed.configureTestingModule({
      imports: [MiCuentaPage],
      providers: [
        provideRouter([]),
        provideHttpClient(withInterceptors([clienteInterceptor])),
        provideHttpClientTesting(),
      ],
    });
    http = TestBed.inject(HttpTestingController);
    sesion = TestBed.inject(SesionClienteService);
    sesion.guardar({
      cliente,
      token: 'token-ficticio',
      expires_at: new Date(Date.now() + 60000).toISOString(),
    });
  });
  afterEach(() => {
    http.verify();
    sessionStorage.removeItem(CLAVE_SESION_CLIENTE);
  });
  function pagina() {
    const fixture = TestBed.createComponent(MiCuentaPage);
    http.expectOne(`${API_BASE}/perfil`).flush({ success: true, data: { cliente } });
    fixture.detectChanges();
    return fixture;
  }
  it('consulta el perfil y permite abrir el formulario con los datos existentes', () => {
    const fixture = pagina();
    fixture.componentInstance.editar();
    fixture.detectChanges();
    expect(fixture.componentInstance.datos.correo).toBe(cliente.correo);
    expect(fixture.nativeElement.querySelector('#perfil-nombres')).not.toBeNull();
  });
  it('envía PATCH con Bearer, campos permitidos y actualiza perfil y sesión', () => {
    const fixture = pagina();
    const page = fixture.componentInstance;
    page.editar();
    page.datos.nombres = '  Carlos  ';
    page.datos.telefono = '';
    page.guardar(true);
    const req = http.expectOne(`${API_BASE}/perfil`);
    expect(req.request.method).toBe('PATCH');
    expect(req.request.headers.get('Authorization')).toBe('Bearer token-ficticio');
    expect(req.request.body).toEqual({
      nombres: 'Carlos',
      apellidos: 'Prueba',
      correo: cliente.correo,
      telefono: null,
    });
    req.flush({
      success: true,
      data: { cliente: { ...cliente, nombres: 'Carlos', telefono: null } },
    });
    fixture.detectChanges();
    expect(page.cliente()?.nombres).toBe('Carlos');
    expect(sesion.sesion()?.cliente.nombres).toBe('Carlos');
    expect(sesion.token()).toBe('token-ficticio');
    expect(fixture.nativeElement.textContent).toContain('Perfil actualizado correctamente');
  });
  it('conserva lo escrito y la sesión cuando el correo ya está ocupado', () => {
    const fixture = pagina();
    const page = fixture.componentInstance;
    page.editar();
    page.datos.correo = 'ocupado@example.com';
    page.guardar(true);
    http
      .expectOne(`${API_BASE}/perfil`)
      .flush(
        { errors: { correo: ['Ese correo ya pertenece a otra cuenta.'] } },
        { status: 422, statusText: 'Unprocessable Entity' },
      );
    fixture.detectChanges();
    expect(page.editando()).toBe(true);
    expect(page.datos.correo).toBe('ocupado@example.com');
    expect(fixture.nativeElement.textContent).toContain('Ese correo ya pertenece a otra cuenta');
    expect(sesion.sesion()?.cliente.correo).toBe(cliente.correo);
  });
  it('cancelar descarta la edición sin enviar una actualización', () => {
    const fixture = pagina();
    const page = fixture.componentInstance;
    page.editar();
    page.datos.nombres = 'Cambio';
    page.cancelar();
    page.editar();
    expect(page.datos.nombres).toBe(cliente.nombres);
    http.expectNone((r) => r.method === 'PATCH');
  });
  it('rechaza nombres vacíos sin enviar datos al servidor', () => {
    const fixture = pagina();
    const page = fixture.componentInstance;
    page.editar();
    page.datos.nombres = '  ';
    page.guardar(true);
    expect(page.errorGuardar()).toContain('Revisa');
    http.expectNone((r) => r.method === 'PATCH');
  });
  it('no restaura una sesión cerrada al recibir una respuesta tardía', () => {
    const fixture = pagina();
    const page = fixture.componentInstance;
    page.editar();
    page.guardar(true);
    const req = http.expectOne(`${API_BASE}/perfil`);
    sesion.limpiar();
    req.flush({ success: true, data: { cliente } });
    expect(sesion.token()).toBeNull();
  });
});
