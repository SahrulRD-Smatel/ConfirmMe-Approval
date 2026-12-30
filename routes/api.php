<?php

use App\Http\Controllers\Api\V1\IntegrationController;
use App\Http\Controllers\DbWatchController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Enterprise Integration API Routes (v1)
|--------------------------------------------------------------------------
|
| Server-to-server bridge between ConfirmMe (Laravel 12) and the
| Finance Core & HR Core/HRIS Modular Monolith (.NET 11).
| Protected by Bearer service token, HMAC-SHA256 signature, and
| anti-replay X-Timestamp validation.
|
*/

Route::prefix('v1/integrations')
    ->middleware(['integration.hmac'])
    ->name('api.v1.integrations.')
    ->group(function (): void {
        Route::get('/ping', [IntegrationController::class, 'ping'])->name('ping');
        Route::post('/finance/payment-status', [IntegrationController::class, 'paymentStatus'])->name('finance.payment-status');
        Route::post('/hris/employee-sync', [IntegrationController::class, 'employeeSync'])->name('hris.employee-sync');
    });

/*
|--------------------------------------------------------------------------
| Internal Read-Only DB Integrity Monitor (v1)
|--------------------------------------------------------------------------
|
| Protected by X-Watch-Token (config: services.db_watch.token) and optional
| IP allowlist. Returns 404 when unset, mismatched, or blocked.
|
*/
Route::get('/v1/internal/db-watch', DbWatchController::class)
    ->middleware('throttle:10,1')
    ->name('api.v1.internal.db-watch');
