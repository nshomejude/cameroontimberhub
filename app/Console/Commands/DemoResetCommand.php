<?php

namespace App\Console\Commands;

use App\Services\DemoStateReset;
use Illuminate\Console\Command;

class DemoResetCommand extends Command
{
    protected $signature = 'demo:reset';

    protected $description = 'Reset locale, fleet and notification preferences of the demo persona accounts only.';

    public function handle(DemoStateReset $reset): int
    {
        $this->info('Reset '.$reset->resetAll().' demo account(s).');

        return self::SUCCESS;
    }
}
