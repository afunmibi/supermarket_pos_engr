<?php

use App\Reminders\TodoReminders;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/**
 * Ring the to-do reminder bell every morning. Each to-do starts ringing three
 * days before its date, rings again every day, and the date itself is the
 * final alert.
 */
Schedule::call(fn (): int => TodoReminders::dispatchAll())
    ->dailyAt('07:00')
    ->name('todo-reminders')
    ->withoutOverlapping();
