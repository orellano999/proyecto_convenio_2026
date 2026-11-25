<?php

use App\Services\DocumentWorkflow;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('sanctum:prune-expired --hours=24')->daily();

Artisan::command('documents:purge-rejected', function () {
    app(DocumentWorkflow::class)->purgeRejectedFiles();
    $this->info('Limpieza de archivos rechazados completada.');
})->purpose('Eliminar archivos rechazados conservando la decisión y auditoría');

Schedule::command('documents:purge-rejected')->hourly();
