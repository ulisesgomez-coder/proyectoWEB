import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { provideHttpClient } from '@angular/common/http';
import { App } from './app';
describe('Aplicación pública', () => {
  it('muestra la navegación pública sin formulario de acceso', async () => {
    await TestBed.configureTestingModule({
      imports: [App],
      providers: [provideRouter([]), provideHttpClient()],
    }).compileComponents();
    const fixture = TestBed.createComponent(App);
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('Nuestra comunidad');
    expect(fixture.nativeElement.querySelector('input[type="password"]')).toBeNull();
  });
});
