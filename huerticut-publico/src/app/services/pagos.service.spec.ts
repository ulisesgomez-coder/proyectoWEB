import { TestBed } from '@angular/core/testing';
import { provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideRouter } from '@angular/router';
import { clienteInterceptor } from '../auth/cliente.interceptor';
import { SesionClienteService } from './sesion-cliente.service';
import { PagosService } from './pagos.service';
import { API_BASE } from '../config/api.config';

describe('Pagos privados', () => {
  let http: HttpTestingController;
  let api: PagosService;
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
    api = TestBed.inject(PagosService);
    TestBed.inject(SesionClienteService).guardar({
      cliente: {
        id: 1,
        nombres: 'Cliente',
        apellidos: 'A',
        correo: 'a@example.com',
        telefono: null,
        estado: 'activo',
      },
      token: 'token-prueba',
      expires_at: new Date(Date.now() + 3600000).toISOString(),
    });
  });
  afterEach(() => {
    http.verify();
    sessionStorage.clear();
  });
  it('envía token y clave de intento sin enviar monto ni propietario', () => {
    api.pagar(4, 'tarjeta', 'aprobacion', 'clave').subscribe();
    const r = http.expectOne(`${API_BASE}/pagos`);
    expect(r.request.headers.get('Authorization')).toBe('Bearer token-prueba');
    expect(r.request.body).toEqual({
      orden_id: 4,
      metodo: 'tarjeta',
      instrumento_prueba: 'aprobacion',
      clave_operacion: 'clave',
    });
    r.flush({ data: {} });
  });
  it('consulta el monto en la API con autenticación', () => {
    api.operacion('4').subscribe();
    const r = http.expectOne(`${API_BASE}/operaciones/4/pago`);
    expect(r.request.headers.get('Authorization')).toBe('Bearer token-prueba');
    r.flush({ data: {} });
  });
  it('reconcilia el mismo pago sin crear otro intento', () => {
    api.confirmar(8).subscribe();
    const r = http.expectOne(`${API_BASE}/pagos/8/confirmar`);
    expect(r.request.method).toBe('POST');
    expect(r.request.body).toEqual({});
    r.flush({ data: {} });
  });
  it('pagina el historial privado', () => {
    api.listar(2).subscribe();
    const r = http.expectOne(`${API_BASE}/pagos?page=2`);
    expect(r.request.headers.get('Authorization')).toBe('Bearer token-prueba');
    r.flush({
      data: { registros: [], paginacion: { pagina_actual: 2, ultima_pagina: 2, total: 11 } },
    });
  });
});
