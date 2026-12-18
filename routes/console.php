<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Needs a running scheduler: ValiantShadeScheduler in ecosystem.config.cjs
Schedule::command('characters:find-inactive')
    ->dailyAt('04:00')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping();

// Daily upkeep follows the Player XP Tracker rank counts, like the sheet's COUNTIF (needs the scheduler too)
Schedule::command('treasury:sync-upkeep')
    ->dailyAt('00:05')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping();
