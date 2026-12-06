import {
  AfterViewInit,
  Component,
  ElementRef,
  OnDestroy,
  output,
  signal,
  viewChild,
} from '@angular/core';
import { INTEGRACIONES } from '../config/api.config';

interface CaptchaApi {
  render(elemento: HTMLElement, opciones: object): number;
  reset(id: number): void;
}
declare global {
  interface Window {
    grecaptcha?: CaptchaApi;
    huerticutCaptchaListo?: () => void;
  }
}
let carga: Promise<void> | undefined;
function cargar(): Promise<void> {
  if (window.grecaptcha?.render) return Promise.resolve();
  if (!carga)
    carga = new Promise<void>((resolve, reject) => {
      window.huerticutCaptchaListo = resolve;
      const script = document.createElement('script');
      script.src =
        'https://www.google.com/recaptcha/api.js?onload=huerticutCaptchaListo&render=explicit&hl=es';
      script.async = true;
      script.onerror = () => {
        carga = undefined;
        reject(new Error('reCAPTCHA no disponible'));
      };
      document.head.appendChild(script);
    });
  return carga;
}
@Component({
  selector: 'app-recaptcha',
  template: `
    @if (habilitado) {
      <div #contenedor></div>
      <button
        type="button"
        (click)="reiniciar()"
      >
        Reiniciar verificación
      </button>
      @if (error()) {
        <p role="alert">{{ error() }}</p>
      }
    }
  `,
})
export class RecaptchaComponent implements AfterViewInit, OnDestroy {
  habilitado = !!INTEGRACIONES.recaptchaSiteKey;
  token = output<string>();
  error = signal('');
  contenedor = viewChild<ElementRef<HTMLElement>>('contenedor');
  private id?: number;
  private destruido = false;
  async ngAfterViewInit() {
    if (!this.habilitado) return;
    try {
      await cargar();
      if (this.destruido) return;
      this.id = window.grecaptcha!.render(this.contenedor()!.nativeElement, {
        sitekey: INTEGRACIONES.recaptchaSiteKey,
        callback: (valor: string) => this.token.emit(valor),
        'expired-callback': () => this.token.emit(''),
        'error-callback': () => {
          this.token.emit('');
          this.error.set('No se pudo verificar reCAPTCHA.');
        },
      });
    } catch {
      this.error.set('No se pudo cargar reCAPTCHA. Revisa tu conexión y recarga la página.');
    }
  }
  reiniciar() {
    if (this.id !== undefined) window.grecaptcha?.reset(this.id);
    this.token.emit('');
  }
  ngOnDestroy() {
    this.destruido = true;
  }
}
