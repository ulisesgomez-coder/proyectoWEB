import { Component, DestroyRef, inject, input, signal } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { timeout } from 'rxjs';
import { API_BASE, INTEGRACIONES } from '../config/api.config';
import { Cliente, SesionClienteService } from '../services/sesion-cliente.service';
import { mensajeAutenticacion } from '../services/auth-cliente.service';

@Component({
  selector: 'app-avatar',
  template: `
    @if (nuevaUrl() || url()) {
      <img
        [src]="nuevaUrl() || url()"
        alt="Avatar del cliente"
        width="120"
        height="120"
        (error)="imagenError()"
      />
    }
    @if (habilitado) {
      <label for="avatar-cloud">Cambiar avatar (JPG, PNG o WebP, máximo 4 MB)</label>
      <input
        id="avatar-cloud"
        type="file"
        accept="image/jpeg,image/png,image/webp"
        (change)="subir($event)"
        [disabled]="enviando()"
      />
      <p role="status">{{ mensaje() }}</p>
    }
  `,
})
export class AvatarComponent {
  url = input<string | null>(null);
  nuevaUrl = signal('');
  enviando = signal(false);
  mensaje = signal('');
  habilitado = INTEGRACIONES.cloudinaryEnabled === true;
  private http = inject(HttpClient);
  private sesion = inject(SesionClienteService);
  private destroy = inject(DestroyRef);
  imagenError() {
    this.mensaje.set('No se pudo cargar la imagen.');
  }
  subir(evento: Event) {
    const campo = evento.target as HTMLInputElement;
    const archivo = campo.files?.[0];
    if (!archivo || this.enviando()) return;
    if (
      archivo.size > 4 * 1024 * 1024 ||
      !['image/jpeg', 'image/png', 'image/webp'].includes(archivo.type)
    ) {
      this.mensaje.set('Selecciona una imagen JPG, PNG o WebP de hasta 4 MB.');
      return;
    }
    const token = this.sesion.token();
    const datos = new FormData();
    datos.append('imagen', archivo);
    this.enviando.set(true);
    this.mensaje.set('Subiendo imagen…');
    this.http
      .post<{ data: { cliente: Cliente } }>(`${API_BASE}/perfil/avatar`, datos)
      .pipe(timeout(45000), takeUntilDestroyed(this.destroy))
      .subscribe({
        next: (r) => {
          this.enviando.set(false);
          if (token !== this.sesion.token()) return;
          this.sesion.actualizarCliente(r.data.cliente, token);
          this.nuevaUrl.set(r.data.cliente.avatar_url ?? '');
          this.mensaje.set('Avatar guardado en Cloudinary.');
          campo.value = '';
        },
        error: (e) => {
          this.enviando.set(false);
          this.mensaje.set(mensajeAutenticacion(e));
          campo.value = '';
        },
      });
  }
}
