import { AvatarComponent } from '../components/avatar';
import { Component, DestroyRef, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import {
  AuthClienteService,
  DatosPerfil,
  mensajeAutenticacion,
} from '../services/auth-cliente.service';
import { Cliente } from '../services/sesion-cliente.service';

@Component({
  selector: 'app-mi-cuenta',
  imports: [RouterLink, FormsModule, AvatarComponent],
  template: `
    <section class="intro">
      <p class="etiqueta">ÁREA DEL CLIENTE</p>
      <h1>Mi cuenta</h1>
    </section>
    @if (cargando()) {
      <p
        role="status"
        class="estado"
      >
        Consultando tu perfil…
      </p>
    } @else if (errorCarga()) {
      <div
        role="alert"
        class="estado error"
      >
        <p>{{ errorCarga() }}</p>
        <button (click)="cargar()">Reintentar</button>
      </div>
    } @else if (cliente(); as c) {
      <section class="cuenta-form perfil">
        <h2>Hola, {{ c.nombres }}</h2>
        <app-avatar [url]="c.avatar_url ?? null" />
        @if (exito()) {
          <p
            class="estado"
            role="status"
          >
            {{ exito() }}
          </p>
        }
        @if (editando()) {
          <h3>Editar mis datos</h3>
          <p>
            Actualiza tu información de contacto. Si cambias el correo, úsalo en tu próximo inicio
            de sesión.
          </p>
          @if (errorGuardar()) {
            <p
              class="estado error"
              role="alert"
            >
              {{ errorGuardar() }}
            </p>
          }
          <form
            #form="ngForm"
            (ngSubmit)="guardar(form.valid === true)"
          >
            <label for="perfil-nombres">Nombres</label>
            <input
              id="perfil-nombres"
              name="nombres"
              autocomplete="given-name"
              [(ngModel)]="datos.nombres"
              required
              minlength="2"
              maxlength="100"
              [disabled]="guardando()"
            />
            <label for="perfil-apellidos">Apellidos</label>
            <input
              id="perfil-apellidos"
              name="apellidos"
              autocomplete="family-name"
              [(ngModel)]="datos.apellidos"
              required
              minlength="2"
              maxlength="100"
              [disabled]="guardando()"
            />
            <label for="perfil-correo">Correo electrónico</label>
            <input
              id="perfil-correo"
              name="correo"
              type="email"
              autocomplete="email"
              [(ngModel)]="datos.correo"
              required
              email
              maxlength="255"
              [disabled]="guardando()"
            />
            <label for="perfil-telefono">Teléfono (opcional)</label>
            <input
              id="perfil-telefono"
              name="telefono"
              type="tel"
              autocomplete="tel"
              [(ngModel)]="datos.telefono"
              maxlength="25"
              [disabled]="guardando()"
            />
            <button
              type="submit"
              [disabled]="guardando()"
            >
              {{ guardando() ? 'Guardando…' : 'Guardar cambios' }}
            </button>
            <button
              type="button"
              (click)="cancelar()"
              [disabled]="guardando()"
            >
              Cancelar
            </button>
          </form>
        } @else {
          <dl>
            <dt>Nombre</dt>
            <dd>{{ c.nombres }} {{ c.apellidos }}</dd>
            <dt>Correo</dt>
            <dd>{{ c.correo }}</dd>
            <dt>Teléfono</dt>
            <dd>{{ c.telefono || 'Sin registrar' }}</dd>
          </dl>
          <p><button (click)="editar()">Editar mis datos</button></p>
        }
        <a routerLink="/catalogo">Explorar productos</a>
      </section>
    }
  `,
})
export class MiCuentaPage {
  private api = inject(AuthClienteService);
  private destroy = inject(DestroyRef);
  cliente = signal<Cliente | null>(null);
  cargando = signal(false);
  errorCarga = signal('');
  editando = signal(false);
  guardando = signal(false);
  errorGuardar = signal('');
  exito = signal('');
  datos: DatosPerfil = { nombres: '', apellidos: '', correo: '', telefono: '' };
  constructor() {
    this.cargar();
  }
  cargar() {
    this.cargando.set(true);
    this.errorCarga.set('');
    this.api
      .perfil()
      .pipe(takeUntilDestroyed(this.destroy))
      .subscribe({
        next: (c) => {
          this.cliente.set(c);
          this.cargando.set(false);
        },
        error: (e) => {
          this.errorCarga.set(mensajeAutenticacion(e));
          this.cargando.set(false);
        },
      });
  }
  editar() {
    const c = this.cliente();
    if (!c) return;
    this.datos = {
      nombres: c.nombres,
      apellidos: c.apellidos,
      correo: c.correo,
      telefono: c.telefono ?? '',
    };
    this.exito.set('');
    this.errorGuardar.set('');
    this.editando.set(true);
  }
  cancelar() {
    if (!this.guardando()) {
      this.editando.set(false);
      this.errorGuardar.set('');
    }
  }
  guardar(valido: boolean) {
    if (this.guardando()) return;
    this.errorGuardar.set('');
    this.exito.set('');
    if (!valido || this.datos.nombres.trim().length < 2 || this.datos.apellidos.trim().length < 2) {
      this.errorGuardar.set('Revisa el nombre, los apellidos y el correo electrónico.');
      return;
    }
    this.guardando.set(true);
    this.api
      .actualizarPerfil(this.datos)
      .pipe(takeUntilDestroyed(this.destroy))
      .subscribe({
        next: (c) => {
          this.cliente.set(c);
          this.guardando.set(false);
          this.editando.set(false);
          this.exito.set('Perfil actualizado correctamente.');
        },
        error: (e) => {
          this.guardando.set(false);
          this.errorGuardar.set(mensajeAutenticacion(e));
        },
      });
  }
}
