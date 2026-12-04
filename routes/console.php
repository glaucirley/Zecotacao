<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Models\ParametroSistema;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

use Illuminate\Support\Facades\Schema;

// Dynamic automatic synchronization scheduling with Sankhya
try {
    if (Schema::hasTable('parametros_sistema')) {
        $autoSync = ParametroSistema::getVal('SANKHYA_SYNC_AUTO', false);

        if ($autoSync) {
            $interval = ParametroSistema::getVal('SANKHYA_SYNC_INTERVALO', 'DIARIO');
            
            // Command schedule configuration
            $scheduleEvent = Schedule::command('sankhya:sync');

            if ($interval === 'HORARIO') {
                $scheduleEvent->hourly();
            } elseif ($interval === 'CADA_6_HORAS') {
                $scheduleEvent->everySixHours();
            } elseif ($interval === 'CADA_12_HORAS') {
                $scheduleEvent->everyTwelveHours();
            } else {
                // Default: Daily at 02:00 AM
                $scheduleEvent->dailyAt('02:00');
            }
        }
    }
} catch (\Throwable $e) {
    // Silently continue if database is not reachable during build/cache
}

// Automatic quotation validity check every 15 minutes
Schedule::command('cotacoes:expirar')->everyFifteenMinutes();

// Automatic seller portfolio sync from Sankhya
Schedule::command('sankhya:sync-vendedores')->dailyAt('04:00');

// Partner pre-registration expiration & SLA alerts
Schedule::command('precadastros:expirar')->hourly();
Schedule::command('precadastros:alertar-sla')->dailyAt('08:30');
