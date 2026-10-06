<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Account\ExportAccountData;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * `GET /api/v1/auth/me/export` — the caller's own personal data as JSON in the
 * standard `{data}` envelope. See Actions\Account\ExportAccountData.
 */
class AccountExportController extends Controller
{
    public function __invoke(Request $request, ExportAccountData $export): JsonResponse
    {
        return response()->json(['data' => $export($request->user())])
            ->header('Content-Disposition', 'attachment; filename="cth-account-export.json"')
            ->header('Cache-Control', 'no-store, private');
    }
}