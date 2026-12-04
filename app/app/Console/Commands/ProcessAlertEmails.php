<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Comando de Artisan que consume los trabajos de correo pendientes de la cola email-alerts.
 */
class ProcessAlertEmails extends Command
{
    protected $signature = 'alerts:process-emails';

    protected $description = 'Process pending alert emails';

    /**
     * Procesa los trabajos disponibles y termina al vaciar la cola o alcanzar el límite de tiempo.
     *
     * @return int Código de salida del trabajador de Laravel.
     */
    public function handle(): int
    {
        return $this->call('queue:work', [
            'connection' => 'database',
            '--queue' => 'email-alerts',
            '--stop-when-empty' => true,
            '--max-time' => 50,
            '--sleep' => 0,
        ]);
    }
}
