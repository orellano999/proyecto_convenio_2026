<?php

use App\Http\Controllers\Api\AgreementController;
use App\Http\Controllers\Api\AgreementMutationController;
use App\Http\Controllers\Api\AgreementWorkspaceController;
use App\Http\Controllers\Api\AlertController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\MutationConflictController;
use App\Http\Controllers\Api\UserController;
use App\Http\Middleware\EnsureActiveUser;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes - Sistema de Gestión de Convenios UNLPam
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->group(function () {
    // Autenticación pública
    Route::post('/auth/login', [AuthController::class, 'login']);

    // Rutas protegidas
    Route::middleware(['auth:sanctum', EnsureActiveUser::class])->group(function () {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/alerts', [AlertController::class, 'index']);
        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::get('/catalogs', [AgreementWorkspaceController::class, 'catalogs']);
        Route::get('/agreements/{agreement}/workflow', [AgreementWorkspaceController::class, 'workflow']);
        Route::post('/agreements/{agreement}/parties', [AgreementWorkspaceController::class, 'storeParty']);
        Route::post('/agreements/{agreement}/representatives', [AgreementWorkspaceController::class, 'storeRepresentative']);
        Route::get('/agreements/{agreement}/people', [AgreementWorkspaceController::class, 'people']);
        Route::get('/agreements/{agreement}/candidates', [AgreementWorkspaceController::class, 'candidates']);
        Route::get('/agreements/{agreement}/observations', [AgreementWorkspaceController::class, 'observations']);
        Route::post('/agreements/{agreement}/observations', [AgreementWorkspaceController::class, 'storeObservation']);
        Route::post('/agreements/{agreement}/observations/{observation}/resolve', [AgreementWorkspaceController::class, 'resolveObservation']);

        // CRUD estándar de convenios (index, store, show, update, destroy)
        Route::apiResource('agreements', AgreementController::class)->only(['index', 'store', 'show']);
        Route::get('/agreements/export/csv', [AgreementController::class, 'exportCsv']);
        Route::patch('/agreements/{agreement}', [AgreementMutationController::class, 'update']);
        Route::put('/agreements/{agreement}', [AgreementMutationController::class, 'update']);

        // Endpoints específicos / acciones de negocio
        Route::patch('/agreements/{agreement}/status', [AgreementMutationController::class, 'updateStatus']);
        Route::post('/agreements/{agreement}/people', [AgreementMutationController::class, 'storeParticipation']);
        Route::post('/agreements/{agreement}/links', [AgreementMutationController::class, 'storeLink']);
        Route::get('/agreements/{agreement}/links', [AgreementMutationController::class, 'links']);
        Route::get('/agreements/{agreement}/documents', [DocumentController::class, 'index']);
        Route::post('/agreements/{agreement}/documents', [DocumentController::class, 'store']);
        Route::patch('/agreements/{agreement}/documents/{document}/review', [DocumentController::class, 'review']);
        Route::get('/agreements/{agreement}/documents/{document}/download', [DocumentController::class, 'download']);
        Route::get('/agreements/{agreement}/conflicts', [MutationConflictController::class, 'index']);
        Route::get('/agreements/{agreement}/conflicts/{conflict}', [MutationConflictController::class, 'show']);
        Route::post('/agreements/{agreement}/conflicts/{conflict}/resolve', [MutationConflictController::class, 'resolve']);
        Route::get('/agreements/{agreement}/conflicts/{conflict}/file', [MutationConflictController::class, 'file']);
    });
});
