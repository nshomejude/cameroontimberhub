<?php

use App\Http\Controllers\Api\V1\Staff\StaffCompanyController;
use App\Http\Controllers\Api\V1\Staff\StaffContentReportController;
use App\Http\Controllers\Api\V1\Staff\StaffDashboardController;
use App\Http\Controllers\Api\V1\Staff\StaffDocumentController;
use App\Http\Controllers\Api\V1\Staff\StaffModerationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Staff admin API (mobile app)
|--------------------------------------------------------------------------
|
| Included from routes/api.php INSIDE the `v1` prefix group (so it inherits
| AssignRequestId, throttle:api-key and RecordApiKeyUsage). Everything here
| sits behind auth:sanctum + api.staff (403 `staff_only` for non-staff) +
| api.staff.2fa (403 `two_factor_enrollment_required`), then a per-action
| permission check in the controller (403 `permission_denied`). Mutations
| share the `api-decision` throttle with the other staff write endpoints.
| Documented in docs/api/MOBILE_APP_INTEGRATION.md ("Staff admin").
*/

Route::middleware(['auth:sanctum', 'api.staff', 'api.staff.2fa'])->prefix('staff')->name('staff.')->group(function (): void {

    Route::get('dashboard', StaffDashboardController::class)->name('dashboard');

    /* ------------------------------------------------------- companies */
    Route::prefix('companies')->name('companies.')->group(function (): void {
        Route::get('/', [StaffCompanyController::class, 'index'])->name('index');
        Route::get('{id}', [StaffCompanyController::class, 'show'])->whereNumber('id')->name('show');

        Route::middleware('throttle:api-decision')->whereNumber('id')->group(function (): void {
            Route::post('{id}/approve', [StaffCompanyController::class, 'approve'])->name('approve');
            Route::post('{id}/reject', [StaffCompanyController::class, 'reject'])->name('reject');
            Route::post('{id}/return-to-draft', [StaffCompanyController::class, 'returnToDraft'])->name('return-to-draft');
            Route::post('{id}/suspend', [StaffCompanyController::class, 'suspend'])->name('suspend');
            Route::post('{id}/reinstate', [StaffCompanyController::class, 'reinstate'])->name('reinstate');
        });
    });

    /* ------------------------------------------------------- documents */
    Route::prefix('documents')->name('documents.')->group(function (): void {
        Route::get('/', [StaffDocumentController::class, 'index'])->name('index');
        Route::get('{id}/download', [StaffDocumentController::class, 'download'])->whereNumber('id')->name('download');

        Route::middleware('throttle:api-decision')->whereNumber('id')->group(function (): void {
            Route::post('{id}/approve', [StaffDocumentController::class, 'approve'])->name('approve');
            Route::post('{id}/reject', [StaffDocumentController::class, 'reject'])->name('reject');
            Route::post('{id}/needs-correction', [StaffDocumentController::class, 'needsCorrection'])->name('needs-correction');
        });
    });

    /* ------------------------------------------------------ moderation */
    Route::prefix('moderation')->name('moderation.')->group(function (): void {
        // User reports queue (declared before the `{kind}` catch-all).
        Route::prefix('reports')->name('reports.')->group(function (): void {
            Route::get('/', [StaffContentReportController::class, 'index'])->name('index');
            Route::get('{id}', [StaffContentReportController::class, 'show'])->whereNumber('id')->name('show');

            Route::middleware('throttle:api-decision')->whereNumber('id')->group(function (): void {
                Route::post('{id}/dismiss', [StaffContentReportController::class, 'dismiss'])->name('dismiss');
                Route::post('{id}/action', [StaffContentReportController::class, 'action'])->name('action');
            });
        });

        Route::get('{kind}', [StaffModerationController::class, 'index'])
            ->whereIn('kind', ['products', 'inquiries', 'rfqs'])->name('index');

        Route::middleware('throttle:api-decision')->whereNumber('id')->group(function (): void {
            // Inquiries + RFQs (InquiryTriageService / RfqTriageService).
            Route::post('{kind}/{id}/approve', [StaffModerationController::class, 'approve'])
                ->whereIn('kind', ['inquiries', 'rfqs'])->name('approve');
            Route::post('{kind}/{id}/reject', [StaffModerationController::class, 'reject'])
                ->whereIn('kind', ['inquiries', 'rfqs'])->name('reject');
            Route::post('{kind}/{id}/spam', [StaffModerationController::class, 'spam'])
                ->whereIn('kind', ['inquiries', 'rfqs'])->name('spam');

            // Products (publish / unpublish only — the admin has no product reject flow).
            Route::post('products/{id}/publish', [StaffModerationController::class, 'publish'])->name('products.publish');
            Route::post('products/{id}/unpublish', [StaffModerationController::class, 'unpublish'])->name('products.unpublish');
        });
    });
});
