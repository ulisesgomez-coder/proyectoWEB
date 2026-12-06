import { Component } from '@angular/core';
import { RouterLink } from '@angular/router';
@Component({
  selector: 'app-no-encontrado',
  imports: [RouterLink],
  template:
    '<section class="estado"><h1>Página no encontrada</h1><a routerLink="/catalogo">Volver al catálogo</a></section>',
})
export class NoEncontradoPage {}
