import { TestBed } from '@angular/core/testing';
import { provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideRouter, ActivatedRoute } from '@angular/router';
import { ConfirmarOperacionPage } from './confirmar-operacion';
import { clienteInterceptor } from '../auth/cliente.interceptor';
import { API_BASE } from '../config/api.config';
import { SesionClienteService } from '../services/sesion-cliente.service';
import { SeleccionesService } from '../services/selecciones.service';

describe('Confirmación del carrito', () => {
  let http: HttpTestingController;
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
      imports: [ConfirmarOperacionPage],
      providers: [
        provideRouter([]),
        { provide: ActivatedRoute, useValue: { snapshot: { data: {} } } },
        provideHttpClient(withInterceptors([clienteInterceptor])),
        provideHttpClientTesting(),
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
    seleccion = TestBed.inject(SeleccionesService);
  });
  afterEach(() => {
    http.verify();
    sessionStorage.clear();
  });
  function pagina() {
    seleccion.guardarProducto('carrito', 5, 2).subscribe();
    http.expectOne(`${API_BASE}/catalogo/5`).flush({ data: producto });
    const fixture = TestBed.createComponent(ConfirmarOperacionPage);
    http.expectOne(`${API_BASE}/catalogo/5`).flush({ data: producto });
    fixture.detectChanges();
    return fixture;
  }
  it('muestra la revisión y solo limpia el carrito cuando la API confirma', () => {
    const fixture = pagina();
    expect(fixture.nativeElement.textContent).toContain('Jitomate');
    expect(fixture.componentInstance.total()).toBe(51);
    fixture.componentInstance.acepto = true;
    fixture.componentInstance.confirmar();
    expect(seleccion.datos().carrito).toHaveLength(1);
    const req = http.expectOne(`${API_BASE}/mis-registros`);
    expect(req.request.headers.get('Authorization')).toBe('Bearer token');
    req.flush({ data: { id: 1, folio: 'PED-PRUEBA', estado: 'pendiente', total: '51.00' } });
    fixture.detectChanges();
    expect(seleccion.datos().carrito).toHaveLength(0);
    expect(fixture.nativeElement.textContent).toContain('PED-PRUEBA');
  });
  it('un error de disponibilidad conserva el carrito y muestra el mensaje', () => {
    const fixture = pagina();
    fixture.componentInstance.acepto = true;
    fixture.componentInstance.confirmar();
    http
      .expectOne(`${API_BASE}/mis-registros`)
      .flush(
        { errors: { cantidad: ['Sin existencias suficientes.'] } },
        { status: 422, statusText: 'Unprocessable Entity' },
      );
    fixture.detectChanges();
    expect(seleccion.datos().carrito).toHaveLength(1);
    expect(fixture.nativeElement.textContent).toContain('Sin existencias suficientes.');
  });
  it('no permite enviar una selección vacía', () => {
    const fixture = TestBed.createComponent(ConfirmarOperacionPage);
    fixture.detectChanges();
    fixture.componentInstance.acepto = true;
    fixture.componentInstance.confirmar();
    http.expectNone(`${API_BASE}/mis-registros`);
    expect(fixture.nativeElement.textContent).toContain('vacía');
  });
});
