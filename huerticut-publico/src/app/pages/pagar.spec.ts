import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { provideHttpClientTesting, HttpTestingController } from '@angular/common/http/testing';
import { provideRouter, ActivatedRoute, convertToParamMap } from '@angular/router';
import { of } from 'rxjs';
import { PagarPage } from './pagar';
import { API_BASE } from '../config/api.config';
import { SesionClienteService } from '../services/sesion-cliente.service';

describe('Confirmación de pago', () => {
  let http: HttpTestingController;
  beforeEach(() => {
    sessionStorage.clear();
    const paramMap = convertToParamMap({ id: '4' });
    TestBed.configureTestingModule({
      imports: [PagarPage],
      providers: [
        provideRouter([]),
        provideHttpClient(),
        provideHttpClientTesting(),
        { provide: ActivatedRoute, useValue: { paramMap: of(paramMap), snapshot: { paramMap } } },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    TestBed.inject(SesionClienteService).guardar({
      token: 'token',
      expires_at: new Date(Date.now() + 3600000).toISOString(),
      cliente: {
        id: 1,
        nombres: 'A',
        apellidos: 'Prueba',
        correo: 'a@example.com',
        estado: 'activo',
        telefono: null,
      },
    });
  });
  afterEach(() => {
    http.verify();
    sessionStorage.clear();
  });
  function pagina() {
    const f = TestBed.createComponent(PagarPage);
    http.expectOne(`${API_BASE}/operaciones/4/pago`).flush({
      data: {
        operacion: {
          id: 4,
          folio: 'PED-PRUEBA',
          estado: 'pendiente',
          tipo: 'pedido',
          total: '51.00',
          detalles: [],
        },
        ultimo_pago: null,
        simulado: true,
      },
    });
    f.detectChanges();
    return f;
  }
  it('exige confirmación antes de enviar y bloquea doble clic', () => {
    const f = pagina();
    f.componentInstance.pagar();
    http.expectNone(`${API_BASE}/pagos`);
    f.componentInstance.acepto = true;
    f.componentInstance.pagar();
    f.componentInstance.pagar();
    const r = http.expectOne(`${API_BASE}/pagos`);
    r.flush({
      data: {
        id: 8,
        orden_id: 4,
        estado: 'aprobado',
        estado_operacion: 'pagado',
        serie: 'TXN-PRUEBA',
        mensaje: 'Pago aprobado',
        monto: '51.00',
      },
    });
    f.detectChanges();
    expect(f.componentInstance.datos()?.operacion.estado).toBe('pagado');
    expect(f.nativeElement.textContent).toContain('TXN-PRUEBA');
  });
  it('conserva el mismo intento al perder comunicación', () => {
    const f = pagina();
    f.componentInstance.acepto = true;
    f.componentInstance.pagar();
    const r = http.expectOne(`${API_BASE}/pagos`);
    const body = r.request.body;
    r.error(new ProgressEvent('error'));
    f.componentInstance.metodo = 'transferencia';
    f.componentInstance.pagar();
    const repetido = http.expectOne(`${API_BASE}/pagos`);
    expect(repetido.request.body).toEqual(body);
    repetido.flush({ data: { id: 8, estado: 'procesando', estado_operacion: 'procesando_pago' } });
    f.componentInstance.consultar();
    http
      .expectOne(`${API_BASE}/pagos/8/confirmar`)
      .flush({ data: { id: 8, estado: 'aprobado', estado_operacion: 'pagado' } });
    expect(f.componentInstance.datos()?.operacion.estado).toBe('pagado');
  });
  it('un rechazo permite cambiar instrumento con una clave nueva', () => {
    const f = pagina();
    f.componentInstance.acepto = true;
    f.componentInstance.pagar();
    const r = http.expectOne(`${API_BASE}/pagos`);
    const anterior = r.request.body.clave_operacion;
    r.flush({ data: { id: 8, estado: 'rechazado', estado_operacion: 'pendiente' } });
    expect(f.componentInstance.acepto).toBe(false);
    expect(f.componentInstance.bloqueado()).toBe(false);
    f.componentInstance.acepto = true;
    f.componentInstance.pagar();
    const nuevo = http.expectOne(`${API_BASE}/pagos`);
    expect(nuevo.request.body.clave_operacion).not.toBe(anterior);
    nuevo.flush({ data: { id: 9, estado: 'aprobado', estado_operacion: 'pagado' } });
  });
  it('renueva la clave cuando Stripe confirma que el intento expiró', () => {
    const f = pagina();
    f.componentInstance.stripe = true;
    f.componentInstance.acepto = true;
    f.componentInstance.abrirStripe();
    const primero = http.expectOne(`${API_BASE}/stripe/checkout`);
    const clave = primero.request.body.clave_operacion;
    primero.flush({ data: { url: null, pago: { id: 8, estado: 'rechazado', estado_operacion: 'pendiente' } } });
    expect(f.componentInstance.acepto).toBe(false);
    f.componentInstance.acepto = true;
    f.componentInstance.abrirStripe();
    const segundo = http.expectOne(`${API_BASE}/stripe/checkout`);
    expect(segundo.request.body.clave_operacion).not.toBe(clave);
    segundo.flush({ data: { url: null, pago: { id: 9, estado: 'procesando', estado_operacion: 'procesando_pago' } } });
  });});
