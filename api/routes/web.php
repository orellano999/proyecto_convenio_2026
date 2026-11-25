<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $path = storage_path('app/frontend/index.html');
    abort_unless(is_file($path), 503, 'Compilá el frontend con npm --prefix ../frontend run build desde api/.');

    return response()->file($path, ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-cache']);
});
