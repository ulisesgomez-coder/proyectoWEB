import { GoogleBoton } from '../components/google-boton';
import { Component, DestroyRef, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { AuthClienteService, mensajeAutenticacion } from '../services/auth-cliente.service';

@Component({
  selector: 'app-login',
  imports: [FormsModule, RouterLink, GoogleBoton],
  template: `
    <section class="cuenta-form">
      <p class="etiqueta">TU ESPACIO EN HUERTICUT</p>
      <h1>Iniciar sesión</h1>
      <p>Accede con tu cuenta de cliente.</p>
      <app-google-boton />
      @if (aviso) {
        <p
          class="estado"
          role="status"
        >
          {{ aviso }}
        </p>
      }
      @if (error()) {
        <p
          class="estado error"
          role="alert"
        >
          {{ error() }}
        </p>
      }
      <form
        #form="ngForm"
        (ngSubmit)="entrar(form.valid === true)"
      >
        <label for="correo-login">Correo electrónico</label>
        <input
          id="correo-login"
          name="correo"
          type="email"
          autocomplete="username"
          [(ngModel)]="correo"
          required
          email
          maxlength="255"
        />
        <label for="password-login">Contraseña</label>
        <input
          id="password-login"
          name="password"
          type="password"
          autocomplete="current-password"
          [(ngModel)]="password"
          required
          maxlength="72"
        />
        <button
          type="submit"
          [disabled]="enviando()"
        >
          {{ enviando() ? 'Iniciando sesión…' : 'Entrar' }}
        </button>
      </form>
      <p>
        ¿Primera visita?
        <a routerLink="/registro">Crea tu cuenta</a>
      </p>
      <a routerLink="/catalogo">Continuar viendo el catálogo</a>
    </section>
  `,
})
export class LoginPage {
  private api = inject(AuthClienteService);
  private router = inject(Router);
  private route = inject(ActivatedRoute);
  private destroy = inject(DestroyRef);
  correo = '';
  password = '';
  enviando = signal(false);
  error = signal('');
  private motivo = this.route.snapshot.queryParamMap.get('motivo');
  aviso = this.route.snapshot.queryParamMap.has('registro')
    ? 'Cuenta creada correctamente. Ya puedes iniciar sesión.'
    : this.motivo === 'permiso'
      ? 'No tienes permiso para acceder a esa información. Inicia sesión nuevamente.'
      : this.motivo === 'sesion'
        ? 'Inicia sesión para acceder. Tu sesión puede haber terminado.'
        : this.motivo === 'google'
          ? 'No se pudo iniciar con Google. Si el correo ya está registrado, utiliza tu contraseña; no se vinculan cuentas automáticamente.'
          : '';
  entrar(valido: boolean) {
    if (this.enviando()) return;
    this.error.set('');
    if (!valido) {
      this.error.set('Escribe un correo válido y tu contraseña.');
      return;
    }
    this.enviando.set(true);
    this.api
      .login(this.correo.trim().toLowerCase(), this.password)
      .pipe(takeUntilDestroyed(this.destroy))
      .subscribe({
        next: () => {
          this.password = '';
          this.enviando.set(false);
          const volver = this.route.snapshot.queryParamMap.get('volver');
          const destino =
            volver &&
            /^\/(confirmar-pedido|confirmar-apartado|mis-pedidos|mis-apartados|mis-pagos|pagar|panel|mi-cuenta)(\/|$)/.test(
              volver,
            )
              ? volver
              : '/panel';
          void this.router.navigateByUrl(destino, { replaceUrl: true });
        },
        error: (e) => {
          this.error.set(mensajeAutenticacion(e));
          this.enviando.set(false);
        },
      });
  }
}
