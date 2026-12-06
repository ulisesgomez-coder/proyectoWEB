import { Routes } from '@angular/router';
import { clienteGuard } from './auth/cliente.guard';
export const routes: Routes = [
  {
    path: 'oauth/retorno',
    loadComponent: () => import('./pages/oauth-retorno').then((m) => m.OauthRetornoPage),
  },
  {
    path: 'pagar/:id',
    canActivate: [clienteGuard],
    loadComponent: () => import('./pages/pagar').then((m) => m.PagarPage),
  },
  {
    path: 'mis-pagos',
    canActivate: [clienteGuard],
    loadComponent: () => import('./pages/mis-pagos').then((m) => m.MisPagosPage),
  },
  {
    path: 'panel',
    canActivate: [clienteGuard],
    loadComponent: () => import('./pages/panel').then((m) => m.PanelPage),
  },
  {
    path: 'confirmar-pedido',
    canActivate: [clienteGuard],
    loadComponent: () =>
      import('./pages/confirmar-operacion').then((m) => m.ConfirmarOperacionPage),
  },
  {
    path: 'confirmar-apartado',
    canActivate: [clienteGuard],
    data: { apartado: true },
    loadComponent: () =>
      import('./pages/confirmar-operacion').then((m) => m.ConfirmarOperacionPage),
  },
  {
    path: 'mis-apartados',
    canActivate: [clienteGuard],
    loadComponent: () => import('./pages/mis-apartados').then((m) => m.MisApartadosPage),
  },
  { path: '', pathMatch: 'full', redirectTo: 'catalogo' },
  { path: 'catalogo', loadComponent: () => import('./pages/catalogo').then((m) => m.CatalogoPage) },
  {
    path: 'catalogo/:id',
    loadComponent: () => import('./pages/detalle').then((m) => m.DetallePage),
  },
  {
    path: 'comunidad',
    loadComponent: () => import('./pages/comunidad').then((m) => m.ComunidadPage),
  },
  { path: 'registro', loadComponent: () => import('./pages/registro').then((m) => m.RegistroPage) },
  { path: 'login', loadComponent: () => import('./pages/login').then((m) => m.LoginPage) },
  {
    path: 'mi-cuenta',
    canActivate: [clienteGuard],
    loadComponent: () => import('./pages/mi-cuenta').then((m) => m.MiCuentaPage),
  },
  {
    path: 'mis-pedidos',
    canActivate: [clienteGuard],
    loadComponent: () => import('./pages/mis-pedidos').then((m) => m.MisPedidosPage),
  },
  {
    path: 'mis-pedidos/nuevo/:id',
    canActivate: [clienteGuard],
    loadComponent: () => import('./pages/nuevo-pedido').then((m) => m.NuevoPedidoPage),
  },
  {
    path: 'mis-pedidos/:id',
    canActivate: [clienteGuard],
    loadComponent: () => import('./pages/pedido-detalle').then((m) => m.PedidoDetallePage),
  },
  {
    path: 'carrito',
    data: { tipo: 'carrito' },
    loadComponent: () => import('./pages/selecciones').then((m) => m.SeleccionesPage),
  },
  {
    path: 'favoritos',
    data: { tipo: 'favoritos' },
    loadComponent: () => import('./pages/selecciones').then((m) => m.SeleccionesPage),
  },
  {
    path: 'apartados',
    data: { tipo: 'apartados' },
    loadComponent: () => import('./pages/selecciones').then((m) => m.SeleccionesPage),
  },
  {
    path: '**',
    loadComponent: () => import('./pages/no-encontrado').then((m) => m.NoEncontradoPage),
  },
];
