import { Component, DestroyRef, inject, signal } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Router, RouterLink } from '@angular/router';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { timeout } from 'rxjs';
import { API_BASE } from '../config/api.config';
import { SesionCliente, SesionClienteService } from '../services/sesion-cliente.service';

@Component({
  selector: 'app-oauth-retorno',
  imports: [RouterLink],
  template: `
    <section class="cuenta-form">
      <h1>Inicio de sesión con Google</h1>
      <p role="status">{{ mensaje() }}</p>
      <a routerLink="/login">Volver al inicio de sesión</a>
    </section>
  `,
})
export class OauthRetornoPage {
  mensaje = signal('Verificando tu cuenta…');
  constructor() {
    const http = inject(HttpClient);
    const sesion = inject(SesionClienteService);
    const router = inject(Router);
    const codigo = new URLSearchParams(location.hash.slice(1)).get('codigo');
    const verifier = sessionStorage.getItem('huerticut.oauth.verifier');
    sessionStorage.removeItem('huerticut.oauth.verifier');
    history.replaceState(null, '', location.pathname);
    if (!codigo || !verifier) {
      this.mensaje.set('El inicio de sesión expiró. Inténtalo nuevamente.');
      return;
    }
    http
      .post<{ data: SesionCliente }>(`${API_BASE}/oauth/exchange`, { codigo, verifier })
      .pipe(timeout(15000), takeUntilDestroyed(inject(DestroyRef)))
      .subscribe({
        next: (r) => {
          sesion.guardar(r.data);
          void router.navigateByUrl('/panel', { replaceUrl: true });
        },
        error: () =>
          this.mensaje.set('No se pudo verificar la sesión. Vuelve a iniciar con Google.'),
      });
  }
}
