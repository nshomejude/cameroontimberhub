<?php

use App\Http\Controllers\Api\V1\CompanyGalleryController;
use App\Http\Controllers\Api\V1\SupplierCarrierAssignmentController;
use App\Http\Controllers\Api\V1\SupplierDisputeController;
use App\Http\Controllers\Api\V1\SupplierMilestoneController;
use App\Http\Controllers\Api\V1\SupplierProductDocumentController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Seller/carrier parity routes for the Expo mobile app
|--------------------------------------------------------------------------
|
| Required from routes/api.php INSIDE the `auth:sanctum` + `api.supplier`
| group (so the `/api/v1` prefix and middleware apply). Kept in its own file
| to avoid merge conflicts with other additions to api.php.
|
*/

// BC9 — company gallery (one image at a time).
Route::get('company/gallery', [CompanyGalleryController::class, 'index'])->name('company.gallery.index');
Route::post('company/gallery', [CompanyGalleryController::class, 'store'])
    ->middleware('throttle:api-upload')->name('company.gallery.store');
Route::delete('company/gallery/{gallery}', [CompanyGalleryController::class, 'destroy'])
    ->whereNumber('gallery')->middleware('throttle:api-decision')->name('company.gallery.destroy');

Route::prefix('supplier')->name('supplier.')->group(function (): void {
    // BC5 — booked carrier assigns its own vehicle + driver.
    Route::patch('shipments/{shipment}/carrier-assignment', [SupplierCarrierAssignmentController::class, 'update'])
        ->whereNumber('shipment')->middleware('throttle:api-decision')->name('shipments.carrier-assignment');

    // BC6 — Trade Assurance milestones, seller side.
    Route::get('orders/{reference}/milestones', [SupplierMilestoneController::class, 'index'])
        ->name('orders.milestones.index');
    Route::post('orders/{reference}/milestones/{milestone}/start', [SupplierMilestoneController::class, 'start'])
        ->whereNumber('milestone')->middleware('throttle:api-decision')->name('orders.milestones.start');

    // BC7 — disputes, seller side.
    Route::get('orders/{reference}/disputes', [SupplierDisputeController::class, 'index'])
        ->name('orders.disputes.index');
    Route::get('orders/{reference}/disputes/{dispute}', [SupplierDisputeController::class, 'show'])
        ->whereNumber('dispute')->name('orders.disputes.show');
    Route::post('orders/{reference}/disputes/{dispute}/messages', [SupplierDisputeController::class, 'message'])
        ->whereNumber('dispute')->middleware('throttle:api-decision')->name('orders.disputes.messages.store');
    Route::post('orders/{reference}/disputes/{dispute}/evidence', [SupplierDisputeController::class, 'evidence'])
        ->whereNumber('dispute')->middleware('throttle:order-upload')->name('orders.disputes.evidence.store');

    // BC8 — product documents.
    Route::get('products/{product}/documents', [SupplierProductDocumentController::class, 'index'])
        ->whereNumber('product')->name('products.documents.index');
    Route::post('products/{product}/documents', [SupplierProductDocumentController::class, 'store'])
        ->whereNumber('product')->middleware('throttle:api-upload')->name('products.documents.store');
    Route::get('products/{product}/documents/{document}/download', [SupplierProductDocumentController::class, 'download'])
        ->whereNumber(['product', 'document'])->name('products.documents.download');
    Route::delete('products/{product}/documents/{document}', [SupplierProductDocumentController::class, 'destroy'])
        ->whereNumber(['product', 'document'])->middleware('throttle:api-decision')->name('products.documents.destroy');
});
