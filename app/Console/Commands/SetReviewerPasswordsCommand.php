<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\DemoPersonas;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

/**
 * Interactive-only: the owner types the Google Play reviewer passwords on the
 * server. The password is read with hidden input and is never printed, logged,
 * stored in a file or passed on the command line.
 */
class SetReviewerPasswordsCommand extends Command
{
    protected $signature = 'play:set-reviewer-passwords
        {personas?* : Persona keys, e.g. buyer supplier logistics processor carbon_developer (default: buyer supplier)}
        {--same-password : Use one password for all the personas}';

    protected $description = 'Interactively set the sign-in password of the demo personas used by Play reviewers.';

    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('This command must be run interactively; passwords are never accepted non-interactively.');

            return self::FAILURE;
        }

        $personas = $this->argument('personas') ?: ['buyer', 'supplier'];
        $allowed = DemoPersonas::allowed();

        $users = [];
        foreach ($personas as $key) {
            if (! array_key_exists($key, $allowed)) {
                $this->error("Unknown or non-whitelisted persona: {$key}");

                return self::FAILURE;
            }
            $user = User::query()->where('email', $allowed[$key]['email'])->first();
            if ($user === null) {
                $this->error("The {$key} demo account has not been seeded.");

                return self::FAILURE;
            }
            $users[$key] = $user;
        }

        $shared = null;
        if ($this->option('same-password')) {
            $shared = $this->askPassword('all personas');
            if ($shared === null) {
                return self::FAILURE;
            }
        }

        foreach ($users as $key => $user) {
            $password = $shared ?? $this->askPassword($key);
            if ($password === null) {
                return self::FAILURE;
            }

            $attrs = [
                'password' => Hash::make($password),
                'two_factor_secret' => null,
                'two_factor_confirmed_at' => null,
                'two_factor_recovery_codes' => null,
            ];
            if ($user->email_verified_at === null) {
                $attrs['email_verified_at'] = now();
            }
            $user->forceFill($attrs)->save();

            activity()->performedOn($user)->withProperties(['persona' => $key])->log('reviewer_password_set');

            $this->line("Password set for {$user->email}");
        }

        return self::SUCCESS;
    }

    private function askPassword(string $label): ?string
    {
        $password = (string) $this->secret("Password for {$label}");

        if (trim($password) === '' || mb_strlen($password) < 12) {
            $this->error('The password must be at least 12 characters and not blank.');

            return null;
        }

        if ($password !== (string) $this->secret("Confirm password for {$label}")) {
            $this->error('The passwords do not match.');

            return null;
        }

        return $password;
    }
}
