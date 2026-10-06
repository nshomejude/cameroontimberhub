<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Models\User;
use App\Services\DemoStateReset;
use App\Support\DemoPersonas;
use Illuminate\Auth\Events\Login;
use Throwable;

/**
 * Restores a demo persona's data whenever it signs in (web email+password,
 * demo button, API login). Synchronous, persona emails only, and must never
 * fail the login.
 */
class ResetDemoStateOnLogin
{
    public function handle(Login $event): void
    {
        $this->reset($event->user);
    }

    public function reset(mixed $user): void
    {
        if (! $user instanceof User || ! DemoPersonas::isDemoUser($user)) {
            return;
        }

        try {
            app(DemoStateReset::class)->resetUser($user);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
