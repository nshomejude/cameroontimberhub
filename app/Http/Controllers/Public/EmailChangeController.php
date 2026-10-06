<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\Auth\EmailChangedNotification;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Confirms a pending email change from the signed link mailed to the NEW
 * address. Web route (the link opens in a browser, not the app); the
 * signature + sha1(pending_email) hash are the only credentials, so no
 * session is needed.
 */
class EmailChangeController extends Controller
{
    public static function keepTokenKey(int|string $userId): string
    {
        return 'email-change-keep-token:'.$userId;
    }

    public function confirm(int $id, string $hash): Response|View
    {
        $user = User::find($id);
        $pending = $user?->pending_email;

        if ($user === null || $pending === null || ! hash_equals(sha1($pending), $hash)) {
            return response()->view('auth.email-change-result', ['ok' => false, 'email' => null], 410);
        }

        // Re-check at confirm time: someone may have registered it since.
        $taken = User::whereRaw('lower(email) = ?', [$pending])->whereKeyNot($user->getKey())->exists();
        if ($taken) {
            $user->forceFill(['pending_email' => null])->save();

            return response()->view('auth.email-change-result', ['ok' => false, 'email' => null], 410);
        }

        if (\App\Support\DemoPersonas::isDemoUser($user)) {
            $user->forceFill(['pending_email' => null])->save();

            return response()->view('auth.email-change-result', ['ok' => false, 'email' => null], 403);
        }

        $old = $user->email;

        DB::transaction(function () use ($user, $pending): void {
            $user->forceFill([
                'email' => $pending,
                'email_verified_at' => now(),
                'pending_email' => null,
            ])->save();

            // The link opens in a browser, so the app session is identified by
            // the token id remembered when the change was requested; every
            // OTHER token is revoked for safety.
            $keep = Cache::pull(self::keepTokenKey($user->getKey()));
            $user->tokens()->when($keep !== null, fn ($q) => $q->whereKeyNot($keep))->delete();
        });

        Notification::route('mail', $old)->notify(new EmailChangedNotification($pending));

        return view('auth.email-change-result', ['ok' => true, 'email' => $pending]);
    }
}
