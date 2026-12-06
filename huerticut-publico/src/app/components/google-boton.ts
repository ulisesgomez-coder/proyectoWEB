import { Component, signal } from '@angular/core';
import { BACKEND_BASE, INTEGRACIONES } from '../config/api.config';

@Component({
  selector: 'app-google-boton',
  template: `
    @if (habilitado) {
      <button
        type="button"
        (click)="entrar()"
        [disabled]="enviando()"
      >
        Continuar con Google
      </button>
      @if (error()) {
        <p role="alert">{{ error() }}</p>
      }
    }
  `,
})
export class GoogleBoton {
  habilitado = INTEGRACIONES.googleEnabled === true;
  enviando = signal(false);
  error = signal('');
  async entrar() {
    if (this.enviando()) return;
    this.enviando.set(true);
    try {
      const verifier = Array.from(crypto.getRandomValues(new Uint8Array(32)), (b) =>
        b.toString(16).padStart(2, '0'),
      ).join('');
      const hash = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(verifier));
      const challenge = Array.from(new Uint8Array(hash), (b) =>
        b.toString(16).padStart(2, '0'),
      ).join('');
      sessionStorage.setItem('huerticut.oauth.verifier', verifier);
      location.assign(`${BACKEND_BASE}/oauth/google?challenge=${challenge}`);
    } catch {
      this.error.set(
        'No fue posible abrir Google. Permite el almacenamiento de sesión y utiliza HTTPS.',
      );
      this.enviando.set(false);
    }
  }
}
