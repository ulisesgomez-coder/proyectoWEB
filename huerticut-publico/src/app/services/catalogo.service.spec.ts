import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { CatalogoService, imagenPublica, IMAGEN_RESPALDO, errorPublico } from './catalogo.service';
import { API_BASE } from '../config/api.config';

describe('Catálogo público', () => {
  let api: CatalogoService;
  let http: HttpTestingController;
  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    api = TestBed.inject(CatalogoService);
    http = TestBed.inject(HttpTestingController);
  });
  afterEach(() => http.verify());
  it('pagina y consulta sin Authorization ni credenciales', () => {
    api.getCatalogoPublico(2).subscribe((d) => expect(d.registros).toEqual([]));
    const req = http.expectOne((r) => r.url === `${API_BASE}/catalogo`);
    expect(req.request.params.get('page')).toBe('2');
    expect(req.request.headers.has('Authorization')).toBe(false);
    expect(req.request.withCredentials).toBe(false);
    req.flush({ success: true, data: { registros: [] } });
  });
  it('consulta el detalle elegido sin token', () => {
    api.getDetalleRecurso(14).subscribe((d) => expect(d.id).toBe(14));
    const req = http.expectOne(`${API_BASE}/catalogo/14`);
    expect(req.request.headers.has('Authorization')).toBe(false);
    req.flush({ success: true, data: { id: 14 } });
  });
  it('consulta cifras públicas sin token', () => {
    api.getInformacionSecciones().subscribe((d) => expect(d.productos_disponibles).toBe(3));
    const req = http.expectOne(`${API_BASE}/informacion`);
    expect(req.request.headers.has('Authorization')).toBe(false);
    req.flush({ success: true, data: { productos_disponibles: 3 } });
  });
  it('explica un producto inexistente', () => {
    api
      .getDetalleRecurso(999)
      .subscribe({ error: (e) => expect(errorPublico(e)).toContain('ya no está disponible') });
    http.expectOne(`${API_BASE}/catalogo/999`).flush({}, { status: 404, statusText: 'Not Found' });
  });
  it('explica fallos del servidor', () => {
    api
      .getCatalogoPublico()
      .subscribe({ error: (e) => expect(errorPublico(e)).toContain('servidor') });
    http
      .expectOne((r) => r.url === `${API_BASE}/catalogo`)
      .flush({}, { status: 500, statusText: 'Server Error' });
  });
  it('normaliza imágenes y descarta protocolos ajenos a HTTP', () => {
    expect(imagenPublica('/storage/a.jpg')).toBe('http://127.0.0.1:8000/storage/a.jpg');
    expect(imagenPublica(null)).toBe(IMAGEN_RESPALDO);
    expect(imagenPublica('javascript:alert(1)')).toBe(IMAGEN_RESPALDO);
  });
});
