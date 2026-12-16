<?php

use App\Http\Controllers\Api\ExternalApiMonitoringController;
use App\Http\Controllers\Api\ExternalFileStorageController;
use Illuminate\Support\Facades\Route;

Route::middleware(['external.api.key'])
    ->withoutMiddleware(['throttle:api'])
    ->group(function () {
        Route::get('/monitoring/ping', [ExternalApiMonitoringController::class, 'ping'])
            ->name('api.external.monitoring.ping');
        Route::get('/monitoring/endpoints', [ExternalApiMonitoringController::class, 'endpoints'])
            ->name('api.external.monitoring.endpoints');

        Route::middleware(['external.api.grant'])->prefix('file-storage')->group(function () {
            Route::get('/', [ExternalFileStorageController::class, 'index'])
                ->name('api.external.file-storage.index');
            Route::post('/', [ExternalFileStorageController::class, 'store'])
                ->name('api.external.file-storage.store');
            Route::post('/folders', [ExternalFileStorageController::class, 'storeFolder'])
                ->name('api.external.file-storage.folders.store');
            Route::get('/{uuid}/download', [ExternalFileStorageController::class, 'download'])
                ->whereUuid('uuid')
                ->name('api.external.file-storage.download');
            Route::get('/{uuid}', [ExternalFileStorageController::class, 'show'])
                ->whereUuid('uuid')
                ->name('api.external.file-storage.show');
            Route::put('/{uuid}', [ExternalFileStorageController::class, 'update'])
                ->whereUuid('uuid')
                ->name('api.external.file-storage.update');
            Route::delete('/{uuid}', [ExternalFileStorageController::class, 'destroy'])
                ->whereUuid('uuid')
                ->name('api.external.file-storage.destroy');
        });
    });
