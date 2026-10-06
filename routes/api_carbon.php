<?php

use App\Http\Controllers\Api\V1\CarbonProjectController;
use App\Http\Controllers\Api\V1\PublicCarbonProjectController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Carbon project API (included from routes/api.php inside the v1 group)
|--------------------------------------------------------------------------
|
| Company side: exporter CarbonProjectResource counterpart. Public side:
| /carbon-projects directory and the /carbon/verify/{publicId} registry check.
*/

// Company (carbon developer) endpoints.
Route::middleware(['auth:sanctum', 'api.supplier'])->prefix('company/carbon-projects')->name('company.carbon-projects.')->group(function (): void {
    Route::get('/', [CarbonProjectController::class, 'index'])->name('index');
    Route::post('/', [CarbonProjectController::class, 'store'])
        ->middleware('throttle:api-product-write')->name('store');
    Route::get('{id}', [CarbonProjectController::class, 'show'])->whereNumber('id')->name('show');
    Route::patch('{id}', [CarbonProjectController::class, 'update'])
        ->whereNumber('id')->middleware('throttle:api-decision')->name('update');
    Route::delete('{id}', [CarbonProjectController::class, 'destroy'])
        ->whereNumber('id')->middleware('throttle:api-decision')->name('destroy');
    Route::post('{id}/submit', [CarbonProjectController::class, 'submit'])
        ->whereNumber('id')->middleware('throttle:api-decision')->name('submit');
});

// Public endpoints.
Route::get('carbon-projects', [PublicCarbonProjectController::class, 'index'])->name('carbon-projects.index');
Route::get('carbon-projects/{publicId}', [PublicCarbonProjectController::class, 'show'])->name('carbon-projects.show');
Route::get('carbon/verify/{publicId}', [PublicCarbonProjectController::class, 'verify'])
    ->middleware('throttle:carbon-verify')->name('carbon.verify');
