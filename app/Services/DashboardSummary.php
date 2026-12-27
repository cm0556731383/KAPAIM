<?php

namespace App\Services;

use App\Models\Deal;
use App\Models\Document;
use App\Models\ExternalOperation;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\MaterialDelivery;
use App\Models\Payment;
use App\Models\Program;
use App\Models\Receipt;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Build-plan 15 — US-019/FR-2.16. Home-screen aggregation over everything
 * built in stages 4-11: read-only, no new business rules, just the right
 * queries. Kept as a plain, unit-testable service (mirrors
 * App\Services\RevenueReport's style from stage 11) rather than folded into
 * ⚡home.blade.php's Livewire class.
 *
 * Every method takes the current User and applies build-plan 13/14's exact
 * permission scoping internally (FR-7.3): a `leads.view`-only user (future
 * "עובדת מכירות") gets numbers/items for their own not-yet-converted leads
 * only, and zero/empty for every financial/collections/materials section —
 * those stay visible only to `payments.manage`/`materials.manage`/
 * `customers.manage` holders (today's owner/secretary, via the wildcard
 * role). This mirrors ⚡leads.blade.php's leads() and
 * ⚡global-search.blade.php's results() scoping exactly, rather than
 * inventing a new pattern.
 *
 * Judgment call (see this stage's report): US-019 says "משימות ה-Follow Up"
 * — per build-plan 04's ERD that is specifically FOLLOW_UP.next_at, never
 * TASK rows. A personal reminder (TASK, task_type='reminder') is a distinct
 * concept also surfaced in attentionItems() below, but never counted by
 * followUpsDueTodayCount().
 */
class DashboardSummary
{
    /** FR-1.6 (build-plan 04): the only sub_status value meaning "ממתינה לשיחה חוזרת". */
    private const AWAITING_CALLBACK_SUB_STATUS = 'ממתינה לשיחה חוזרת';

    public function newLeadsCount(User $user): int
    {
        if (! $this->canSeeAnyLeads($user)) {
            return 0;
        }

        // Same set as ⚡leads.blade.php's default (unfiltered) list: converted
        // leads live on the customers page now, and closed-lost leads are
        // hidden there unless explicitly filtered for.
        return $this->scopeLeadsToUser(
            Lead::whereNull('converted_at')
                ->whereHas('status', fn (Builder $q) => $q->where('name', '!=', Lead::CLOSED_NO_SALE_STATUS_NAME)),
            $user,
        )->count();
    }

    public function awaitingCallbackCount(User $user): int
    {
        if (! $this->canSeeAnyLeads($user)) {
            return 0;
        }

        return $this->scopeLeadsToUser(
            Lead::where('sub_status', self::AWAITING_CALLBACK_SUB_STATUS),
            $user,
        )->count();
    }

    /**
     * US-019's "Follow Up להיום" — FOLLOW_UP.next_at falling today, not TASK
     * rows (see class docblock).
     */
    public function followUpsDueTodayCount(User $user): int
    {
        if (! $this->canSeeAnyLeads($user)) {
            return 0;
        }

        return $this->scopeFollowUpsToUser(
            FollowUp::whereDate('next_at', Carbon::today()),
            $user,
        )->count();
    }

    /**
     * FR-4.35-FR-4.37: only meaningful for a `payments.manage` holder — a
     * scoped-out user gets zeros, never a filtered/partial figure.
     *
     * @return array{amount: float, customerCount: int}
     */
    public function openCollectionsTotal(User $user): array
    {
        if (! $user->hasPermission('payments', 'view')) {
            return ['amount' => 0.0, 'customerCount' => 0];
        }

        $deals = $this->dealsWithOpenCollectionTasks();

        return [
            'amount' => $deals->sum(fn (Deal $deal) => $deal->uncoveredBalance()),
            'customerCount' => $deals->pluck('customer_id')->unique()->count(),
        ];
    }

    /**
     * FR-4.28/FR-4.29: a check payment not yet cleared still needs
     * depositing. Same query as ⚡collections.blade.php's pendingChecks().
     *
     * @return array{count: int, amount: float}
     */
    public function checksToDeposit(User $user): array
    {
        if (! $user->hasPermission('payments', 'view')) {
            return ['count' => 0, 'amount' => 0.0];
        }

        $checks = Payment::whereHas('paymentMethod', fn (Builder $q) => $q->where('type', 'check'))
            ->whereNull('cleared_date')
            ->get();

        return [
            'count' => $checks->count(),
            'amount' => (float) $checks->sum('amount'),
        ];
    }

    /**
     * The merged "משימות ופריטי טיפול" list — every section below only
     * contributes when the user holds the permission that section's own
     * screen requires, and every query only ever selects still-open state
     * (FR-2.16's "פריט שהושלם נעלם מהרשימה" falls out naturally, never a
     * separate hide flag) — except an item put off to a later date, which
     * comes back then (TaskPostponer; 'postpone' names the item to it).
     */
    public function attentionItems(User $user): Collection
    {
        return collect()
            ->merge($this->untouchedLeadItems($user))
            ->merge($this->upFollowItems($user))
            ->merge($this->personalTaskItems($user))
            ->merge($this->sendContractItems($user))
            ->merge($this->collectionTaskItems($user))
            ->merge($this->awaitingReceiptItems($user))
            ->merge($this->materialsNotSentItems($user))
            ->merge($this->materialsAwaitingAcknowledgementItems($user))
            ->merge($this->failedIntegrationItems($user))
            ->merge($this->smoveMissingItems($user))
            ->values();
    }

    /**
     * FR-2.16/US-019's last acceptance criterion: which schools bought the
     * most-recently-added catalog program vs. only expressed interest in it.
     * Each half is independently gated (customers.manage for "purchased",
     * leads.view (leads-all.view = unscoped) for "interested", scoped to the user's own
     * leads for a view-only holder) — null when the user can see neither
     * half at all.
     *
     * @return array{program: Program, purchased: Collection, interested: Collection}|null
     */
    public function latestProgramSummary(User $user): ?array
    {
        $canSeeCustomers = $user->hasPermission('customers', 'view');
        $canSeeAnyLeads = $this->canSeeAnyLeads($user);

        if (! $canSeeCustomers && ! $canSeeAnyLeads) {
            return null;
        }

        $program = Program::latest('id')->first();

        if (! $program) {
            return null;
        }

        $purchased = collect();

        if ($canSeeCustomers) {
            $purchased = Deal::withItem($program)
                ->whereHas('status', fn (Builder $q) => $q->where('name', '!=', Deal::CANCELLED_STATUS_NAME))
                ->with('customer.school')
                ->get()
                ->map(fn (Deal $deal) => $deal->customer)
                ->filter()
                ->unique('id')
                ->values();
        }

        $purchasedSchoolIds = $purchased->pluck('school_id')->filter()->all();

        $interested = collect();

        if ($canSeeAnyLeads) {
            $interested = $this->scopeLeadsToUser(
                Lead::whereHas('interestedPrograms', fn (Builder $q) => $q->where('programs.id', $program->id))->with('school'),
                $user,
            )
                ->get()
                ->filter(fn (Lead $lead) => ! in_array($lead->school_id, $purchasedSchoolIds, true))
                ->unique('school_id')
                ->values();
        }

        return ['program' => $program, 'purchased' => $purchased, 'interested' => $interested];
    }

    // ----- attentionItems() sections -----

    /**
     * A new lead nobody handled within 24 hours of its opening (business
     * owner's request, 2026-12-27). Handled = its status moved on, it was
     * converted, an interaction or Follow Up was recorded, or a quote went
     * out. While a dated reminder is open on it, that reminder is the task.
     */
    private function untouchedLeadItems(User $user): Collection
    {
        if (! $this->canSeeAnyLeads($user)) {
            return collect();
        }

        return $this->scopeLeadsToUser(
            Lead::whereNull('converted_at')
                ->where('created_at', '<=', Carbon::now()->subHours(24))
                ->whereHas('status', fn (Builder $q) => $q->where('name', Lead::NEW_STATUS_NAME))
                ->whereDoesntHave('interactions')
                ->whereDoesntHave('followUps')
                ->whereDoesntHave('tasks', fn (Builder $q) => $q->where('task_type', 'reminder')->where('status', Task::STATUS_OPEN)->whereNotNull('due_at'))
                ->whereNotIn('id', Document::whereNotNull('lead_id')->whereNotNull('sent_at')->select('lead_id'))
                ->whereNotIn('id', TaskPostponer::hiddenIds('lead'))
                ->with(['school', 'assignedUser'])
                ->orderBy('created_at'),
            $user,
        )
            ->get()
            ->map(fn (Lead $lead) => [
                'label' => ($lead->school?->name ?? $lead->email).' — ליד חדש שטרם טופל',
                'subtitle' => 'ליד · '.($lead->assignedUser?->name ?? '—').' · נפתח ב-'.$lead->created_at->format('d/m/Y'),
                'badge' => 'לטיפול',
                'badgeClass' => 'badge-warning',
                'url' => route('lead-detail', $lead),
                'postpone' => 'lead:'.$lead->id,
            ])
            ->values();
    }

    /** Follow Up due today or overdue (FOLLOW_UP.next_at) — leads-permission scoped. */
    private function upFollowItems(User $user): Collection
    {
        if (! $this->canSeeAnyLeads($user)) {
            return collect();
        }

        return $this->scopeFollowUpsToUser(
            FollowUp::whereDate('next_at', '<=', Carbon::today())->with(['lead.school', 'lead.assignedUser']),
            $user,
        )
            ->get()
            ->filter(fn (FollowUp $followUp) => $followUp->lead !== null)
            ->map(function (FollowUp $followUp) {
                $lead = $followUp->lead;
                $badge = $this->badgeForDate($followUp->next_at);

                return [
                    'label' => 'לחזור ל'.($lead->school?->name ?? $lead->email).' — Follow Up',
                    'subtitle' => 'ליד · '.($lead->assignedUser?->name ?? '—'),
                    'badge' => $badge['badge'],
                    'badgeClass' => $badge['badgeClass'],
                    'url' => route('lead-detail', $lead),
                    'postpone' => 'followup:'.$followUp->id,
                    'date' => $followUp->next_at,
                ];
            })
            ->values();
    }

    /**
     * Personal reminder TASK rows (task_type='reminder', build-plan 04's
     * FR-1.12) — always this user's own, and gated on the permission of the
     * card they're on: a lead's (leads.view) or a customer's (customers.view).
     */
    private function personalTaskItems(User $user): Collection
    {
        $canSeeLeads = $this->canSeeAnyLeads($user);
        $canSeeCustomers = $user->hasPermission('customers', 'view');

        return Task::where('task_type', 'reminder')
            ->when(! $canSeeLeads, fn (Builder $q) => $q->whereNotNull('customer_id'))
            ->when(! $canSeeCustomers, fn (Builder $q) => $q->whereNull('customer_id'))
            ->where('status', \App\Models\Task::STATUS_OPEN)
            ->notSnoozed()
            ->where('user_id', $user->id)
            ->whereNotNull('due_at')
            ->where('due_at', '<=', Carbon::tomorrow()->endOfDay())
            ->with(['lead.school', 'customer.school'])
            ->get()
            ->map(function (Task $task) use ($user) {
                $badge = $this->badgeForDate($task->due_at);

                return [
                    'label' => 'תזכורת אישית — '.$task->title,
                    'subtitle' => match (true) {
                        $task->customer !== null => 'לקוחה · '.($task->customer->school?->name ?? $user->name),
                        $task->lead !== null => 'ליד · '.($task->lead->school?->name ?? $user->name),
                        default => $user->name,
                    },
                    'badge' => $badge['badge'],
                    'badgeClass' => $badge['badgeClass'],
                    'url' => $task->customer ? route('customer-detail', $task->customer) : ($task->lead ? route('lead-detail', $task->lead) : route('leads')),
                    'postpone' => 'task:'.$task->id,
                    'date' => $task->due_at,
                ];
            })
            ->values();
    }

    /**
     * Open send_contract tasks (App\Services\DealTasks): a quote was
     * confirmed and no contract went out yet. Shown at once. deals.view gated.
     */
    private function sendContractItems(User $user): Collection
    {
        if (! $user->hasPermission('deals', 'view')) {
            return collect();
        }

        return $this->openDealTasks(DealTasks::SEND_CONTRACT)
            ->map(fn (Task $task) => [
                'label' => ($task->deal->customer?->school?->name ?? '—').' — הצעת המחיר אושרה, לשלוח חוזה',
                'subtitle' => $task->deal->itemsLabel(),
                'badge' => 'לשליחה',
                'badgeClass' => 'badge-primary',
                'url' => route('deal-detail', $task->deal),
                'postpone' => 'task:'.$task->id,
                'date' => $task->due_at,
            ])
            ->values();
    }

    /**
     * Every open collection task (App\Services\DealTasks) — shown from the
     * day it opens, "באיחור" once its due date passed. payments.view gated.
     */
    private function collectionTaskItems(User $user): Collection
    {
        if (! $user->hasPermission('payments', 'view')) {
            return collect();
        }

        return $this->openDealTasks(DealTasks::COLLECTION)
            ->map(function (Task $task) {
                $overdue = $task->due_at && $task->due_at->lt(Carbon::today());
                $invoiced = $task->deal->issuedInvoice() !== null;

                return [
                    'label' => ($task->deal->customer?->school?->name ?? '—').($invoiced ? ' — נשלחה חשבונית, ממתינה לתשלום' : ' — נחתמו טופס הזמנה וחוזה, לגבייה'),
                    'subtitle' => $task->deal->itemsLabel().' · משימת גבייה',
                    'badge' => $overdue ? 'באיחור' : 'לגבייה',
                    'badgeClass' => $overdue ? 'badge-error' : 'badge-warning',
                    'url' => route('deal-detail', $task->deal),
                    'postpone' => 'task:'.$task->id,
                    'date' => $task->due_at,
                ];
            })
            ->values();
    }

    /** A fully-paid deal whose invoice has no Receipt yet — payments.manage gated. */
    private function awaitingReceiptItems(User $user): Collection
    {
        if (! $user->hasPermission('payments', 'view')) {
            return collect();
        }

        return $this->paidDeals()
            ->whereNotIn('id', TaskPostponer::hiddenIds('receipt'))
            ->get()
            ->filter(function (Deal $deal) {
                $invoice = $deal->issuedInvoice();

                return $invoice && ! Receipt::where('document_id', $invoice->id)->exists();
            })
            ->map(fn (Deal $deal) => [
                'label' => ($deal->customer->school?->name ?? '—').' — התקבל תשלום, ממתינה להפקת קבלה',
                'subtitle' => $deal->itemsLabel(),
                'badge' => 'לביצוע',
                'badgeClass' => 'badge-info',
                'url' => route('deal-detail', $deal),
                'postpone' => 'receipt:'.$deal->id,
            ])
            ->values();
    }

    /**
     * Open send_materials tasks (App\Services\DealTasks): the invoice went
     * out and a program in the deal has no materials delivery yet.
     * materials.view gated.
     */
    private function materialsNotSentItems(User $user): Collection
    {
        if (! $user->hasPermission('materials', 'view')) {
            return collect();
        }

        return $this->openDealTasks(DealTasks::SEND_MATERIALS)
            ->map(fn (Task $task) => [
                'label' => ($task->deal->customer?->school?->name ?? '—').' — נשלחה חשבונית, לשלוח חומרים',
                'subtitle' => $task->deal->itemsLabel(),
                'badge' => 'לשליחה',
                'badgeClass' => 'badge-primary',
                'url' => route('customer-detail', ['customer' => $task->deal->customer, 'tab' => 'materials']),
                'postpone' => 'task:'.$task->id,
                'date' => $task->due_at,
            ])
            ->values();
    }

    /**
     * Materials emailed to a customer that she hasn't yet confirmed receiving
     * (the "קיבלתי את החומרים" button) — opened or not — oldest send first.
     * Gone once she confirms, or once staff mark it handled on the customer
     * card ("סימון כטופל"). materials.view gated.
     */
    private function materialsAwaitingAcknowledgementItems(User $user): Collection
    {
        if (! $user->hasPermission('materials', 'view')) {
            return collect();
        }

        return MaterialDelivery::whereNotNull('sent_at')
            ->whereNull('acknowledged_at')
            ->whereNull('handled_at')
            ->whereNotIn('id', TaskPostponer::hiddenIds('materials'))
            ->with(['customer.school', 'program'])
            ->orderBy('sent_at')
            ->get()
            ->filter(fn (MaterialDelivery $delivery) => $delivery->customer !== null)
            ->map(fn (MaterialDelivery $delivery) => [
                'label' => ($delivery->customer->school?->name ?? '—').' — נשלחו חומרים, טרם אושרה קבלה',
                'subtitle' => ($delivery->program?->name ?? 'חומרים').' · נשלח ב-'.$delivery->sent_at->format('d/m/Y')
                    .($delivery->opened_at ? ' · המייל נפתח' : ''),
                'badge' => 'ממתין לאישור',
                'badgeClass' => 'badge-warning',
                'url' => route('customer-detail', ['customer' => $delivery->customer, 'tab' => 'materials']),
                'postpone' => 'materials:'.$delivery->id,
            ])
            ->values();
    }

    /**
     * Build-plan 12 — FR-8.16's stand-in for every trigger_source that has
     * no live user session to toast synchronously (a scheduled_job/webhook
     * failure — an app_action failure already gets a same-request banner
     * from the component that triggered it, see e.g. ⚡deal-detail.blade.php's
     * issueReceipt()). Gated on settings.manage (today: owner/secretary) —
     * this is business-system health, not a sales-rep concern. A 3-day
     * window keeps this list from growing unbounded; a resolved-then-retried
     * failure still shows until it ages out, since there's no "dismiss" here.
     */
    private function failedIntegrationItems(User $user): Collection
    {
        if (! $user->hasPermission('settings', 'view')) {
            return collect();
        }

        return ExternalOperation::where('status', ExternalOperation::STATUS_FAILED)
            ->where('trigger_source', '!=', 'app_action')
            ->whereNull('dismissed_at')
            ->where('completed_at', '>=', Carbon::now()->subDays(3))
            ->orderByDesc('completed_at')
            ->limit(10)
            ->get()
            ->map(fn (ExternalOperation $operation) => [
                'label' => 'כשל ב-'.(ExternalOperation::SYSTEM_LABELS[$operation->system] ?? $operation->system).': '.(ExternalOperation::OPERATION_LABELS[$operation->operation_type] ?? 'פעולה מול מערכת חיצונית'),
                'subtitle' => Str::limit((string) $operation->error_message, 70) ?: '—',
                'badge' => 'כשל',
                'badgeClass' => 'badge-error',
                'url' => route('activity-log'),
            ])
            ->values();
    }

    /** Customers with contacts the nightly Smove check didn't find on the list (LinkSmoveContacts). */
    private function smoveMissingItems(User $user): Collection
    {
        if (! $user->hasPermission('customers', 'view')) {
            return collect();
        }

        return Task::where('task_type', \App\Console\Commands\LinkSmoveContacts::TASK_TYPE)
            ->where('status', Task::STATUS_OPEN)
            ->notSnoozed()
            ->with('customer.school')
            ->orderBy('id')
            ->get()
            ->filter(fn (Task $task) => $task->customer !== null)
            ->map(fn (Task $task) => [
                'label' => ($task->customer->school?->name ?? '—').' — איש קשר לא נמצא ב-Smove',
                'subtitle' => \App\Console\Commands\LinkSmoveContacts::details($task),
                'badge' => 'לבדיקה',
                'badgeClass' => 'badge-warning',
                'url' => route('customer-detail', $task->customer),
                'postpone' => 'task:'.$task->id,
                'date' => $task->due_at,
            ])
            ->values();
    }

    // ----- shared helpers -----

    private function canSeeAnyLeads(User $user): bool
    {
        return $user->hasPermission('leads', 'view');
    }

    /** Build-plan 13 scoping (FR-7.2/FR-7.4) — identical to ⚡leads.blade.php's leads(). */
    private function scopeLeadsToUser(Builder $query, User $user): Builder
    {
        return $query->when(
            ! $user->hasPermission('leads-all', 'view'),
            fn (Builder $q) => $q->where('assigned_user_id', $user->id)->whereNull('converted_at'),
        );
    }

    private function scopeFollowUpsToUser(Builder $query, User $user): Builder
    {
        return $query->when(
            ! $user->hasPermission('leads-all', 'view'),
            fn (Builder $q) => $q->whereHas(
                'lead', fn (Builder $lq) => $lq->where('assigned_user_id', $user->id)->whereNull('converted_at'),
            ),
        );
    }

    /** Every deal with a currently-open collection task (mirrors ⚡collections.blade.php's totalOutstanding). */
    private function dealsWithOpenCollectionTasks(): Collection
    {
        // One marked "טופל" leaves the lists, but the money is still owed.
        return Task::where('task_type', 'collection')
            ->where(fn (Builder $q) => $q->where('status', Task::STATUS_OPEN)->orWhereNotNull('handled_at'))
            ->with('deal')
            ->get()
            ->map(fn (Task $task) => $task->deal)
            ->filter(fn (?Deal $deal) => $deal && ! $deal->is_past_deal)
            ->unique('id')
            ->values();
    }

    /** Open tasks of $type on deals still needing handling, oldest first. */
    private function openDealTasks(string $type): Collection
    {
        return Task::where('task_type', $type)
            ->where('status', Task::STATUS_OPEN)
            ->notSnoozed()
            ->with('deal.customer.school')
            ->orderBy('id')
            ->get()
            ->filter(fn (Task $task) => $task->deal !== null && ! $task->deal->is_past_deal)
            ->values();
    }

    private function paidDeals(): Builder
    {
        // Past deals (imported from before the system) need no handling.
        return Deal::whereHas('status', fn (Builder $q) => $q->where('name', Deal::PAID_STATUS_NAME))
            ->needsHandling()
            ->with(['customer.school', 'documents']);
    }

    /** @return array{badge: string, badgeClass: string} */
    private function badgeForDate(Carbon|\DateTimeInterface $date): array
    {
        $today = Carbon::today();
        $due = Carbon::parse($date)->startOfDay();

        if ($due->lt($today)) {
            return ['badge' => 'באיחור', 'badgeClass' => 'badge-error'];
        }

        if ($due->eq($today)) {
            return ['badge' => 'היום', 'badgeClass' => 'badge-warning'];
        }

        if ($due->eq($today->copy()->addDay())) {
            return ['badge' => 'מחר', 'badgeClass' => 'badge-info'];
        }

        return ['badge' => 'לביצוע', 'badgeClass' => 'badge-info'];
    }
}
