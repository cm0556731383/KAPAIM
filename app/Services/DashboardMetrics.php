<?php

namespace App\Services;

use App\Models\Deal;
use App\Models\DealItem;
use App\Models\Document;
use App\Models\ExternalOperation;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\Program;
use App\Models\StatusDefinition;
use App\Models\Subscription;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The work screen's dashboard (2026-12-22, business owner's brief): sales,
 * money received and the collection balance for a chosen period, the balance
 * split into overdue / not yet due / already covered (checks in hand and
 * standing orders), open tasks and deals by status, subscriptions, chosen
 * programs, and the bell's process alerts. Every figure has a drill-down —
 * the records behind it (drill()). Read-only; the older per-item lists stay
 * in App\Services\DashboardSummary.
 *
 * Data from before the system stays out of every figure (2026-12-22, business
 * owner's request): past deals (is_past_deal — every imported deal is one) with
 * their payments and programs, and in the lead counts the
 * customers from before it: imported ones (customers.imported_at) and those
 * whose deals are all past. A new deal of such a customer counts. Subscriptions
 * are the exception: every one of the current school year counts, imported too.
 *
 * Permissions follow the screens the numbers come from: money =
 * payments.view, deals/subscriptions/programs = customers.view (deals and
 * subscriptions alias to it), leads = leads.view (own leads only without
 * leads-all.view), alerts = settings.view for system failures.
 */
class DashboardMetrics
{
    public const PERIODS = [
        'month' => 'החודש',
        'prev_month' => 'חודש קודם',
        'quarter' => '3 חודשים אחרונים',
        'school_year' => 'שנת הלימודים',
        'year' => 'השנה',
        'custom' => 'טווח תאריכים',
    ];

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: string} start of day, end of day, label
     */
    public static function periodRange(string $period, ?string $from = null, ?string $to = null): array
    {
        $today = CarbonImmutable::today();

        [$start, $end] = match ($period) {
            'prev_month' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()],
            'quarter' => [$today->subMonthsNoOverflow(2)->startOfMonth(), $today->endOfDay()],
            'school_year' => [CarbonImmutable::parse(HebrewCalendar::schoolYearStart(HebrewCalendar::schoolYearFor($today))->toDateString()), $today->endOfDay()],
            'year' => [$today->startOfYear(), $today->endOfDay()],
            'custom' => [
                self::parseDate($from) ?? $today->startOfMonth(),
                (self::parseDate($to) ?? $today)->endOfDay(),
            ],
            default => [$today->startOfMonth(), $today->endOfDay()],
        };

        if ($start->gt($end)) {
            [$start, $end] = [$end->startOfDay(), $start->endOfDay()];
        }

        $label = $period === 'school_year'
            ? 'שנת הלימודים '.HebrewCalendar::yearInLetters(HebrewCalendar::schoolYearFor($today))
            : $start->format('d/m/Y').' – '.$end->format('d/m/Y');

        return [$start->startOfDay(), $end->endOfDay(), $label];
    }

    private static function parseDate(?string $value): ?CarbonImmutable
    {
        if (! $value || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    // ===== money =====

    /** Deals sold in the period (by purchase date), cancelled ones left out. */
    public function salesQuery(CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        return Deal::needsHandling()->whereBetween('purchased_at', [$start, $end])
            ->whereHas('status', fn (Builder $q) => $q->where('name', '!=', Deal::CANCELLED_STATUS_NAME));
    }

    /** @return array{amount: float, count: int} */
    public function sales(User $user, CarbonImmutable $start, CarbonImmutable $end): array
    {
        if (! $user->hasPermission('payments', 'view')) {
            return ['amount' => 0.0, 'count' => 0];
        }

        $deals = $this->salesQuery($start, $end)->get(['id', 'agreed_amount']);

        return ['amount' => (float) $deals->sum('agreed_amount'), 'count' => $deals->count()];
    }

    /**
     * Money actually in, in the period: every payment by its date — a check
     * only once it cleared, by the clearing date. Payments on cancelled deals
     * still count (the money came in).
     *
     * @return Collection<int, Payment>
     */
    public function receivedPayments(CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        return Payment::with(['paymentMethod', 'deal.customer.school'])
            ->whereHas('deal', fn (Builder $q) => $q->needsHandling())
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $n) => $n
                    ->whereDoesntHave('paymentMethod', fn (Builder $m) => $m->where('type', 'check'))
                    ->whereBetween('payment_date', [$start, $end]))
                ->orWhere(fn (Builder $c) => $c
                    ->whereHas('paymentMethod', fn (Builder $m) => $m->where('type', 'check'))
                    ->whereBetween('cleared_date', [$start, $end])))
            ->get()
            ->sortByDesc(fn (Payment $p) => ($p->isCheck() ? $p->cleared_date : $p->payment_date)?->timestamp ?? 0)
            ->values();
    }

    /** @return array{amount: float, count: int} */
    public function received(User $user, CarbonImmutable $start, CarbonImmutable $end): array
    {
        if (! $user->hasPermission('payments', 'view')) {
            return ['amount' => 0.0, 'count' => 0];
        }

        $payments = $this->receivedPayments($start, $end);

        return ['amount' => (float) $payments->sum('amount'), 'count' => $payments->count()];
    }

    /**
     * The whole collection balance, deal by deal, split into:
     *  - overdue: not covered, its collection task's date passed — to remind;
     *  - upcoming: not covered, collection opened but its date hasn't come;
     *  - covered: checks in hand not yet cleared, and what a standing order
     *    registered in SUMIT will still charge.
     * Deals from before the system (is_past_deal) and cancelled deals are left out.
     *
     * @return Collection<int, array{deal: Deal, overdue: float, upcoming: float, checks: float, standing: float, dueAt: ?Carbon}>
     */
    public function balanceRows(): Collection
    {
        $tasks = Task::where('task_type', DealTasks::COLLECTION)
            // One marked "טופל" leaves the lists, but the money is still owed.
            ->where(fn (Builder $q) => $q->where('status', Task::STATUS_OPEN)->orWhereNotNull('handled_at'))
            ->get(['id', 'deal_id', 'due_at', 'status'])->keyBy('deal_id');

        $checkDealIds = Payment::whereHas('paymentMethod', fn (Builder $q) => $q->where('type', 'check'))
            ->whereNull('cleared_date')->pluck('deal_id');

        $standingDealIds = ExternalOperation::where('system', 'summit')
            ->where('operation_type', 'standing_order_registered')
            ->where('status', ExternalOperation::STATUS_SUCCESS)
            ->whereNotNull('deal_id')->pluck('deal_id');
        $stoppedDealIds = ExternalOperation::where('system', 'summit')
            ->where('operation_type', 'standing_order_stopped')
            ->where('status', ExternalOperation::STATUS_SUCCESS)
            ->whereNotNull('deal_id')->pluck('deal_id');

        $ids = $tasks->keys()->merge($checkDealIds)->merge($standingDealIds)->unique()->filter();

        return Deal::whereIn('id', $ids)
            ->needsHandling()
            ->whereHas('status', fn (Builder $q) => $q->where('name', '!=', Deal::CANCELLED_STATUS_NAME))
            ->with(['customer.school', 'items', 'status', 'subscription.status'])
            ->get()
            ->map(function (Deal $deal) use ($tasks, $standingDealIds, $stoppedDealIds) {
                $outstanding = $deal->outstandingBalance();
                $checks = min($outstanding, (float) $deal->pendingChecks()->sum('amount'));
                $rest = max(0.0, $outstanding - $checks);

                $standingActive = $standingDealIds->contains($deal->id) && ! $stoppedDealIds->contains($deal->id)
                    && (! $deal->subscription || $deal->subscription->isActive());
                $standing = $standingActive ? $rest : 0.0;
                $rest -= $standing;

                $task = $tasks->get($deal->id);
                $overdue = $task && $task->due_at && $task->due_at->lt(Carbon::today());

                return [
                    'deal' => $deal,
                    'overdue' => $task && $overdue ? $rest : 0.0,
                    'upcoming' => $task && ! $overdue ? $rest : 0.0,
                    'checks' => $checks,
                    'standing' => $standing,
                    'dueAt' => $task?->due_at,
                    'taskId' => $task && ! $task->isDone() ? $task->id : null,
                ];
            })
            ->filter(fn (array $row) => $row['overdue'] + $row['upcoming'] + $row['checks'] + $row['standing'] > 0.004)
            ->sortBy(fn (array $row) => $row['deal']->customer?->school?->name ?? '', SORT_STRING)
            ->values();
    }

    /** @return array{total: float, overdue: float, upcoming: float, covered: float, checks: float, standing: float, overdueCount: int, upcomingCount: int, coveredCount: int} */
    public function balance(User $user): array
    {
        $empty = ['total' => 0.0, 'overdue' => 0.0, 'upcoming' => 0.0, 'covered' => 0.0, 'checks' => 0.0, 'standing' => 0.0, 'overdueCount' => 0, 'upcomingCount' => 0, 'coveredCount' => 0];

        if (! $user->hasPermission('payments', 'view')) {
            return $empty;
        }

        $rows = $this->balanceRows();
        $checks = (float) $rows->sum('checks');
        $standing = (float) $rows->sum('standing');

        return [
            'overdue' => (float) $rows->sum('overdue'),
            'upcoming' => (float) $rows->sum('upcoming'),
            'checks' => $checks,
            'standing' => $standing,
            'covered' => $checks + $standing,
            'total' => (float) $rows->sum(fn ($r) => $r['overdue'] + $r['upcoming'] + $r['checks'] + $r['standing']),
            'overdueCount' => $rows->filter(fn ($r) => $r['overdue'] > 0)->count(),
            'upcomingCount' => $rows->filter(fn ($r) => $r['upcoming'] > 0)->count(),
            'coveredCount' => $rows->filter(fn ($r) => $r['checks'] + $r['standing'] > 0)->count(),
        ];
    }

    // ===== work =====

    /** Open tasks whose date passed, on deals still needing handling (or on no deal). */
    public function overdueTasksQuery(User $user): Builder
    {
        $types = collect([
            DealTasks::COLLECTION => $user->hasPermission('payments', 'view'),
            DealTasks::SEND_CONTRACT => $user->hasPermission('deals', 'view'),
            DealTasks::SEND_MATERIALS => $user->hasPermission('materials', 'view'),
        ])->filter()->keys();

        return Task::where('status', Task::STATUS_OPEN)
            ->whereNotNull('due_at')
            ->where('due_at', '<', Carbon::today())
            ->where(fn (Builder $q) => $q
                ->whereIn('task_type', $types)
                ->orWhere(fn (Builder $r) => $r->where('task_type', 'reminder')->where('user_id', $user->id)))
            ->where(fn (Builder $q) => $q->whereNull('deal_id')->orWhereHas('deal', fn (Builder $d) => $d->needsHandling()));
    }

    /** Open (not paid, not cancelled) deals by status, in the statuses' own order. */
    public function dealsByStatus(User $user): Collection
    {
        if (! $user->hasPermission('deals', 'view')) {
            return collect();
        }

        $counts = Deal::needsHandling()->select('status_id', DB::raw('count(*) as c'))->groupBy('status_id')->pluck('c', 'status_id');

        return StatusDefinition::where('scope', 'deal')
            ->whereNotIn('name', [Deal::PAID_STATUS_NAME, Deal::CANCELLED_STATUS_NAME])
            ->orderBy('sort_order')->orderBy('id')
            ->get()
            ->map(fn (StatusDefinition $status) => [
                'id' => $status->id,
                'name' => $status->name,
                'count' => (int) ($counts[$status->id] ?? 0),
                'badgeClass' => Deal::badgeClassForStatusName($status->name),
            ]);
    }

    // ===== leads =====

    public function leadsQuery(User $user): Builder
    {
        // Customers from before the system have a lead too, converted as they were entered.
        return Lead::whereDoesntHave('customer', fn (Builder $q) => $q
            ->whereNotNull('imported_at')
            ->orWhere(fn (Builder $c) => $c
                ->whereHas('deals', fn (Builder $d) => $d->where('is_past_deal', true))
                ->whereDoesntHave('deals', fn (Builder $d) => $d->needsHandling())))->when(
            ! $user->hasPermission('leads-all', 'view'),
            fn (Builder $q) => $q->where('assigned_user_id', $user->id)->whereNull('converted_at'),
        );
    }

    /** @return array{new: int, open: int, converted: int} for the period */
    public function leads(User $user, CarbonImmutable $start, CarbonImmutable $end): array
    {
        if (! $user->hasPermission('leads', 'view')) {
            return ['new' => 0, 'open' => 0, 'converted' => 0];
        }

        return [
            'new' => $this->leadsQuery($user)->whereBetween('created_at', [$start, $end])->count(),
            'open' => $this->openLeadsQuery($user)->count(),
            'converted' => $this->leadsQuery($user)->whereBetween('converted_at', [$start, $end])->count(),
        ];
    }

    /** Same set as the leads page's default list. */
    public function openLeadsQuery(User $user): Builder
    {
        return $this->leadsQuery($user)->whereNull('converted_at')
            ->whereHas('status', fn (Builder $q) => $q->where('name', '!=', Lead::CLOSED_NO_SALE_STATUS_NAME));
    }

    // ===== subscriptions =====

    /** Which subscription month (1-10) today is in — 0 before month 1, 10 after the last. */
    public static function currentSubscriptionMonth(Subscription $subscription): int
    {
        $today = CarbonImmutable::today()->toDateString();
        $first = $subscription->firstMonthDate();
        $month = 0;

        for ($i = 1; $i <= Subscription::TOTAL_DELIVERIES; $i++) {
            if (HebrewCalendar::addMonths($first, $i - 1)->toDateString() <= $today) {
                $month = $i;
            }
        }

        return $month;
    }

    /**
     * The subscriptions the dashboard covers: every one of the current school
     * year, imported ones too, and any other whose deal isn't a past deal.
     */
    private function subscriptionsQuery(): Builder
    {
        $year = HebrewCalendar::schoolYearFor(CarbonImmutable::today());

        return Subscription::whereHas('deal', fn (Builder $q) => $q->where(fn (Builder $d) => $d
            ->needsHandling()
            ->orWhereHas('items.bundle', fn (Builder $b) => $b->where('is_subscription_type', true)->where('school_year', $year))));
    }

    /** @return Collection<int, Subscription> active, with dash_supplied/dash_month set */
    public function activeSubscriptions(): Collection
    {
        return $this->subscriptionsQuery()
            ->whereHas('status', fn (Builder $q) => $q->where('name', Subscription::ACTIVE_STATUS_NAME))
            ->with(['customer.school', 'deliveries', 'status'])
            ->get()
            ->each(function (Subscription $s) {
                $s->dash_supplied = $s->deliveries->where('is_supplied', true)->count();
                $s->dash_month = self::currentSubscriptionMonth($s);
            })
            ->sortBy(fn (Subscription $s) => $s->customer?->school?->name ?? '', SORT_STRING)
            ->values();
    }

    public function cancelledSubscriptionsQuery(CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        return $this->subscriptionsQuery()
            ->whereNotNull('cancelled_at')->whereBetween('cancelled_at', [$start->toDateString(), $end->toDateString()]);
    }

    /** @return array{active: int, cancelled: int, suppliedThisMonth: int, month: ?string}|null */
    public function subscriptions(User $user, CarbonImmutable $start, CarbonImmutable $end): ?array
    {
        if (! $user->hasPermission('subscriptions', 'view')) {
            return null;
        }

        return [
            'active' => $this->activeSubscriptions()->count(),
            'cancelled' => $this->cancelledSubscriptionsQuery($start, $end)->count(),
            'suppliedThisMonth' => \App\Models\SubscriptionDelivery::where('is_supplied', true)
                ->whereIn('subscription_id', $this->subscriptionsQuery()->select('subscriptions.id'))
                ->whereBetween('supplied_at', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])->count(),
            'month' => HebrewCalendar::monthLabel(now()),
        ];
    }

    // ===== programs =====

    /**
     * Sold and interest per program in the period. $programIds empty = the
     * six with the most activity in the period (else the newest six).
     *
     * @return Collection<int, array{program: Program, deals: int, amount: float, interested: int}>
     */
    public function programStats(User $user, CarbonImmutable $start, CarbonImmutable $end, array $programIds = []): Collection
    {
        if (! $user->hasPermission('customers', 'view') && ! $user->hasPermission('leads', 'view')) {
            return collect();
        }

        $lines = DealItem::whereNotNull('program_id')
            ->whereHas('deal', fn (Builder $q) => $q->needsHandling()->whereBetween('purchased_at', [$start, $end])
                ->whereHas('status', fn (Builder $s) => $s->where('name', '!=', Deal::CANCELLED_STATUS_NAME)))
            ->get(['deal_id', 'program_id', 'amount'])
            ->groupBy('program_id');

        $leadIds = $user->hasPermission('leads', 'view') ? $this->leadsQuery($user)->pluck('id') : collect();
        $interest = DB::table('lead_program')
            ->whereIn('lead_id', $leadIds)
            ->whereBetween('created_at', [$start, $end])
            ->select('program_id', DB::raw('count(distinct lead_id) as c'))
            ->groupBy('program_id')
            ->pluck('c', 'program_id');

        $ids = collect($programIds)->map(fn ($id) => (int) $id)->filter();

        if ($ids->isEmpty()) {
            $activity = fn ($id) => ($lines->get($id)?->pluck('deal_id')->unique()->count() ?? 0) + (int) ($interest[$id] ?? 0);
            $ids = collect($lines->keys())->merge($interest->keys())->map(fn ($id) => (int) $id)->unique()
                ->sortByDesc($activity)->take(6)->values();
        }

        if ($ids->isEmpty()) {
            $ids = Program::where('is_active', true)->latest('id')->limit(6)->pluck('id');
        }

        $programs = Program::whereIn('id', $ids)->get()->keyBy('id');

        return $ids->map(fn ($id) => $programs->get($id))->filter()
            ->map(fn (Program $program) => [
                'program' => $program,
                'deals' => $user->hasPermission('customers', 'view') ? ($lines->get($program->id)?->pluck('deal_id')->unique()->count() ?? 0) : 0,
                'amount' => $user->hasPermission('payments', 'view') ? (float) ($lines->get($program->id)?->sum('amount') ?? 0) : 0.0,
                'interested' => (int) ($interest[$program->id] ?? 0),
            ])
            ->values();
    }

    // ===== bell =====

    /**
     * Process alerts for the bell: something went wrong or got stuck —
     * integration failures, contacts missing in Smove, an order form and
     * contract that didn't go out after an online confirmation, new data
     * waiting for approval. A subscription behind on supply is no alert
     * (2026-12-22, business owner's request).
     *
     * @return Collection<int, array{key: string, label: string, subtitle: string, url: string, level: string, dismissible: bool}>
     */
    public function alerts(User $user): Collection
    {
        $alerts = collect();

        if ($user->hasPermission('settings', 'view')) {
            ExternalOperation::where('status', ExternalOperation::STATUS_FAILED)
                ->where('trigger_source', '!=', 'app_action')
                ->whereNull('dismissed_at')
                ->where('completed_at', '>=', Carbon::now()->subDays(7))
                ->orderByDesc('completed_at')
                ->limit(15)
                ->get()
                ->each(fn (ExternalOperation $op) => $alerts->push([
                    'key' => 'op-'.$op->id,
                    'label' => 'כשל ב-'.(ExternalOperation::SYSTEM_LABELS[$op->system] ?? $op->system).': '.(ExternalOperation::OPERATION_LABELS[$op->operation_type] ?? 'פעולה מול מערכת חיצונית'),
                    'subtitle' => Str::limit((string) $op->error_message, 90) ?: ($op->completed_at?->format('d/m/Y H:i') ?? ''),
                    'url' => $op->deal_id ? route('deal-detail', $op->deal_id) : route('activity-log'),
                    'level' => 'error',
                    'dismissible' => true,
                ]));
        }

        if ($user->hasPermission('deals', 'view')) {
            Document::unnoticedConfirmedLeadQuotes()
                ->each(function (Document $quote) use ($alerts) {
                    $school = $quote->deal?->customer?->school?->name ?? '—';
                    if (($quote->lead_offer['follow_up_sent'] ?? null) === false) {
                        $alerts->push([
                            'key' => 'quote-'.$quote->id,
                            'label' => $school.': טופס ההזמנה והחוזה לא נשלחו',
                            'subtitle' => Str::limit((string) ($quote->lead_offer['follow_up_error'] ?? ''), 90),
                            'url' => route('deal-detail', $quote->deal),
                            'level' => 'error',
                            'dismissible' => false,
                        ]);
                    } elseif ($quote->isAwaitingDataApproval()) {
                        $alerts->push([
                            'key' => 'quote-'.$quote->id,
                            'label' => $school.': נתונים חדשים ממתינים לאישור',
                            'subtitle' => 'טופס ההזמנה והחוזה יישלחו אחרי האישור בכרטיס העסקה',
                            'url' => route('deal-detail', $quote->deal),
                            'level' => 'warning',
                            'dismissible' => false,
                        ]);
                    }
                });
        }

        if ($user->hasPermission('customers', 'view')) {
            Task::where('task_type', \App\Console\Commands\LinkSmoveContacts::TASK_TYPE)
                ->where('status', Task::STATUS_OPEN)
                ->notSnoozed()
                ->with('customer.school')
                ->get()
                ->filter(fn (Task $task) => $task->customer !== null)
                ->each(fn (Task $task) => $alerts->push([
                    'key' => 'smove-'.$task->id,
                    'label' => ($task->customer->school?->name ?? '—').': איש קשר לא נמצא ב-Smove',
                    'subtitle' => \App\Console\Commands\LinkSmoveContacts::details($task),
                    'url' => route('customer-detail', $task->customer),
                    'level' => 'warning',
                    'dismissible' => false,
                    'postpone' => 'task:'.$task->id,
                ]));
        }

        return $alerts->values();
    }

    // ===== drill-down =====

    /**
     * The records behind a figure: title, rows (label, sub, amount, date,
     * url, badge) and, where a page lists them, a link to it.
     *
     * @return array{title: string, rows: Collection, pageUrl: ?string, pageLabel: ?string, total: ?float}|null
     */
    public function drill(User $user, string $key, CarbonImmutable $start, CarbonImmutable $end, string $periodLabel): ?array
    {
        $money = $user->hasPermission('payments', 'view');
        $dealRow = fn (Deal $deal, ?float $amount = null, ?string $sub = null, ?string $badge = null, ?string $badgeClass = null) => [
            'label' => $deal->customer?->school?->name ?? '—',
            'sub' => $sub ?? $deal->itemsLabel(),
            'amount' => $amount,
            'date' => null,
            'url' => route('deal-detail', $deal),
            'badge' => $badge,
            'badgeClass' => $badgeClass,
        ];

        [$kind, $arg] = array_pad(explode(':', $key, 2), 2, null);

        switch ($kind) {
            case 'sales':
                if (! $money) {
                    return null;
                }
                $rows = $this->salesQuery($start, $end)->with(['customer.school', 'items', 'status'])->orderByDesc('purchased_at')->get()
                    ->map(fn (Deal $d) => array_merge($dealRow($d, (float) $d->agreed_amount, null, $d->status?->name, Deal::badgeClassForStatusName($d->status?->name)), ['date' => $d->purchased_at]));

                return ['title' => "מכירות · {$periodLabel}", 'rows' => $rows, 'pageUrl' => null, 'pageLabel' => null, 'total' => (float) $rows->sum('amount')];

            case 'received':
                if (! $money) {
                    return null;
                }
                $rows = $this->receivedPayments($start, $end)->filter(fn (Payment $p) => $p->deal)->map(fn (Payment $p) => [
                    'label' => $p->deal->customer?->school?->name ?? '—',
                    'sub' => ($p->paymentMethod?->name ?? 'תשלום').($p->isCheck() && $p->check_number ? " מס' {$p->check_number}" : ''),
                    'amount' => (float) $p->amount,
                    'date' => $p->isCheck() ? $p->cleared_date : ($p->date_unknown ? null : $p->payment_date),
                    'url' => route('deal-detail', $p->deal),
                    'badge' => null,
                    'badgeClass' => null,
                ])->values();

                return ['title' => "התקבל בפועל · {$periodLabel}", 'rows' => $rows, 'pageUrl' => route('collections'), 'pageLabel' => 'לדף הגבייה', 'total' => (float) $rows->sum('amount')];

            case 'balance':
                if (! $money) {
                    return null;
                }
                $field = $arg ?? 'all';
                $rows = $this->balanceRows()->map(function (array $r) use ($field, $dealRow) {
                    $amount = match ($field) {
                        'overdue' => $r['overdue'],
                        'upcoming' => $r['upcoming'],
                        'covered' => $r['checks'] + $r['standing'],
                        default => $r['overdue'] + $r['upcoming'] + $r['checks'] + $r['standing'],
                    };
                    $parts = array_filter([
                        $r['overdue'] > 0 ? 'באיחור ₪'.number_format($r['overdue'], 0) : null,
                        $r['upcoming'] > 0 ? 'טרם הגיע מועד ₪'.number_format($r['upcoming'], 0) : null,
                        $r['checks'] > 0 ? "צ'קים ₪".number_format($r['checks'], 0) : null,
                        $r['standing'] > 0 ? 'הוראת קבע ₪'.number_format($r['standing'], 0) : null,
                    ]);
                    $row = $dealRow($r['deal'], $amount, $r['deal']->itemsLabel().' · '.implode(', ', $parts),
                        $r['overdue'] > 0 ? 'באיחור' : null, $r['overdue'] > 0 ? 'badge-error' : null);
                    $row['date'] = $r['dueAt'];
                    $row['postpone'] = $r['taskId'] ? 'task:'.$r['taskId'] : null;

                    return $row;
                })->filter(fn ($row) => $row['amount'] > 0.004)->values();
                $titles = ['overdue' => 'חובות באיחור — לתזכר', 'upcoming' => 'לגבייה, טרם הגיע המועד', 'covered' => "מכוסה: צ'קים והוראות קבע", 'all' => 'יתרת הגבייה הכוללת'];

                return ['title' => $titles[$field] ?? $titles['all'], 'rows' => $rows, 'pageUrl' => route('collections'), 'pageLabel' => 'לדף הגבייה', 'total' => (float) $rows->sum('amount')];

            case 'tasks_overdue':
                $rows = $this->overdueTasksQuery($user)->with(['deal.customer.school', 'deal.items', 'customer.school', 'lead.school'])->orderBy('due_at')->get()
                    ->map(fn (Task $t) => [
                        'label' => $t->deal?->customer?->school?->name ?? $t->customer?->school?->name ?? $t->lead?->school?->name ?? $t->title,
                        'sub' => (DealTasks::TITLES[$t->task_type] ?? $t->title).($t->deal ? ' · '.$t->deal->itemsLabel() : ''),
                        'amount' => null,
                        'date' => $t->due_at,
                        'postpone' => 'task:'.$t->id,
                        'url' => match (true) {
                            $t->deal !== null => route('deal-detail', $t->deal),
                            $t->customer !== null => route('customer-detail', $t->customer),
                            $t->lead !== null => route('lead-detail', $t->lead),
                            default => route('leads'),
                        },
                        'badge' => 'באיחור',
                        'badgeClass' => 'badge-error',
                    ]);

                return ['title' => 'משימות שעבר מועדן', 'rows' => $rows, 'pageUrl' => null, 'pageLabel' => null, 'total' => null];

            case 'deal_status':
                if (! $user->hasPermission('deals', 'view')) {
                    return null;
                }
                $status = StatusDefinition::where('scope', 'deal')->find((int) $arg);
                if (! $status) {
                    return null;
                }
                $rows = Deal::needsHandling()->where('status_id', $status->id)->with(['customer.school', 'items'])->orderByDesc('purchased_at')->get()
                    ->map(fn (Deal $d) => array_merge($dealRow($d, $money ? (float) $d->agreed_amount : null), ['date' => $d->purchased_at]));

                return ['title' => "עסקאות בסטטוס \"{$status->name}\"", 'rows' => $rows, 'pageUrl' => null, 'pageLabel' => null, 'total' => null];

            case 'leads_new':
            case 'leads_open':
            case 'leads_converted':
                if (! $user->hasPermission('leads', 'view')) {
                    return null;
                }
                $query = match ($kind) {
                    'leads_new' => $this->leadsQuery($user)->whereBetween('created_at', [$start, $end]),
                    'leads_converted' => $this->leadsQuery($user)->whereBetween('converted_at', [$start, $end]),
                    default => $this->openLeadsQuery($user),
                };
                $rows = $query->with(['school', 'status'])->orderByDesc('created_at')->get()->map(fn (Lead $l) => [
                    'label' => $l->school?->name ?? $l->email ?? '—',
                    'sub' => trim(($l->status?->name ?? '').($l->sub_status ? ' · '.$l->sub_status : '')),
                    'amount' => null,
                    'date' => $kind === 'leads_converted' ? $l->converted_at : $l->created_at,
                    'url' => route('lead-detail', $l),
                    'badge' => null,
                    'badgeClass' => null,
                ]);
                $titles = ['leads_new' => "לידים חדשים · {$periodLabel}", 'leads_open' => 'לידים פתוחים', 'leads_converted' => "לידים שהפכו ללקוחות · {$periodLabel}"];

                return ['title' => $titles[$kind], 'rows' => $rows, 'pageUrl' => route('leads'), 'pageLabel' => 'לדף הלידים', 'total' => null];

            case 'followups':
                if (! $user->hasPermission('leads', 'view')) {
                    return null;
                }
                $rows = FollowUp::whereDate('next_at', '<=', Carbon::today())
                    ->whereHas('lead', fn (Builder $q) => $q->whereIn('leads.id', $this->leadsQuery($user)->select('id')))
                    ->with('lead.school')->orderBy('next_at')->get()
                    ->map(fn (FollowUp $f) => [
                        'label' => $f->lead->school?->name ?? $f->lead->email ?? '—',
                        'sub' => 'Follow Up',
                        'amount' => null,
                        'date' => $f->next_at,
                        'postpone' => 'followup:'.$f->id,
                        'url' => route('lead-detail', $f->lead),
                        'badge' => Carbon::parse($f->next_at)->startOfDay()->lt(Carbon::today()) ? 'באיחור' : 'היום',
                        'badgeClass' => Carbon::parse($f->next_at)->startOfDay()->lt(Carbon::today()) ? 'badge-error' : 'badge-warning',
                    ]);

                return ['title' => 'Follow Up להיום ובאיחור', 'rows' => $rows, 'pageUrl' => route('leads'), 'pageLabel' => 'לדף הלידים', 'total' => null];

            case 'subs_active':
                if (! $user->hasPermission('subscriptions', 'view')) {
                    return null;
                }
                $rows = $this->activeSubscriptions()->map(fn (Subscription $s) => [
                    'label' => $s->customer?->school?->name ?? '—',
                    'sub' => "סופקו {$s->dash_supplied} מתוך ".Subscription::TOTAL_DELIVERIES." · חודש מנוי {$s->dash_month}",
                    'amount' => null,
                    'date' => null,
                    'url' => route('customer-detail', ['customer' => $s->customer_id, 'tab' => 'subscription']),
                    'badge' => null,
                    'badgeClass' => null,
                ])->values();

                return ['title' => 'מנויות פעילות', 'rows' => $rows, 'pageUrl' => route('customers'), 'pageLabel' => 'לדף הלקוחות', 'total' => null];

            case 'subs_cancelled':
                if (! $user->hasPermission('subscriptions', 'view')) {
                    return null;
                }
                $rows = $this->cancelledSubscriptionsQuery($start, $end)->with('customer.school')->orderByDesc('cancelled_at')->get()
                    ->map(fn (Subscription $s) => [
                        'label' => $s->customer?->school?->name ?? '—',
                        'sub' => $s->cancellation_reason ? Str::limit($s->cancellation_reason, 80) : 'ביטול מנוי',
                        'amount' => $money && $s->cancellation_credit ? (float) $s->cancellation_credit : null,
                        'date' => $s->cancelled_at,
                        'url' => route('customer-detail', ['customer' => $s->customer_id, 'tab' => 'subscription']),
                        'badge' => 'בוטל',
                        'badgeClass' => 'badge-error',
                    ]);

                return ['title' => "ביטולי מנוי · {$periodLabel}", 'rows' => $rows, 'pageUrl' => null, 'pageLabel' => null, 'total' => null];

            case 'program':
                $program = Program::find((int) $arg);
                if (! $program) {
                    return null;
                }
                $rows = collect();
                if ($user->hasPermission('customers', 'view')) {
                    $rows = Deal::withItem($program)->needsHandling()->whereBetween('purchased_at', [$start, $end])
                        ->whereHas('status', fn (Builder $s) => $s->where('name', '!=', Deal::CANCELLED_STATUS_NAME))
                        ->with(['customer.school', 'items'])->orderByDesc('purchased_at')->get()
                        ->map(fn (Deal $d) => array_merge($dealRow($d, $money ? (float) $d->items->where('program_id', $program->id)->sum('amount') : null, null, 'רכשה', 'badge-success'), ['date' => $d->purchased_at]));
                }
                if ($user->hasPermission('leads', 'view')) {
                    $leadIds = DB::table('lead_program')->where('program_id', $program->id)->whereBetween('created_at', [$start, $end])->pluck('lead_id');
                    $rows = $rows->merge($this->leadsQuery($user)->whereIn('id', $leadIds)->with(['school', 'status'])->get()->map(fn (Lead $l) => [
                        'label' => $l->school?->name ?? $l->email ?? '—',
                        'sub' => $l->status?->name ?? '',
                        'amount' => null,
                        'date' => $l->created_at,
                        'url' => route('lead-detail', $l),
                        'badge' => 'התעניינה',
                        'badgeClass' => 'badge-info',
                    ]));
                }

                return ['title' => "\"{$program->name}\" · {$periodLabel}", 'rows' => $rows->values(), 'pageUrl' => null, 'pageLabel' => null, 'total' => null];
        }

        return null;
    }
}
