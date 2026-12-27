<?php

namespace App\Services;

use App\Models\Deal;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\MaterialDelivery;
use App\Models\Task;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Puts off any item on the task lists to another date (business owner's
 * request, 2026-12-27): it leaves the lists and comes back on that date, for
 * everyone who sees it. An item is named "task:5" (a Task), "followup:5",
 * "lead:5" (a new lead not
 * handled yet), "receipt:5" (a paid deal waiting for its receipt) or "materials:5" (a
 * delivery awaiting confirmation). handle() marks it "טופל": it never comes
 * back. Used by ⚡postpone-task.
 */
class TaskPostponer
{
    public function __construct(private ActivityLogger $activityLogger) {}

    public function postpone(User $user, string $item, Carbon $date): void
    {
        [$kind, $id] = array_pad(explode(':', $item, 2), 2, null);
        $date = $date->copy()->startOfDay();

        match ($kind) {
            'task' => $this->task($user, Task::where('status', Task::STATUS_OPEN)->findOrFail((int) $id), $date),
            'followup' => $this->followUp($user, FollowUp::with('lead.school')->findOrFail((int) $id), $date),
            'receipt' => $this->item($user, 'payments', $item, $date, 'הפקת קבלה', ['deal_id' => Deal::findOrFail((int) $id)->id]),
            'lead' => $this->item($user, 'leads', $item, $date, 'ליד חדש', ['lead_id' => Lead::findOrFail((int) $id)->id]),
            'materials' => $this->item($user, 'materials', $item, $date, 'אישור קבלת חומרים', ['customer_id' => MaterialDelivery::findOrFail((int) $id)->customer_id]),
            default => abort(404),
        };
    }

    public function handle(User $user, string $item): void
    {
        [$kind, $id] = array_pad(explode(':', $item, 2), 2, null);
        $id = (int) $id;

        switch ($kind) {
            case 'task':
                $task = Task::where('status', Task::STATUS_OPEN)->findOrFail($id);
                $this->authorizeTask($user, $task);
                $task->markHandled();
                $this->logHandled($task->title, $this->related($task));
                break;

            case 'followup':
                $followUp = FollowUp::with('lead.school')->whereNotNull('next_at')->findOrFail($id);
                $this->authorize($user, 'leads');
                $was = $followUp->next_at->format('d/m/Y');
                $followUp->update(['next_at' => null]);
                $this->logHandled($this->followUpTitle($followUp)." ({$was})", ['lead_id' => $followUp->lead_id]);
                break;

            case 'receipt':
                $deal = Deal::findOrFail($id);
                $this->authorize($user, 'payments');
                $this->hideItem($item);
                $this->logHandled('הפקת קבלה', ['deal_id' => $deal->id]);
                break;

            case 'lead':
                $lead = Lead::findOrFail($id);
                $this->authorize($user, 'leads');
                $this->hideItem($item);
                $this->logHandled('ליד חדש', ['lead_id' => $lead->id]);
                break;

            case 'materials':
                $delivery = MaterialDelivery::findOrFail($id);
                $this->authorize($user, 'materials');
                $delivery->markHandled();
                $this->logHandled('אישור קבלת חומרים', ['customer_id' => $delivery->customer_id]);
                break;

            default:
                abort(404);
        }
    }

    private function hideItem(string $item): void
    {
        DB::table('postponed_items')->upsert(
            [['item' => $item, 'snoozed_until' => today()->toDateString(), 'handled_at' => now(), 'created_at' => now(), 'updated_at' => now()]],
            ['item'], ['handled_at', 'updated_at'],
        );
    }

    /** The ids of this kind of item ("receipt" / "materials" / "lead") put off past today, or marked handled. */
    public static function hiddenIds(string $kind): Collection
    {
        return DB::table('postponed_items')
            ->where('item', 'like', $kind.':%')
            ->where(fn ($q) => $q->whereDate('snoozed_until', '>', Carbon::today())->orWhereNotNull('handled_at'))
            ->pluck('item')
            ->map(fn (string $item) => (int) substr($item, strlen($kind) + 1));
    }

    private function task(User $user, Task $task, Carbon $date): void
    {
        $this->authorizeTask($user, $task);
        $task->postponeTo($date);
        $this->log($task->title, $date, $this->related($task));
    }

    private function related(Task $task): array
    {
        return ['task_id' => $task->id, 'lead_id' => $task->lead_id, 'customer_id' => $task->customer_id, 'deal_id' => $task->deal_id];
    }

    private function authorizeTask(User $user, Task $task): void
    {
        // Her own reminder is hers to move, whatever she may edit elsewhere.
        if ($task->task_type !== 'reminder' || (int) $task->user_id !== (int) $user->id) {
            $this->authorize($user, match (true) {
                $task->task_type === DealTasks::COLLECTION => 'payments',
                $task->task_type === DealTasks::SEND_CONTRACT => 'deals',
                $task->task_type === DealTasks::SEND_MATERIALS => 'materials',
                $task->lead_id && ! $task->customer_id => 'leads',
                default => 'customers',
            });
        }
    }

    private function followUpTitle(FollowUp $followUp): string
    {
        return 'Follow Up'.($followUp->lead?->school ? ' — '.$followUp->lead->school->name : '');
    }

    private function followUp(User $user, FollowUp $followUp, Carbon $date): void
    {
        $this->authorize($user, 'leads');
        $followUp->update(['next_at' => $date]);
        $this->log($this->followUpTitle($followUp), $date, ['lead_id' => $followUp->lead_id]);
    }

    private function item(User $user, string $page, string $item, Carbon $date, string $title, array $related): void
    {
        $this->authorize($user, $page);
        DB::table('postponed_items')->upsert(
            [['item' => $item, 'snoozed_until' => $date->toDateString(), 'created_at' => now(), 'updated_at' => now()]],
            ['item'], ['snoozed_until', 'updated_at'],
        );
        $this->log($title, $date, $related);
    }

    private function authorize(User $user, string $page): void
    {
        if (! $user->hasPermission($page, 'edit')) {
            throw new AuthorizationException('אין לך הרשאה לשנות את המשימה הזו.');
        }
    }

    private function logHandled(string $title, array $related): void
    {
        $this->activityLogger->log('task.handled', "המשימה \"{$title}\" סומנה כטופלה", array_filter($related));
    }

    private function log(string $title, Carbon $date, array $related): void
    {
        $this->activityLogger->log('task.postponed', "המשימה \"{$title}\" נדחתה ל-{$date->format('d/m/Y')}", array_filter($related));
    }
}
