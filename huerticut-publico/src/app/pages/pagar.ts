import { HttpClient } from '@angular/common/http';
import { API_BASE, INTEGRACIONES } from '../config/api.config';
import { timeout } from 'rxjs';
import { Component, DestroyRef, inject, signal } from '@angular/core';
import { CurrencyPipe, DatePipe } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { catchError, of, switchMap } from 'rxjs';
import { PagosService, Pago, ConsultaPago, errorPago } from '../services/pagos.service';
import { SesionClienteService } from '../services/sesion-cliente.service';
@Component({
  selector: 'app-pagar',
  imports: [CurrencyPipe, DatePipe, FormsModule, RouterLink],
  templateUrl: './pagar.html',
})
export class PagarPage {
  stripe = INTEGRACIONES.stripeEnabled === true;
  private http = inject(HttpClient);
  abrirStripe() {
    const orden = this.datos()?.operacion;
    if (
      !orden ||
      this.enviando() ||
      !this.acepto ||
      !['pendiente', 'procesando_pago'].includes(orden.estado)
    )
      return;
    const token = this.sesion.token();
    if (!token) return;
    this.enviando.set(true);
    this.error.set('');
    this.http
      .post<{ data: { url: string | null; pago: Pago } }>(`${API_BASE}/stripe/checkout`, {
        orden_id: orden.id,
        clave_operacion: this.clave,
      })
      .pipe(timeout(45000), takeUntilDestroyed(this.destroy))
      .subscribe({
        next: (r) => {
          if (token !== this.sesion.token() || orden.id !== this.datos()?.operacion.id) return;
          this.enviando.set(false);
          this.pago.set(r.data.pago);
          this.datos.update((d) =>
            d
              ? {
                  ...d,
                  operacion: { ...d.operacion, estado: r.data.pago.estado_operacion },
                  ultimo_pago: r.data.pago,
                }
              : d,
          );
          if (r.data.pago.estado === 'rechazado') {
            this.clave = crypto.randomUUID();
            this.acepto = false;
          }
          if (r.data.url && new URL(r.data.url).origin === 'https://checkout.stripe.com')
            location.assign(r.data.url);
        },
        error: (e) => {
          this.enviando.set(false);
          this.error.set(errorPago(e));
        },
      });
  }

  private api = inject(PagosService);
  private route = inject(ActivatedRoute);
  private destroy = inject(DestroyRef);
  private sesion = inject(SesionClienteService);
  datos = signal<ConsultaPago | null>(null);
  pago = signal<Pago | null>(null);
  error = signal('');
  cargando = signal(true);
  enviando = signal(false);
  metodo = 'tarjeta';
  instrumento = 'aprobacion';
  acepto = false;
  private clave = crypto.randomUUID();
  private solicitud: { id: number; metodo: string; instrumento: string } | null = null;
  readonly bloqueado = signal(false);
  constructor() {
    this.route.paramMap
      .pipe(
        switchMap((params) => {
          this.datos.set(null);
          this.pago.set(null);
          this.error.set('');
          this.cargando.set(true);
          this.enviando.set(false);
          this.solicitud = null;
          this.clave = crypto.randomUUID();
          this.bloqueado.set(false);
          this.acepto = false;
          return this.api.operacion(params.get('id') ?? '').pipe(
            catchError((e) => {
              this.error.set(errorPago(e));
              return of(null);
            }),
          );
        }),
        takeUntilDestroyed(this.destroy),
      )
      .subscribe((d) => {
        this.datos.set(d);
        this.pago.set(d?.ultimo_pago ?? null);
        this.cargando.set(false);
      });
  }
  actualizar() {
    if (this.enviando()) return;
    this.cargando.set(true);
    this.error.set('');
    this.api
      .operacion(this.route.snapshot.paramMap.get('id') ?? '')
      .pipe(takeUntilDestroyed(this.destroy))
      .subscribe({
        next: (d) => {
          this.datos.set(d);
          this.pago.set(d.ultimo_pago);
          this.cargando.set(false);
        },
        error: (e) => {
          this.error.set(errorPago(e));
          this.cargando.set(false);
        },
      });
  }
  pagar() {
    const orden = this.datos()?.operacion;
    if (
      !orden ||
      orden.estado !== 'pendiente' ||
      !this.acepto ||
      this.enviando() ||
      !this.sesion.token()
    )
      return;
    if (!this.solicitud)
      this.solicitud = { id: orden.id, metodo: this.metodo, instrumento: this.instrumento };
    const s = this.solicitud;
    this.ejecutar(this.api.pagar(s.id, s.metodo, s.instrumento, this.clave));
  }
  consultar() {
    const p = this.pago();
    if (!p || p.estado !== 'procesando' || this.enviando()) return;
    this.ejecutar(this.api.confirmar(p.id));
  }
  private ejecutar(peticion: ReturnType<PagosService['confirmar']>) {
    const token = this.sesion.token();
    const operacionId = this.datos()?.operacion.id;
    this.enviando.set(true);
    this.bloqueado.set(true);
    this.error.set('');
    peticion.pipe(takeUntilDestroyed(this.destroy)).subscribe({
      next: (p) => {
        if (token !== this.sesion.token() || operacionId !== this.datos()?.operacion.id) return;
        this.enviando.set(false);
        this.pago.set(p);
        this.datos.update((d) =>
          d
            ? { ...d, operacion: { ...d.operacion, estado: p.estado_operacion }, ultimo_pago: p }
            : d,
        );
        if (p.estado === 'rechazado') {
          this.solicitud = null;
          this.clave = crypto.randomUUID();
          this.bloqueado.set(false);
          this.acepto = false;
        }
      },
      error: (e) => {
        if (token !== this.sesion.token() || operacionId !== this.datos()?.operacion.id) return;
        this.enviando.set(false);
        this.error.set(errorPago(e));
        if (e.status === 422) {
          this.solicitud = null;
          this.bloqueado.set(false);
        }
      },
    });
  }
}
