<?php

namespace App\Console\Commands;

use App\Models\Task;
use App\Services\DealTasks;
use Illuminate\Console\Command;

/**
 * Nightly run of every deal's handling tasks (App\Services\DealTasks, business
 * owner 2026-12-02): opens what's due and closes what isn't — send contract,
 * collection, send materials — for deals the live hooks missed, then renews
 * collection tasks weekly (FR-4.36): an open collection task older than 7 days
 * is closed and a fresh one opened, never mutated in place. Internal only: no
 * email to the customer (FR-4.37). A past deal (is_past_deal) gets no tasks.
 */
class ProcessCollectionTasks extends Command
{
    public const TASK_TYPE = DealTasks::COLLECTION;

    protected $signature = 'collections:process';

    protected $description = "Open/close every deal's handling tasks (contract, collection, materials) and renew collection tasks weekly";

    public function handle(): int
    {
        DealTasks::syncAll();

        Task::where('task_type', self::TASK_TYPE)
            ->where('status', Task::STATUS_OPEN)
            ->where('created_at', '<=', now()->subDays(7))
            // Postponed: its week starts on the date it was put off to.
            ->where(fn ($q) => $q->whereNull('snoozed_until')->orWhereDate('snoozed_until', '<=', today()->subDays(7)))
            ->with('deal')
            ->get()
            ->filter(fn (Task $task) => $task->deal !== null)
            ->each(function (Task $task) {
                $task->markDone();
                DealTasks::open($task->deal, self::TASK_TYPE);
            });

        return self::SUCCESS;
    }
}
