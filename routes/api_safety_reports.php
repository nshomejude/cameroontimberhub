<?php

use App\Http\Controllers\Api\V1\ContentReportController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Safety: content reports (included from routes/api.php inside the
| auth:sanctum v1 group)
|--------------------------------------------------------------------------
*/

Route::get('reports/reasons', [ContentReportController::class, 'reasons'])->name('reports.reasons');
Route::post('reports', [ContentReportController::class, 'store'])
    ->middleware(['throttle:report-hour', 'throttle:report-day'])->name('reports.store');
