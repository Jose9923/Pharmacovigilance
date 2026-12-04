<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('alerts:process-emails')
            ->everyMinute()
            ->withoutOverlapping(5);
    }

    protected function shouldDiscoverCommands(): bool
    {
        // Carga los comandos de Console/Commands y los definidos en routes/console.php.
        return true;
    }
}
