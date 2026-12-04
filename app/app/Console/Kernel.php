<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

/**
 * Registra el horario que usa Artisan para procesar los correos de alerta.
 */
class Kernel extends ConsoleKernel
{
    /**
     * Programa la cola de correo cada minuto y evita ejecuciones programadas simultáneas.
     *
     * @param Schedule $schedule Programador de Artisan.
     *
     * @return void
     */
    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('alerts:process-emails')
            ->everyMinute()
            ->withoutOverlapping(5);
    }

    /**
     * Habilita el registro de Console/Commands y de los comandos definidos en routes/console.php.
     *
     * @return bool
     */
    protected function shouldDiscoverCommands(): bool
    {
        return true;
    }
}
