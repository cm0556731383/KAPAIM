<?php

use App\Concerns\Notifies;
use App\Models\Payment;
use App\Models\Receipt;
use App\Services\ActivityLogger;
use App\Services\DashboardMetrics;
use App\Services\DashboardSummary;
use App\Services\Integrations\ExternalOperationRunner;
use App\Services\Integrations\SummitClient;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Build-plan 15 — מסך הבית / דשבורד (US-019, FR-2.16). A pure aggregation
 * layer over stages 4-11 — every number/row below comes straight from
 * App\Services\DashboardSummary, which also carries the build-plan 13/14
 * permission scoping (FR-7.3): a leads.view-only user sees only their own
 * lead-related items here, and none of the financial/collections/materials
 * sections at all — see that service's docblock.
 */
new
#[Layout('layouts.app', ['title' => 'מסך הבית — כפיים', 'hideUserBar' => true])]
class extends Component
{
    use Notifies;

    /** Without the dashboard's view permission, land on the first page this user may open. */
    public function mount()
    {
        $user = auth()->user();

        if (! $user->can('dashboard.view')) {
            $url = \App\Support\PagePermissions::firstViewableUrl($user);
            abort_unless($url, 403);

            return $this->redirect($url);
        }
    }

    #[Computed]
    public function canSeeLeadItems(): bool
    {
        $user = auth()->user();

        return $user->can('leads.view');
    }

    #[Computed]
    public function canSeeFinancials(): bool
    {
        return auth()->user()->can('payments.view');
    }

    /** Checks whose due date has come and that aren't marked cleared yet — the "issue its receipt?" reminder. */
    #[Computed]
    public function dueChecks()
    {
        if (! $this->canSeeFinancials) {
            return collect();
        }

        return Payment::checksDue()->with(['deal.customer.school', 'deal.documents'])->get();
    }

    /**
     * The reminder's answer: the check cleared — marked so (FR-4.28) and its
     * receipt issued, SUMIT emailing it to the customer.
     */
    public function clearCheck(int $paymentId, ActivityLogger $activityLogger, ExternalOperationRunner $runner, SummitClient $summit): void
    {
        abort_unless($this->canSeeFinancials, 403);

        $payment = Payment::checksDue()->findOrFail($paymentId);
        $deal = $payment->deal;

        try {
            $payment->markCleared();
        } catch (\RuntimeException $e) {
            $this->notifyWarning($e->getMessage());

            return;
        }

        $activityLogger->log('payment.check_cleared', "צ'ק בסך ₪{$payment->amount} נפרע עבור עסקה #{$deal->id}", [
            'deal_id' => $deal->id, 'customer_id' => $deal->customer_id, 'metadata' => ['payment_id' => $payment->id],
        ]);
        unset($this->dueChecks);

        if (! $deal->issuedInvoice()) {
            $this->notifyInfo("הצ'ק סומן כנפרע. לעסקה טרם הופקה חשבונית — הקבלה תופק מכרטיס העסקה אחרי הפקתה.");

            return;
        }

        try {
            Receipt::issueFor($deal, $payment->fresh(), $runner, $summit);
        } catch (\RuntimeException $e) {
            $this->notifyWarning("הצ'ק סומן כנפרע, אך הקבלה לא הופקה: {$e->getMessage()}");

            return;
        }

        $this->notifySuccess("הצ'ק סומן כנפרע והקבלה נשלחה ללקוחה.");
    }

    /** "Not yet" — the check stays uncleared; the reminder comes back tomorrow. */
    public function snoozeCheck(int $paymentId): void
    {
        $snoozed = session('snoozed_checks', []);
        $snoozed[$paymentId] = today()->toDateString();
        session(['snoozed_checks' => $snoozed]);
        unset($this->dueChecks);
    }

    public function isSnoozed(int $paymentId): bool
    {
        return (session('snoozed_checks', [])[$paymentId] ?? null) === today()->toDateString();
    }

    /**
     * Quotes a lead confirmed online — the lead converted and its deal opened
     * on its own (Document::confirm()) — with whether the order form and
     * contract then went out, until someone marks the notice handled.
     */
    #[Computed]
    public function confirmedLeadQuotes()
    {
        $user = auth()->user();

        return $user->can('leads.view') || $user->can('deals.view')
            ? \App\Models\Document::unnoticedConfirmedLeadQuotes()
            : collect();
    }

    public function markQuoteNoticed(int $documentId): void
    {
        \App\Models\Document::whereKey($documentId)->whereNotNull('lead_id')->whereNull('confirmation_noticed_at')
            ->update(['confirmation_noticed_at' => now()]);
        unset($this->confirmedLeadQuotes);
    }

    // ===== dashboard (2026-12-22) =====

    /** DashboardMetrics::PERIODS key; custom uses $from/$to (Y-m-d). */
    #[Url(except: 'month')]
    public string $period = 'month';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    /** Programs picked for the programs panel — empty = the busiest in the period. */
    public array $pickedPrograms = [];

    /** The figure whose records are open in the drill-down window, e.g. "balance:overdue". */
    public ?string $drillKey = null;

    public function setPeriod(string $period): void
    {
        $this->period = array_key_exists($period, DashboardMetrics::PERIODS) ? $period : 'month';
        if ($this->period === 'custom' && $this->from === '') {
            $this->from = now()->startOfMonth()->toDateString();
            $this->to = now()->toDateString();
        }
        $this->resetDashboard();
    }

    public function updatedFrom(): void
    {
        $this->resetDashboard();
    }

    public function updatedTo(): void
    {
        $this->resetDashboard();
    }

    public function updatedPickedPrograms(): void
    {
        $this->pickedPrograms = array_values(array_slice(array_filter($this->pickedPrograms), 0, 8));
        unset($this->programStats);
    }

    public function openDrill(string $key): void
    {
        $this->drillKey = $key;
    }

    public function closeDrill(): void
    {
        $this->drillKey = null;
    }

    private function resetDashboard(): void
    {
        unset($this->range, $this->sales, $this->received, $this->leadStats, $this->subscriptionStats, $this->programStats);
    }

    private function metrics(): DashboardMetrics
    {
        return app(DashboardMetrics::class);
    }

    /** @return array{0: \Carbon\CarbonImmutable, 1: \Carbon\CarbonImmutable, 2: string} */
    #[Computed]
    public function range(): array
    {
        return DashboardMetrics::periodRange($this->period, $this->from, $this->to);
    }

    #[Computed]
    public function sales(): array
    {
        return $this->metrics()->sales(auth()->user(), $this->range[0], $this->range[1]);
    }

    #[Computed]
    public function received(): array
    {
        return $this->metrics()->received(auth()->user(), $this->range[0], $this->range[1]);
    }

    #[Computed]
    public function balance(): array
    {
        return $this->metrics()->balance(auth()->user());
    }

    #[Computed]
    public function leadStats(): array
    {
        return $this->metrics()->leads(auth()->user(), $this->range[0], $this->range[1]);
    }

    #[Computed]
    public function followUpsDueCount(): int
    {
        return app(DashboardSummary::class)->followUpsDueTodayCount(auth()->user());
    }

    #[Computed]
    public function awaitingCallbackCount(): int
    {
        return app(DashboardSummary::class)->awaitingCallbackCount(auth()->user());
    }

    #[Computed]
    public function overdueTasksCount(): int
    {
        return $this->metrics()->overdueTasksQuery(auth()->user())->count();
    }

    #[Computed]
    public function dealsByStatus()
    {
        return $this->metrics()->dealsByStatus(auth()->user());
    }

    #[Computed]
    public function subscriptionStats(): ?array
    {
        return $this->metrics()->subscriptions(auth()->user(), $this->range[0], $this->range[1]);
    }

    #[Computed]
    public function programStats()
    {
        return $this->metrics()->programStats(auth()->user(), $this->range[0], $this->range[1], $this->pickedPrograms);
    }

    #[Computed]
    public function programOptions()
    {
        return \App\Models\Program::orderBy('name')->get(['id', 'name', 'is_active']);
    }

    /** Open items, the overdue ones first. */
    #[Computed]
    public function attentionItems()
    {
        $order = ['badge-error' => 0, 'badge-warning' => 1, 'badge-primary' => 2, 'badge-info' => 3];

        return app(DashboardSummary::class)->attentionItems(auth()->user())
            // Alerts live in the bell now.
            ->reject(fn ($item) => in_array($item['badge'], ['כשל', 'לבדיקה'], true))
            ->sortBy(fn ($item) => $order[$item['badgeClass']] ?? 9)
            ->values();
    }

    #[Computed]
    public function drill(): ?array
    {
        return $this->drillKey
            ? $this->metrics()->drill(auth()->user(), $this->drillKey, $this->range[0], $this->range[1], $this->range[2])
            : null;
    }
};
?>

<div class="home">
    @php
        $dueChecks = $this->dueChecks->reject(fn ($p) => $this->isSnoozed($p->id));
        $openCount = $this->attentionItems->count() + $dueChecks->count();
        $fmt = fn ($n) => '₪'.number_format((float) $n, 0);
    @endphp

    {{-- The day's greeting, on the logo's own mark (the "כ" ring and its arcs). --}}
    <section class="home-hero">
        <svg class="home-hero-mark" viewBox="0 0 240 240" aria-hidden="true" focusable="false">
            <path class="arc arc-outer" d="M 120 12 A 108 108 0 1 1 26 174" />
            <path class="arc arc-inner" d="M 196 58 A 92 92 0 0 1 64 192" />
            <path class="ring" d="M 82 66 A 62 62 0 1 1 82 174" />
            <circle class="dot" cx="120" cy="120" r="13" />
        </svg>
        <div class="home-hero-user">
            @include('partials.top-tools')
            <span>{{ auth()->user()->role?->name }}</span>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit"><svg aria-hidden="true"><use href="#icon-logout"></use></svg>יציאה</button>
            </form>
        </div>
        <div class="home-hero-text">
            <p class="home-hero-date">{{ now()->locale('he')->dayName === 'שבת' ? 'שבת' : 'יום '.now()->locale('he')->dayName }}, {{ \App\Services\HebrewCalendar::dateLabel(now()) }} <span class="ltr-num">({{ now()->format('d/m/Y') }})</span></p>
            <h1>שלום, {{ auth()->user()->name }}</h1>
            <p class="home-hero-summary">
                @if ($openCount === 0)
                    אין היום פריטים שמחכים לטיפול.
                @elseif ($openCount === 1)
                    פריט אחד מחכה לטיפול היום.
                @else
                    <span class="ltr-num">{{ $openCount }}</span> פריטים מחכים לטיפול היום.
                @endif
            </p>
            @if ($this->canSeeLeadItems)
                <a href="{{ route('leads') }}" class="btn home-hero-cta">+ ליד חדש</a>
            @endif
        </div>
    </section>

    @if ($dueChecks->isNotEmpty())
        {{-- Reminder: a check's due date has come — has it cleared? Then issue its receipt. --}}
        <div class="card check-reminder" role="alert">
            <h3>צ'קים לפירעון — להפיק קבלה?</h3>
            <p class="pay-note" style="margin:-8px 0 var(--sp-md)">הגיע מועד הפירעון של {{ $dueChecks->count() === 1 ? "הצ'ק הבא" : "הצ'קים הבאים" }}. אם הכסף נכנס לחשבון — סמני כנפרע, והקבלה תופק ותישלח ללקוחה.</p>
            @foreach ($dueChecks as $check)
                <div class="check-reminder-row" wire:key="due-check-{{ $check->id }}">
                    <div>
                        <a href="{{ route('deal-detail', $check->deal) }}" style="font-weight:600">{{ $check->deal->customer->school?->name ?? '—' }}</a>
                        <div class="pay-note ltr-num">
                            צ'ק{{ $check->check_number ? " מס' {$check->check_number}" : '' }} ·
                            ₪{{ number_format((float) $check->amount, 0) }} ·
                            פירעון {{ $check->check_due_date->format('d/m/Y') }}{{ $check->check_due_date->isToday() ? ' (היום)' : '' }}
                        </div>
                        @if ($check->checkBankLabel())
                            <div class="pay-note">{{ $check->checkBankLabel() }}</div>
                        @endif
                    </div>
                    <div style="display:flex; gap:6px; flex-wrap:wrap">
                        <button type="button" wire:click="clearCheck({{ $check->id }})" wire:loading.attr="disabled" class="btn btn-primary btn-sm">נפרע — הפקת קבלה</button>
                        <button type="button" wire:click="snoozeCheck({{ $check->id }})" class="btn btn-ghost btn-sm">עדיין לא — להזכיר מחר</button>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    @if ($this->confirmedLeadQuotes->isNotEmpty())
        {{-- A lead confirmed her quote: she's a customer now, with a deal — and the order form + contract went out (or didn't). --}}
        <div class="card check-reminder" role="status">
            <h3>הצעות מחיר שאושרו</h3>
            <p class="pay-note" style="margin:-8px 0 var(--sp-md)">הליד הומר אוטומטית ללקוחה ונפתחה עבורה עסקה לפי ההצעה. טופס ההזמנה והחוזה נשלחים אליה אוטומטית במייל אחד.</p>
            @foreach ($this->confirmedLeadQuotes as $quote)
                @php $followUpSent = $quote->lead_offer['follow_up_sent'] ?? null; @endphp
                <div class="check-reminder-row" wire:key="confirmed-quote-{{ $quote->id }}">
                    <div>
                        <a href="{{ route('deal-detail', $quote->deal) }}" style="font-weight:600">{{ $quote->deal->customer?->school?->name ?? '—' }}</a>
                        <div class="pay-note">
                            אישרה את הצעת המחיר ל{{ $quote->deal->itemsLabel() }}
                            · ₪<span class="ltr-num">{{ number_format((float) $quote->deal->agreed_amount, 0) }}</span>
                            · <span class="ltr-num">{{ $quote->confirmed_at->format('d/m/Y H:i') }}</span>
                        </div>
                        @if ($quote->isAwaitingDataApproval())
                            <div class="pay-note" style="color:var(--color-warning)">לקוחה קיימת עם נתונים חדשים — טופס ההזמנה והחוזה ממתינים לאישור בכרטיס העסקה.</div>
                        @elseif ($followUpSent)
                            <div class="pay-note" style="color:var(--color-success)">✓ טופס ההזמנה והחוזה נשלחו אליה במייל אחד.</div>
                        @elseif ($followUpSent === false)
                            <div class="pay-note" style="color:var(--color-error)">טופס ההזמנה והחוזה לא נשלחו: {{ $quote->lead_offer['follow_up_error'] ?? '' }} יש לשלוח אותם מכרטיס העסקה.</div>
                        @endif
                    </div>
                    <div style="display:flex; gap:6px; flex-wrap:wrap">
                        <a href="{{ route('deal-detail', $quote->deal) }}" class="btn btn-primary btn-sm">לעסקה</a>
                        <button type="button" wire:click="markQuoteNoticed({{ $quote->id }})" class="btn btn-ghost btn-sm">סימון כטופל</button>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- Period: drives sales, money in, leads, cancellations and programs. --}}
    <section class="dash-period" aria-label="תקופה">
        <div class="dash-period-chips" role="group" aria-label="בחירת תקופה">
            @foreach (\App\Services\DashboardMetrics::PERIODS as $key => $label)
                <button type="button" wire:click="setPeriod('{{ $key }}')" class="{{ $period === $key ? 'is-on' : '' }}" aria-pressed="{{ $period === $key ? 'true' : 'false' }}">{{ $label }}</button>
            @endforeach
        </div>
        @if ($period === 'custom')
            <div class="dash-period-dates">
                <label>מ־<input type="date" wire:model.live="from"></label>
                <label>עד <input type="date" wire:model.live="to"></label>
            </div>
        @endif
        <span class="dash-period-label ltr-num" wire:loading.class="is-loading">{{ $this->range[2] }}</span>
    </section>

    @if ($this->canSeeFinancials)
        @php
            $b = $this->balance;
            $parts = [
                ['key' => 'overdue', 'label' => 'באיחור — לתזכר', 'amount' => $b['overdue'], 'count' => $b['overdueCount']],
                ['key' => 'upcoming', 'label' => 'טרם הגיע המועד', 'amount' => $b['upcoming'], 'count' => $b['upcomingCount']],
                ['key' => 'covered', 'label' => "מכוסה: צ'קים והוראות קבע", 'amount' => $b['covered'], 'count' => $b['coveredCount']],
            ];
        @endphp
        {{-- The money band: what was sold, what came in, what's still out there — and how that balance splits. --}}
        <section class="money-band" aria-label="כספים">
            <div class="money-figures">
                <button type="button" class="money-fig" wire:click="openDrill('sales')">
                    <span class="money-fig-label">מכירות בתקופה</span>
                    <span class="money-fig-num ltr-num">{{ $fmt($this->sales['amount']) }}</span>
                    <span class="money-fig-sub">{{ $this->sales['count'] }} עסקאות</span>
                </button>
                <button type="button" class="money-fig" wire:click="openDrill('received')">
                    <span class="money-fig-label">התקבל בפועל</span>
                    <span class="money-fig-num ltr-num">{{ $fmt($this->received['amount']) }}</span>
                    <span class="money-fig-sub">{{ $this->received['count'] }} תשלומים</span>
                </button>
                <button type="button" class="money-fig is-balance" wire:click="openDrill('balance:all')">
                    <span class="money-fig-label">יתרת גבייה כוללת</span>
                    <span class="money-fig-num ltr-num">{{ $fmt($b['total']) }}</span>
                    <span class="money-fig-sub">נכון להיום</span>
                </button>
            </div>

            <div class="money-split">
                <div class="money-bar" role="img" aria-label="חלוקת יתרת הגבייה">
                    @foreach ($parts as $part)
                        @if ($part['amount'] > 0)
                            <span class="seg seg-{{ $part['key'] }}" style="flex-grow: {{ round($part['amount'] / max($b['total'], 1) * 1000) }}"></span>
                        @endif
                    @endforeach
                    @if ($b['total'] <= 0)
                        <span class="seg seg-empty"></span>
                    @endif
                </div>
                <div class="money-legend">
                    @foreach ($parts as $part)
                        <button type="button" class="legend-item legend-{{ $part['key'] }}" wire:click="openDrill('balance:{{ $part['key'] }}')">
                            <span class="legend-dot" aria-hidden="true"></span>
                            <span class="legend-label">{{ $part['label'] }}</span>
                            <span class="legend-num ltr-num">{{ $fmt($part['amount']) }}</span>
                            <span class="legend-count">{{ $part['count'] }} עסקאות</span>
                        </button>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- Counts to act on. Each opens its records. --}}
    <div class="dash-tiles">
        @if ($this->canSeeLeadItems)
            <button type="button" class="tile" wire:click="openDrill('leads_new')">
                <span class="tile-num">{{ $this->leadStats['new'] }}</span>
                <span class="tile-label">לידים חדשים בתקופה</span>
            </button>
            <button type="button" class="tile" wire:click="openDrill('leads_open')">
                <span class="tile-num">{{ $this->leadStats['open'] }}</span>
                <span class="tile-label">לידים פתוחים</span>
                @if ($this->awaitingCallbackCount)
                    <span class="tile-note">{{ $this->awaitingCallbackCount }} ממתינות לשיחה חוזרת</span>
                @endif
            </button>
            <button type="button" class="tile" wire:click="openDrill('leads_converted')">
                <span class="tile-num">{{ $this->leadStats['converted'] }}</span>
                <span class="tile-label">הפכו ללקוחות בתקופה</span>
            </button>
            <button type="button" class="tile {{ $this->followUpsDueCount ? 'is-warn' : '' }}" wire:click="openDrill('followups')">
                <span class="tile-num">{{ $this->followUpsDueCount }}</span>
                <span class="tile-label">Follow Up להיום</span>
            </button>
        @endif
        <button type="button" class="tile {{ $this->overdueTasksCount ? 'is-alert' : '' }}" wire:click="openDrill('tasks_overdue')">
            <span class="tile-num">{{ $this->overdueTasksCount }}</span>
            <span class="tile-label">משימות שעבר מועדן</span>
        </button>
        @foreach ($this->dealsByStatus as $status)
            <button type="button" class="tile" wire:click="openDrill('deal_status:{{ $status['id'] }}')">
                <span class="tile-num">{{ $status['count'] }}</span>
                <span class="tile-label">עסקאות "{{ $status['name'] }}"</span>
            </button>
        @endforeach
    </div>

    <div class="dash-cols">
        <div class="card dash-tasks">
            <h3>ממתין לטיפול <span class="count-pill ltr-num">{{ $this->attentionItems->count() }}</span></h3>
            @forelse ($this->attentionItems as $item)
                <a class="list-item attention-item {{ $item['badgeClass'] }}-mark" href="{{ $item['url'] }}" style="text-decoration:none; color:inherit">
                    <div>
                        <div>{{ $item['label'] }}</div>
                        <div class="who">{{ $item['subtitle'] }}</div>
                    </div>
                    <span class="badge {{ $item['badgeClass'] }}">{{ $item['badge'] }}</span>
                </a>
            @empty
                <div class="empty-state">אין כרגע משימות פתוחות.</div>
            @endforelse
        </div>

        @if ($this->subscriptionStats)
            @php $sub = $this->subscriptionStats; $supplyPct = $sub['active'] ? round($sub['onTrack'] / $sub['active'] * 100) : 100; @endphp
            <div class="card dash-subs">
                <h3>מנויות</h3>
                <div class="subs-grid">
                    <button type="button" class="subs-fig" wire:click="openDrill('subs_active')">
                        <span class="subs-num">{{ $sub['active'] }}</span>
                        <span>פעילות</span>
                    </button>
                    <button type="button" class="subs-fig {{ $sub['cancelled'] ? 'is-alert' : '' }}" wire:click="openDrill('subs_cancelled')">
                        <span class="subs-num">{{ $sub['cancelled'] }}</span>
                        <span>ביטולים בתקופה</span>
                    </button>
                </div>
                <button type="button" class="supply" wire:click="openDrill('{{ $sub['behind'] ? 'subs_behind' : 'subs_active' }}')">
                    <span class="supply-ring" style="--pct: {{ $supplyPct }}" aria-hidden="true"><span class="ltr-num">{{ $supplyPct }}%</span></span>
                    <span class="supply-text">
                        <strong>אספקת התוכנית החודשית · {{ $sub['month'] }}</strong>
                        <span>{{ $sub['onTrack'] }} מנויות קיבלו את התוכנית בזמן{{ $sub['behind'] ? ', '.$sub['behind'].' בפיגור' : '' }}</span>
                        <span>{{ $sub['suppliedThisMonth'] }} תוכניות סומנו כנשלחו החודש</span>
                    </span>
                </button>
            </div>
        @endif
    </div>

    @if ($this->programStats->isNotEmpty() || $this->programOptions->isNotEmpty())
        @php $maxProgram = max(1, $this->programStats->max(fn ($r) => max($r['deals'], $r['interested'])) ?? 1); @endphp
        <div class="card dash-programs">
            <div class="dash-programs-head">
                <h3>מכירות והתעניינות לפי תוכניות</h3>
                <div x-data="{ open: false }" class="program-picker" @click.outside="open = false">
                    <button type="button" class="btn btn-ghost btn-sm" @click="open = ! open">{{ $pickedPrograms ? 'תוכניות שנבחרו ('.count($pickedPrograms).')' : 'בחירת תוכניות' }}</button>
                    <div class="program-picker-panel" x-show="open" x-cloak style="display:none">
                        @foreach ($this->programOptions as $option)
                            <label><input type="checkbox" value="{{ $option->id }}" wire:model.live="pickedPrograms"> {{ $option->name }}</label>
                        @endforeach
                        @if ($pickedPrograms)
                            <button type="button" class="btn btn-ghost btn-sm" wire:click="$set('pickedPrograms', [])">ניקוי — להציג את הפעילות ביותר</button>
                        @endif
                    </div>
                </div>
            </div>
            <div class="program-rows">
                @foreach ($this->programStats as $row)
                    <button type="button" class="program-row" wire:click="openDrill('program:{{ $row['program']->id }}')" wire:key="prog-{{ $row['program']->id }}">
                        <span class="program-name">{{ $row['program']->name }}</span>
                        <span class="program-bars">
                            @if ($row['deals'])<span class="pbar pbar-sold" style="width: {{ $row['deals'] / $maxProgram * 100 }}%"></span>@endif
                            @if ($row['interested'])<span class="pbar pbar-int" style="width: {{ $row['interested'] / $maxProgram * 100 }}%"></span>@endif
                        </span>
                        <span class="program-nums">
                            <span><b>{{ $row['deals'] }}</b> נמכרו</span>
                            <span><b>{{ $row['interested'] }}</b> התעניינו</span>
                            @if ($this->canSeeFinancials && $row['amount'] > 0)
                                <span class="ltr-num">{{ $fmt($row['amount']) }}</span>
                            @endif
                        </span>
                    </button>
                @endforeach
            </div>
        </div>
    @endif

    {{-- Drill-down: the records behind the figure just clicked. --}}
    @if ($drillKey && ($drill = $this->drill))
        <div class="modal-overlay" wire:click.self="closeDrill" x-data @keydown.escape.window="$wire.closeDrill()">
            <div class="modal-panel drill-panel" role="dialog" aria-modal="true" aria-label="{{ $drill['title'] }}">
                <div class="modal-header">
                    <h2>{{ $drill['title'] }}</h2>
                    <button type="button" class="modal-close" wire:click="closeDrill" aria-label="סגירה">&times;</button>
                </div>
                <div class="drill-meta">
                    <span>{{ $drill['rows']->count() }} רשומות</span>
                    @if ($drill['total'] !== null)
                        <span class="ltr-num drill-total">{{ $fmt($drill['total']) }}</span>
                    @endif
                    @if ($drill['pageUrl'])
                        <a href="{{ $drill['pageUrl'] }}" class="btn btn-ghost btn-sm">{{ $drill['pageLabel'] }}</a>
                    @endif
                </div>
                <div class="drill-rows">
                    @forelse ($drill['rows'] as $row)
                        <a href="{{ $row['url'] }}" class="drill-row">
                            <span class="drill-main">
                                <span class="drill-label">{{ $row['label'] }}</span>
                                @if ($row['sub'])<span class="drill-sub">{{ $row['sub'] }}</span>@endif
                            </span>
                            @if ($row['date'])<span class="drill-date ltr-num">{{ \Illuminate\Support\Carbon::parse($row['date'])->format('d/m/Y') }}</span>@endif
                            @if ($row['badge'])<span class="badge {{ $row['badgeClass'] }}">{{ $row['badge'] }}</span>@endif
                            @if ($row['amount'] !== null)<span class="drill-amount ltr-num">{{ $fmt($row['amount']) }}</span>@endif
                        </a>
                    @empty
                        <div class="empty-state">אין רשומות לתקופה הזו.</div>
                    @endforelse
                </div>
            </div>
        </div>
    @endif
</div>
