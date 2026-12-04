<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class ProcessAlertEmails extends Command
{
    protected $signature = 'alerts:process-emails';

    protected $description = 'Process pending alert emails';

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
