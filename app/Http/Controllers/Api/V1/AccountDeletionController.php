<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Account\DeleteAccount;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * `DELETE /api/v1/auth/me` — in-app account deletion (store requirement).
 * Re-authenticates with the current `password`, then hands off to
 * DeleteAccount (anonymise + revoke every token + detach/archive companies).
 * Kept out of AuthController so the deletion path has one obvious home.
 */
class AccountDeletionController extends Controller
{
    public function destroy(Request $request, DeleteAccount $deleteAccount): Response
    {
        $request->validate([
            'password' => ['required', 'string'],
            'code' => ['nullable', 'string'],
            'recovery_code' => ['nullable', 'string'],
        ]);

        $user = $request->user();

        // Staff/ownership refusals first: a 403/409 must not depend on the password.
        $deleteAccount->assertDeletable($user);

        $deleteAccount->assertReauthenticated($user, $request->input('password'), $request->input('code'), $request->input('recovery_code'));

        $deleteAccount($user);

        return response()->noContent();
    }
}
