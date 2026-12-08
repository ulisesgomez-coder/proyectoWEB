import { RecaptchaComponent } from '../components/recaptcha';
import { Component, DestroyRef, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { AuthClienteService, mensajeAutenticacion } from '../services/auth-cliente.service';

@Component({
  selector: 'app-registro',
  imports: [FormsModule, RouterLink, RecaptchaComponent],
  template: `
    <section class="cuenta-form">
      <p class="etiqueta">FORMA PARTE DE LA COMUNIDAD</p>
      <h1>Crea tu cuenta</h1>
      <p>Regístrate como cliente de HuertiCUT.</p>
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
        (ngSubmit)="registrar(form.valid === true)"
      >
        <label for="nombres">Nombres</label>
        <input
          id="nombres"
          name="nombres"
          autocomplete="given-name"
          [(ngModel)]="datos.nombres"
          required
          minlength="2"
          maxlength="100"
        />
        <label for="apellidos">Apellidos</label>
        <input
          id="apellidos"
          name="apellidos"
          autocomplete="family-name"
          [(ngModel)]="datos.apellidos"
          required
          minlength="2"
          maxlength="100"
        />
        <label for="correo">Correo electrónico</label>
        <input
          id="correo"
          name="correo"
          type="email"
          autocomplete="email"
          [(ngModel)]="datos.correo"
          required
          email
          maxlength="255"
        />
        <label for="telefono">Teléfono (opcional)</label>
        <input
          id="telefono"
          name="telefono"
          type="tel"
          autocomplete="tel"
          [(ngModel)]="datos.telefono"
          maxlength="25"
        />
        <label for="password">Contraseña</label>
        <input
          id="password"
          name="password"
          type="password"
          autocomplete="new-password"
          [(ngModel)]="datos.password"
          required
          minlength="8"
          maxlength="72"
          aria-describedby="ayuda-password"
        />
        <small id="ayuda-password">Utiliza al menos 8 caracteres, con letras y números.</small>
        <label for="confirmacion">Confirmar contraseña</label>
        <input
          id="confirmacion"
          name="confirmacion"
          type="password"
          autocomplete="new-password"
          [(ngModel)]="datos.password_confirmation"
          required
          maxlength="72"
        />
        <app-recaptcha (token)="recaptchaToken = $event" />
        <button
          type="submit"
          [disabled]="enviando()"
        >
          {{ enviando() ? 'Creando cuenta…' : 'Crear cuenta' }}
        </button>
      </form>
      <p>
        ¿Ya tienes cuenta?
        <a routerLink="/login">Inicia sesión</a>
      </p>
    </section>
  `,
})
export class RegistroPage {
  recaptchaToken = '';
  private api = inject(AuthClienteService);
  private router = inject(Router);
  private destroy = inject(DestroyRef);
  datos = {
    nombres: '',
    apellidos: '',
    correo: '',
    telefono: '',
    password: '',
    password_confirmation: '',
  };
  error = signal('');
  enviando = signal(false);
  registrar(valido: boolean) {
    if (this.enviando()) return;
    this.error.set('');
    if (!valido) {
      this.error.set('Revisa los campos obligatorios y el formato del correo.');
      return;
    }
    if (this.datos.password !== this.datos.password_confirmation) {
      this.error.set('Las contraseñas no coinciden.');
      return;
    }
    if (!/[a-zA-Z]/.test(this.datos.password) || !/[0-9]/.test(this.datos.password)) {
      this.error.set('La contraseña debe contener letras y números.');
      return;
    }
    this.enviando.set(true);
    this.api
      .registrar({
        ...this.datos,
        recaptcha_token: this.recaptchaToken,
        nombres: this.datos.nombres.trim(),
        apellidos: this.datos.apellidos.trim(),
        correo: this.datos.correo.trim().toLowerCase(),
      })
      .pipe(takeUntilDestroyed(this.destroy))
      .subscribe({
        next: () => {
          this.datos.password = '';
          this.datos.password_confirmation = '';
          this.enviando.set(false);
          void this.router.navigate(['/login'], {
            queryParams: { registro: 'ok' },
            replaceUrl: true,
          });
        },
        error: (e) => {
          this.error.set(mensajeAutenticacion(e));
          this.enviando.set(false);
        },
      });
  }
}
