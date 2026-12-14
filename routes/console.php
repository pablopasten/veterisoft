<?php
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
Artisan::command('veterisoft:status', function(){ $this->info('Veterisoft · PHP '.PHP_VERSION); });
Schedule::command('queue:work --stop-when-empty --max-time=45 --tries=3')->everyMinute()->withoutOverlapping();
