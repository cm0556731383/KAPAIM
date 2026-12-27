<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Build-plan 08 (FR-4.35-FR-4.37) — collections automation, "the most
// critical business core" per the build plan: creates/renews/closes weekly
// collection tasks for unpaid invoiced deals. See
// App\Console\Commands\ProcessCollectionTasks.
Schedule::command('collections:process')->daily();

// The morning email of each user's reminders for the day — lead reminders
// due today and newly opened collection tasks. Runs after collections:process
// (midnight), so that day's new collection tasks are included. See
// App\Console\Commands\SendTaskReminders.
// Sunday to Thursday only (business owner's request, 2026-12-04).
Schedule::command('tasks:send-reminders')->days([0, 1, 2, 3, 4])->at('08:00');
// A second attempt for any morning email the 08:00 run couldn't send (e.g.
// Smove didn't answer) — only tasks still unsent are picked up.
Schedule::command('tasks:send-reminders --retry')->days([0, 1, 2, 3, 4])->at('08:15');

// Build-plan 10 (FR-5.16/FR-5.17) — logs a (stubbed) reminder for material
// deliveries not opened within the configured window. See
// App\Console\Commands\ProcessMaterialReminders.
Schedule::command('materials:process-reminders')->daily();

// Build-plan 11 (FR-6.7-FR-6.9) — logs an internal reminder (never emails the
// supplier) for expenses still missing an invoice once their expense_date's
// calendar month has fully closed. See App\Console\Commands\ProcessExpenseReminders.
Schedule::command('expenses:process-reminders')->daily();

// A subscription ends once its 10 Hebrew months are over, even if not every
// month was marked supplied. See App\Console\Commands\EndExpiredSubscriptions.
Schedule::command('subscriptions:end-expired')->daily();

// Records payments taken in SUMIT that the app hasn't seen yet (a paid
// payment page whose customer never came back to the return page). SUMIT
// has no payment webhook, so it's polled — twice a day, at the business
// owner's request (each SUMIT API call may be billed). The command reads 3
// days back, so a missed run is caught up. See App\Console\Commands\SyncSumitPayments.
Schedule::command('sumit:sync-payments')->twiceDaily(8, 20)->withoutOverlapping();

// Marks which contacts are on the Smove list (by email) — the "Smove" badge on
// the customer card. Reads the list only, sends nothing. See
// App\Console\Commands\LinkSmoveContacts.
Schedule::command('smove:link-contacts')->dailyAt('03:30')->withoutOverlapping();

// Contacts that couldn't be sent to Smove while it was down are sent once it's
// back. Makes no request when nothing is waiting. See App\Console\Commands\SyncPendingSmove.
Schedule::command('smove:sync-pending')->everyTenMinutes()->withoutOverlapping();

// Uploaded import files are kept only while their check is on screen. One left
// behind (the page was closed before importing) is deleted after a few hours,
// at the business owner's request (2026-12-22): nothing is kept "in memory".
Schedule::call(function () {
    $disk = \Illuminate\Support\Facades\Storage::disk('local');

    foreach ($disk->files('imports') as $file) {
        if ($disk->lastModified($file) < now()->subHours(3)->getTimestamp()) {
            $disk->delete($file);
        }
    }
})->hourly()->name('imports:delete-leftover-files');
