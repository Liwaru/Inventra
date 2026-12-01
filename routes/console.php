<?php

use App\Services\BorrowingReminders;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('inventra:reminders', function (BorrowingReminders $reminders) {
    $reminders->run();
    $this->info('Pengingat pengembalian diperbarui.');
})->purpose('Create database notifications for upcoming and overdue returns');

Schedule::command('inventra:reminders')->everyFifteenMinutes()->withoutOverlapping();
