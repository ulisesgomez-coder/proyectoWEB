import { Component, DestroyRef, inject, signal } from '@angular/core';
import { Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { AuthClienteService, mensajeAutenticacion } from './services/auth-cliente.service';
import { SeleccionesService } from './services/selecciones.service';
import { SesionClienteService } from './services/sesion-cliente.service';
@Component({
  selector: 'app-root',
  imports: [RouterLink, RouterLinkActive, RouterOutlet],
  templateUrl: './app.html',
  styleUrl: './app.css',
})
export class App {
  readonly selecciones = inject(SeleccionesService);
  readonly sesion = inject(SesionClienteService);
  private api = inject(AuthClienteService);
  private router = inject(Router);
  private destroy = inject(DestroyRef);
  cerrando = signal(false);
  errorSalida = signal('');
  salir() {
    if (this.cerrando()) return;
    this.errorSalida.set('');
    if (!this.sesion.token()) {
      this.sesion.limpiar();
      void this.router.navigateByUrl('/catalogo', { replaceUrl: true });
      return;
    }
    this.cerrando.set(true);
    this.api
      .logout()
      .pipe(takeUntilDestroyed(this.destroy))
      .subscribe({
        next: () => {
          this.cerrando.set(false);
          void this.router.navigateByUrl('/catalogo', { replaceUrl: true });
        },
        error: (e) => {
          this.cerrando.set(false);
          if (this.sesion.token())
            this.errorSalida.set('No se confirmó el cierre de sesión. ' + mensajeAutenticacion(e));
        },
      });
  }
}
