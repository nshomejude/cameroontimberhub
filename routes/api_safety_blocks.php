<?php

use App\Http\Controllers\Api\V1\UserBlockController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| User blocking (included from routes/api.php inside the auth:sanctum v1 group)
|--------------------------------------------------------------------------
*/

Route::get('me/blocks', [UserBlockController::class, 'index'])->name('me.blocks.index');
Route::post('users/{id}/block', [UserBlockController::class, 'store'])
    ->whereNumber('id')->middleware('throttle:api-user-block')->name('users.block.store');
Route::delete('users/{id}/block', [UserBlockController::class, 'destroy'])
    ->whereNumber('id')->middleware('throttle:api-user-block')->name('users.block.destroy');
