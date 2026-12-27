<?php

use App\Models\Deal;
use App\Models\Payment;
use App\Models\PaymentLink;
use App\Models\Task;
use App\Services\RevenueReport;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Build-plan 08 — מסך גבייה ותשלומים (docs/storyboard/collections.html).
 * Read-only overview, live: every deal still owing money that was sent an
 * invoice or a payment link — whatever its status — with its open
 * collection TASK's due date if it has one (task_type = 'collection',
 * created/renewed/closed by App\Console\Commands\ProcessCollectionTasks)
 * and a direct link into the deal (FR-2.16), plus every check payment
 * still awaiting clearance. All actual
 * actions — recording a payment, marking a check cleared, issuing a receipt
 * — happen on the deal's own card (⚡deal-detail.blade.php).
 */
new
#[Layout('layouts.app', ['title' => 'גבייה ותשלומים — כפיים'])]
class extends Component
{
    /** A row's state, by which the page is filtered — deals first, then checks. */
    public const DEAL_STATUSES = ['overdue' => 'באיחור', 'due' => 'לגבייה', 'waiting' => 'טרם הגיע המועד'];

    public const CHECK_STATUSES = ['check_due' => 'הגיע מועד הפירעון', 'check_waiting' => 'ממתין לפירעון'];

    // ===== סינון ===== (each filter takes several values — nothing ticked means all; they apply to both tables)
    public array $filterCustomerIds = [];
    /** "2026-12": a deal's expected payment month, a check's due month. */
    public array $filterMonths = [];
    /** Keys of DEAL_STATUSES / CHECK_STATUSES. */
    public array $filterStatuses = [];
    /** payment_methods ids, or "none". */
    public array $filterMethodIds = [];

    public function clearFilters(): void
    {
        $this->reset('filterCustomerIds', 'filterMonths', 'filterStatuses', 'filterMethodIds');
    }

    public function hasFilters(): bool
    {
        return (bool) ($this->filterCustomerIds || $this->filterMonths || $this->filterStatuses || $this->filterMethodIds);
    }

    private function matchesFilters(object $row): bool
    {
        $in = fn (array $ticked, mixed $value) => $ticked === [] || in_array((string) $value, array_map('strval', $ticked), true);

        return $in($this->filterCustomerIds, $row->customer?->id)
            && $in($this->filterMonths, $row->date?->format('Y-m'))
            && $in($this->filterStatuses, $row->status)
            && $in($this->filterMethodIds, $row->method?->id ?? 'none');
    }

    public function mount(): void
    {
        abort_unless(auth()->user()->can('payments.view'), 403);
    }

    /** Deals sent an invoice or a payment link that still have a balance, by school name (א-ב). */
    #[Computed]
    public function allAwaitingPayment()
    {
        $deals = Deal::whereHas('status', fn ($q) => $q->whereNotIn('name', [Deal::PAID_STATUS_NAME, Deal::CANCELLED_STATUS_NAME]))
            ->where(fn ($q) => $q
                ->whereHas('documents', fn ($d) => $d->where('document_type', 'invoice')->whereNotNull('sent_at'))
                ->orWhereHas('paymentLinks', fn ($l) => $l->where('status', PaymentLink::STATUS_PENDING)))
            ->with(['customer.school', 'paymentMethod', 'payments', 'paymentLinks'])
            ->get()
            // Checks already received cover their part — not a debt to chase.
            ->filter(fn (Deal $deal) => $deal->uncoveredBalance() > 0);

        $tasks = Task::where('task_type', 'collection')->where('status', \App\Models\Task::STATUS_OPEN)
            ->whereIn('deal_id', $deals->pluck('id'))
            ->get()
            ->keyBy('deal_id');

        return $deals->map(function (Deal $deal) use ($tasks) {
            $invoice = $deal->issuedInvoice();
            $link = $deal->paymentLinks->where('status', PaymentLink::STATUS_PENDING)->sortByDesc('id')->first();

            $task = $tasks->get($deal->id);
            $expected = $deal->expected_payment_date ?? $deal->purchased_at;

            return (object) [
                'deal' => $deal,
                'customer' => $deal->customer,
                'method' => $deal->paymentMethod,
                'date' => $expected,
                'status' => match (true) {
                    $expected?->isAfter(today()) || $task?->snoozed_until?->isAfter(today()) => 'waiting',
                    (bool) $task?->due_at?->lt(today()) => 'overdue',
                    default => 'due',
                },
                'invoiceSentAt' => $invoice?->sent_at,
                'link' => $link,
                'task' => $task,
                'atRisk' => $deal->paymentRisk() !== null,
                'since' => collect([$invoice?->sent_at, $link?->created_at])->filter()->min(),
            ];
        })->sortBy(fn ($row) => $row->deal->customer?->school?->name ?? '', SORT_STRING)->values();
    }

    #[Computed]
    public function awaitingPayment()
    {
        return $this->allAwaitingPayment->filter($this->matchesFilters(...))->values();
    }

    #[Computed]
    public function allPendingChecks()
    {
        return Payment::whereHas('paymentMethod', fn ($q) => $q->where('type', 'check'))
            ->whereNull('cleared_date')
            ->with(['deal.customer.school', 'paymentMethod'])
            ->orderByRaw('check_due_date IS NULL')
            ->orderBy('check_due_date')
            ->orderBy('payment_date')
            ->get()
            ->sortBy(fn ($payment) => $payment->deal?->customer?->school?->name ?? '', SORT_STRING)
            ->map(fn (Payment $payment) => (object) [
                'payment' => $payment,
                'customer' => $payment->deal?->customer,
                'method' => $payment->paymentMethod,
                'date' => $payment->check_due_date ?? $payment->payment_date,
                'status' => $payment->isCheckDue() ? 'check_due' : 'check_waiting',
            ])
            ->values();
    }

    #[Computed]
    public function pendingChecks()
    {
        return $this->allPendingChecks->filter($this->matchesFilters(...))->values();
    }

    /** What the filters offer: only what's on the page. */
    private function allRows(): Collection
    {
        return collect($this->allAwaitingPayment)->concat($this->allPendingChecks);
    }

    #[Computed]
    public function customerOptions(): array
    {
        return $this->allRows()->pluck('customer')->filter()
            ->mapWithKeys(fn ($customer) => [$customer->id => $customer->school?->name ?? '—'])->sort()->all();
    }

    #[Computed]
    public function monthOptions(): array
    {
        return $this->allRows()->pluck('date')->filter()
            ->map(fn ($date) => $date->format('Y-m'))->unique()->sort()
            ->mapWithKeys(fn (string $month) => [$month => RevenueReport::MONTH_NAMES[(int) substr($month, 5)].' '.substr($month, 0, 4)])->all();
    }

    #[Computed]
    public function methodOptions(): array
    {
        $rows = $this->allRows();

        return $rows->pluck('method')->filter()->mapWithKeys(fn ($method) => [$method->id => $method->name])->sort()->all()
            + ($rows->contains(fn ($row) => ! $row->method) ? ['none' => 'לא נבחר'] : []);
    }

    #[Computed]
    public function totalOutstanding(): float
    {
        return (float) $this->awaitingPayment->sum(fn ($row) => $row->deal->uncoveredBalance());
    }
}
?>

<div>
    <div class="topbar">
        <div>
            <h1>גבייה ותשלומים</h1>
        </div>
    </div>

    <div class="filter-row">
        <x-multi-filter model="filterCustomerIds" label="לקוחה" all-label="כל הלקוחות" :selected="$filterCustomerIds" :options="$this->customerOptions" />
        <x-multi-filter model="filterMonths" label="חודש צפי תשלום / פירעון" all-label="כל החודשים" :selected="$filterMonths" :options="$this->monthOptions" />
        <x-multi-filter model="filterStatuses" label="סטטוס" all-label="כל הסטטוסים" :selected="$filterStatuses"
            :groups="['עסקאות' => $this::DEAL_STATUSES, 'צ\'קים' => $this::CHECK_STATUSES]" />
        <x-multi-filter model="filterMethodIds" label="אמצעי תשלום" all-label="כל אמצעי התשלום" :selected="$filterMethodIds" :options="$this->methodOptions" />
        @if ($this->hasFilters())
            <div style="align-self:flex-end"><button type="button" class="btn btn-ghost" wire:click="clearFilters">ניקוי הסינון</button></div>
        @endif
    </div>

    <div class="cols2" style="margin-bottom:var(--sp-lg)">
        <div class="card">
            <div class="field"><div class="k">סך פתוח לגבייה</div><div class="v ltr-num" style="color:var(--color-error); font-size:var(--fs-h2)">₪{{ number_format($this->totalOutstanding, 0) }}</div></div>
        </div>
        <div class="card">
            <div class="field"><div class="k">עסקאות ממתינות לתשלום</div><div class="v" style="font-size:var(--fs-h2)">{{ $this->awaitingPayment->count() }}</div></div>
        </div>
    </div>

    <div class="card" style="margin-bottom:var(--sp-lg)">
        <h3>עסקאות ממתינות לתשלום</h3>
        @if ($this->awaitingPayment->isEmpty())
            <div class="empty-state">{{ $this->hasFilters() ? 'אין עסקאות התואמות לסינון.' : 'אין כרגע עסקאות הממתינות לתשלום.' }}</div>
        @else
            <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th>בית ספר</th><th>עסקה</th><th>סכום עסקה</th><th>שולם עד כה</th><th>יתרת חוב</th><th>אמצעי תשלום</th><th>נשלח ללקוחה</th><th>צפי תשלום</th><th>יעד גבייה</th><th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($this->awaitingPayment as $row)
                        @php $deal = $row->deal; @endphp
                        <tr class="row-link" onclick="location.href='{{ route('deal-detail', $deal) }}'">
                            <td>{{ $deal->customer->school?->name ?? '—' }}</td>
                            <td>
                                {{ $deal->itemsLabel() }}
                                @if ($row->atRisk)<div><span class="badge badge-warning">חשש לתשלום כפול או ביתר</span></div>@endif
                            </td>
                            <td class="ltr-num">₪{{ number_format((float) $deal->agreed_amount, 0) }}</td>
                            <td class="ltr-num">
                                ₪{{ number_format($deal->totalPaid(), 0) }}
                                @php $pendingChecks = $deal->pendingChecks(); @endphp
                                @if ($pendingChecks->isNotEmpty())<div style="font-size:var(--fs-caption); color:var(--color-text-secondary)">+ ₪{{ number_format($pendingChecks->sum('amount'), 0) }} בצ'קים שטרם נפרעו</div>@endif
                            </td>
                            <td class="ltr-num" style="color:var(--color-error); font-weight:700">₪{{ number_format($deal->uncoveredBalance(), 0) }}</td>
                            <td>{{ $deal->paymentMethod?->name ?? '—' }}</td>
                            <td>
                                @if ($row->invoiceSentAt)<div>חשבונית · <span class="ltr-num">{{ $row->invoiceSentAt->format('d/m/Y') }}</span></div>@endif
                                @if ($row->link)<div>קישור תשלום · <span class="ltr-num">{{ $row->link->created_at->format('d/m/Y') }}</span>@if ($row->link->isExpired()) <span class="badge badge-error">פג תוקף</span>@endif</div>@endif
                            </td>
                            <td><div class="ltr-num">{{ $row->date?->format('d/m/Y') ?? '—' }}</div><span class="badge {{ ['overdue' => 'badge-error', 'due' => 'badge-warning', 'waiting' => 'badge-info'][$row->status] }}">{{ $this::DEAL_STATUSES[$row->status] }}</span></td>
                            <td class="ltr-num">{{ $row->task?->due_at?->format('d/m/Y') ?? '—' }}</td>
                            <td><a href="{{ route('deal-detail', $deal) }}" class="btn btn-secondary btn-sm" onclick="event.stopPropagation()">רישום תשלום</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
        @endif
    </div>

    <div class="card">
        <h3>צ'קים במעקב</h3>
        @if ($this->pendingChecks->isEmpty())
            <div class="empty-state">{{ $this->hasFilters() ? 'אין צ\'קים התואמים לסינון.' : 'אין כרגע צ\'קים הממתינים לפירעון.' }}</div>
        @else
            <div class="table-scroll">
            <table>
                <thead><tr><th>לקוחה</th><th>עסקה</th><th>מס' צ'ק</th><th>סכום</th><th>תאריך פירעון</th><th>התקבל</th><th>סטטוס</th></tr></thead>
                <tbody>
                    @foreach ($this->pendingChecks as $row)
                        @php $payment = $row->payment; @endphp
                        <tr>
                            <td>{{ $payment->deal->customer->school?->name ?? '—' }}</td>
                            <td><a href="{{ route('deal-detail', $payment->deal) }}">{{ $payment->deal->itemsLabel() }}</a></td>
                            <td class="ltr-num">
                                {{ $payment->check_number ?? '—' }}
                                @if ($payment->checkBankLabel())<div style="font-size:var(--fs-caption); color:var(--color-text-secondary)">{{ $payment->checkBankLabel() }}</div>@endif
                            </td>
                            <td class="ltr-num">₪{{ number_format((float) $payment->amount, 0) }}</td>
                            <td class="ltr-num">{{ $payment->check_due_date?->format('d/m/Y') ?? '—' }}</td>
                            <td class="ltr-num">{{ $payment->payment_date?->format('d/m/Y') }}</td>
                            <td><span class="badge {{ $row->status === 'check_due' ? 'badge-error' : 'badge-warning' }}">{{ $this::CHECK_STATUSES[$row->status] }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
        @endif
    </div>
</div>
