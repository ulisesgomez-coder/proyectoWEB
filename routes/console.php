<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('apartados:expirar', function () {
    app(\App\Services\ExpirarApartados::class)->ejecutar();
    $this->info('Apartados vencidos procesados.');
});
\Illuminate\Support\Facades\Schedule::command('apartados:expirar')->everyMinute()->withoutOverlapping();
