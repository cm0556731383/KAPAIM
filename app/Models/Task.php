<?php

namespace App\Models;

use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Personal reminder, on a lead (FR-1.12) or a customer; shown on the home
 * screen until completed. `customer_id`/`deal_id` exist now per docs/erd.md
 * for future stages to use later. Cancelling a task is a logical delete
 * (deleted_at) — never a real one — same convention as Contact (build-plan 04).
 *
 * Build-plan 08: `deal_id` starts being used here — a collection task
 * (task_type = 'collection') is just a plain Task row scoped to a deal, no
 * separate entity — see App\Console\Commands\ProcessCollectionTasks.
 *
 * Build-plan 19 (FR-8.22): restore() below reverses that logical delete —
 * see ⚡lead-detail.blade.php / ⚡customer-detail.blade.php's "פריטים
 * שהוסרו לאחרונה" panel, the only caller.
 */
#[Fillable([
    'user_id', 'lead_id', 'customer_id', 'deal_id', 'task_type', 'status',
    'title', 'description', 'due_at', 'snoozed_until', 'handled_at', 'completed_at', 'reminder_sent_at',
])]
class Task extends Model
{
    use HasFactory, SoftDeletes {
        SoftDeletes::restore as private restoreSoftDelete;
    }

    public const STATUS_OPEN = 'open';

    public const STATUS_DONE = 'done';

    public function isDone(): bool
    {
        return $this->status === self::STATUS_DONE;
    }

    /** open → done. Idempotent: a task already done keeps its completed_at. */
    public function markDone(): void
    {
        if (! $this->isDone()) {
            $this->update(['status' => self::STATUS_DONE, 'completed_at' => now()]);
        }
    }

    protected static function booted(): void
    {
        // A date set by editing the task replaces an earlier postponement.
        static::updating(function (Task $task) {
            if ($task->isDirty('due_at') && ! $task->isDirty('snoozed_until')) {
                $task->snoozed_until = null;
            }
        });
    }

    /** "טופל" by a user: done, and the system doesn't open it again while its reason stands (DealTasks, LinkSmoveContacts). */
    public function markHandled(): void
    {
        $this->markDone();
        $this->update(['handled_at' => now()]);
    }

    /** Put off to $date: off the lists until then, with a new morning email that day (App\Services\TaskPostponer). */
    public function postponeTo(Carbon $date): void
    {
        $this->update(['due_at' => $date, 'snoozed_until' => $date]
            + ($date->isAfter(today()) ? ['reminder_sent_at' => null] : []));
    }

    /** Not put off past today. */
    public function scopeNotSnoozed(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('snoozed_until')->orWhereDate('snoozed_until', '<=', today()));
    }

    protected function casts(): array
    {
        return [
            'due_at' => 'datetime',
            'snoozed_until' => 'date',
            'handled_at' => 'datetime',
            'completed_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
        ];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    /**
     * FR-8.22: reverses a logical delete (cancelTask() in
     * ⚡lead-detail.blade.php) and logs the restoration.
     */
    public function restore(ActivityLogger $activityLogger): bool
    {
        $result = $this->restoreSoftDelete();

        $activityLogger->log('task.restored', "שוחזרה משימה \"{$this->title}\"", [
            'lead_id' => $this->lead_id, 'customer_id' => $this->customer_id,
            'deal_id' => $this->deal_id, 'task_id' => $this->id,
        ]);

        return $result;
    }
}
