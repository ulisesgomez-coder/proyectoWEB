import { TestBed } from '@angular/core/testing';
import { provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideRouter } from '@angular/router';
import { AvatarComponent } from './avatar';
import { RecaptchaComponent } from './recaptcha';
import { clienteInterceptor } from '../auth/cliente.interceptor';
import { API_BASE } from '../config/api.config';
import { SesionClienteService } from '../services/sesion-cliente.service';

describe('Integraciones privadas', () => {
  let http: HttpTestingController;
  beforeEach(() => {
    sessionStorage.clear();
    TestBed.configureTestingModule({
      imports: [AvatarComponent, RecaptchaComponent],
      providers: [
        provideRouter([]),
        provideHttpClient(withInterceptors([clienteInterceptor])),
        provideHttpClientTesting(),
      ],
    });
    http = TestBed.inject(HttpTestingController);
    TestBed.inject(SesionClienteService).guardar({
      cliente: {
        id: 1,
        nombres: 'A',
        apellidos: 'Prueba',
        correo: 'a@example.com',
        telefono: null,
        estado: 'activo',
      },
      token: 'token-avatar',
      expires_at: new Date(Date.now() + 3600000).toISOString(),
    });
  });
  afterEach(() => {
    http.verify();
    sessionStorage.clear();
  });
  it('envía el avatar a Laravel con token y sin secretos de Cloudinary', () => {
    const f = TestBed.createComponent(AvatarComponent);
    const campo = {
      files: [new File(['png'], 'avatar.png', { type: 'image/png' })],
      value: 'avatar.png',
    };
    f.componentInstance.subir({ target: campo } as unknown as Event);
    const r = http.expectOne(`${API_BASE}/perfil/avatar`);
    expect(r.request.headers.get('Authorization')).toBe('Bearer token-avatar');
    expect([...r.request.body.keys()]).toEqual(['imagen']);
    const cliente = TestBed.inject(SesionClienteService).sesion()?.cliente;
    r.flush({
      data: { cliente: { ...cliente, avatar_url: 'https://res.cloudinary.com/demo/avatar.png' } },
    });
    expect(f.componentInstance.nuevaUrl()).toContain('res.cloudinary.com');
  });
  it('rechaza archivos que no sean imágenes antes de subir', () => {
    const f = TestBed.createComponent(AvatarComponent);
    f.componentInstance.subir({
      target: { files: [new File(['x'], 'archivo.txt', { type: 'text/plain' })] },
    } as unknown as Event);
    http.expectNone(`${API_BASE}/perfil/avatar`);
    expect(f.componentInstance.mensaje()).toContain('JPG');
  });
  it('no carga reCAPTCHA externo sin una clave pública configurada', () => {
    const f = TestBed.createComponent(RecaptchaComponent);
    f.detectChanges();
    expect(f.componentInstance.habilitado).toBe(false);
    expect(f.nativeElement.querySelector('button')).toBeNull();
  });
});
