<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Build-plan 05: a CUSTOMER is created exclusively by converting a LEAD
 * (FR-2.3, FR-8.2) — see Lead::convertToCustomer() below, which is the only
 * place a Customer row is ever created. Customers are never deleted
 * (FR-2.4/FR-8.3): no SoftDeletes trait, no delete route/action anywhere.
 *
 * FR-2.2: a branch of an education network is its own customer card even
 * when billing is centralized at the network level — that's an operational
 * rule, not a schema one; each branch simply has its own School/Lead row
 * and therefore converts to its own Customer row here.
 */
#[Fillable(['school_id', 'lead_id', 'status_id', 'converted_at', 'imported_at'])]
class Customer extends Model
{
    use HasFactory;

    public const DEFAULT_STATUS_NAME = 'פעילה';

    private const BADGE_CLASSES = [
        'פעילה' => 'badge-success',
        'לא פעילה' => 'badge-neutral',
    ];

    protected function casts(): array
    {
        return [
            'converted_at' => 'datetime',
            // Set when the customer came from an Excel import; the dashboard leaves her out.
            'imported_at' => 'datetime',
        ];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /** New inquiries of this customer tracked as leads (Lead::openForReturningCustomer()), open or joined. */
    public function returningLeads(): HasMany
    {
        return $this->hasMany(Lead::class, 'returning_customer_id');
    }

    /** Every lead of this customer — the one it was converted from and its returning ones. */
    public function allLeadIds(): array
    {
        return array_values(array_filter([$this->lead_id, ...$this->returningLeads()->pluck('id')->all()]));
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(StatusDefinition::class, 'status_id');
    }

    /**
     * FR-2.5: contacts are keyed by customer_id once a school becomes a
     * customer (backfilled at conversion time — see
     * Lead::convertToCustomer()).
     */
    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    /**
     * Build-plan 06: every purchase for this customer is its own DEAL row —
     * see Deal::createForCustomer(), the only place one is ever created.
     */
    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }

    /**
     * Build-plan 09: every subscription this customer has ever had — see
     * Deal::openSubscriptionIfApplicable(), the only place one is ever
     * created. A customer may have more than one over time (FR-3.18: a
     * renewal is a brand-new deal, hence a brand-new subscription).
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * A former subscriber: no active subscription now, but one that ended or
     * was cancelled — the customers list's "מנויה לשעבר" and the mailing
     * list of the same name.
     */
    public function scopeFormerSubscribers(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->whereDoesntHave('subscriptions', fn ($sq) => $sq->whereHas('status', fn ($stq) => $stq->where('name', Subscription::ACTIVE_STATUS_NAME)))
            ->whereHas('subscriptions', fn ($sq) => $sq->whereHas('status', fn ($stq) => $stq->whereIn('name', [Subscription::ENDED_STATUS_NAME, Subscription::CANCELLED_STATUS_NAME])));
    }

    /**
     * Was subscribed and isn't now — eligible for a discount on a new deal
     * (2026-12-02), shown highlighted on the deal card and new-deal form.
     */
    /**
     * Programs this customer already bought (2026-12-10): a program line of a
     * deal that wasn't cancelled, a program inside a plain bundle on such a
     * deal, or a program chosen in her subscription. Keyed by program id =>
     * ['name' => program name, 'date' => latest purchase date]. $exceptDealId
     * leaves out the deal being edited.
     *
     * @return \Illuminate\Support\Collection<int, array{name: string, date: ?\Illuminate\Support\Carbon}>
     */
    public function purchasedPrograms(?int $exceptDealId = null): \Illuminate\Support\Collection
    {
        $found = collect();
        $note = function (Program $program, $date) use ($found) {
            $current = $found->get($program->id);
            if (! $current || ($date && (! $current['date'] || $date->gt($current['date'])))) {
                $found->put($program->id, ['name' => $program->name, 'date' => $date]);
            }
        };

        $deals = $this->deals()
            ->when($exceptDealId, fn ($q) => $q->whereKeyNot($exceptDealId))
            ->whereDoesntHave('status', fn ($q) => $q->where('name', Deal::CANCELLED_STATUS_NAME))
            ->with(['items.program', 'items.bundle.programs', 'items.bundle.includedBundles.programs'])
            ->get();

        foreach ($deals as $deal) {
            foreach ($deal->items as $item) {
                if ($item->program) {
                    $note($item->program, $deal->purchased_at);
                } elseif ($item->bundle && ! $item->bundle->is_subscription_type) {
                    $item->bundle->allPrograms()->each(fn ($program) => $note($program, $deal->purchased_at));
                }
            }
        }

        SubscriptionDelivery::whereHas('subscription', fn ($q) => $q->where('customer_id', $this->id)
            ->when($exceptDealId, fn ($sq) => $sq->where(fn ($w) => $w->whereNull('deal_id')->orWhere('deal_id', '!=', $exceptDealId))))
            ->where(fn ($q) => $q->whereNotNull('program_id')->orWhereNotNull('bundle_id'))
            ->with('program', 'bundle.programs', 'bundle.includedBundles.programs')
            ->get()
            ->each(fn ($delivery) => $delivery->coveredPrograms()->each(fn ($program) => $note($program, $delivery->supplied_at)));

        return $found;
    }

    /**
     * The programs in these deal lines (App\Support\DealLines) that the
     * customer already bought — "name (נרכשה dd/mm/yyyy)" per program.
     *
     * @return list<string>
     */
    public function alreadyPurchasedIn(array $lines, ?int $exceptDealId = null): array
    {
        $programs = collect(\App\Support\DealLines::toItems($lines))->flatMap(fn ($item) => match (true) {
            (bool) $item['program'] => [$item['program']],
            $item['bundle'] && ! $item['bundle']->is_subscription_type => $item['bundle']->allPrograms(),
            default => [],
        })->unique('id');

        if ($programs->isEmpty()) {
            return [];
        }

        $purchased = $this->purchasedPrograms($exceptDealId);

        return $programs->filter(fn ($program) => $purchased->has($program->id))
            ->map(function ($program) use ($purchased) {
                $date = $purchased->get($program->id)['date'];

                return $program->name.($date ? ' (נרכשה '.$date->format('d/m/Y').')' : '');
            })
            ->values()->all();
    }

    public function isFormerSubscriber(): bool
    {
        return self::whereKey($this->id)->formerSubscribers()->exists();
    }

    /**
     * FR-2.17: "מנוי פעיל" everywhere the customer is shown — a badge check
     * should always go through this (status-based), never through mere row
     * existence, so a cancelled/ended subscription correctly falls off.
     */
    public function activeSubscription(): ?Subscription
    {
        return $this->subscriptions()
            ->whereHas('status', fn ($q) => $q->where('name', Subscription::ACTIVE_STATUS_NAME))
            ->latest('id')
            ->first();
    }

    public function hasActiveSubscription(): bool
    {
        return $this->activeSubscription() !== null;
    }

    /**
     * FR-8.23's prerequisite: sum of agreed_amount across this customer's own
     * standalone program purchases — program-based deals only, excluding
     * bundle deals entirely (FR-3.8). A program deal can never itself be the
     * subscription-granting purchase any more (that discriminator moved to
     * Bundle::is_subscription_type, 2026-09-09), so every program deal here
     * is definitionally a standalone one.
     */
    public function standaloneProgramsTotal(): float
    {
        return (float) DealItem::whereNotNull('program_id')
            ->whereHas('deal', fn ($q) => $q->where('customer_id', $this->id))
            ->sum('amount');
    }

    /**
     * FR-8.23: purely informational — compares the total above to the
     * newest active subscription-type bundle's list price (several may be
     * active since 2026-11-24 — one per school year).
     */
    /** Open balance across all of this customer's deals, excluding cancelled ones. */
    public function outstandingBalance(): float
    {
        return (float) $this->deals()->with('status')->get()
            ->reject(fn (Deal $deal) => $deal->status?->name === Deal::CANCELLED_STATUS_NAME)
            ->sum(fn (Deal $deal) => $deal->outstandingBalance());
    }

    /** outstandingBalance() less what checks already received will cover (Deal::uncoveredBalance()) — the real debt. */
    public function uncoveredBalance(): float
    {
        return (float) $this->openDeals()->sum(fn (Deal $deal) => $deal->uncoveredBalance());
    }

    /** Checks received on this customer's open deals that haven't cleared yet. */
    public function pendingChecksTotal(): float
    {
        return (float) $this->openDeals()->sum(fn (Deal $deal) => $deal->pendingChecks()->sum('amount'));
    }

    private function openDeals()
    {
        return $this->deals()->with('status')->get()
            ->reject(fn (Deal $deal) => $deal->status?->name === Deal::CANCELLED_STATUS_NAME);
    }

    public function exceedsSubscriptionPriceAlert(): bool
    {
        // Several subscription bundles may be active (one per year, 2026-11-24): compared to the newest.
        $subscriptionPrice = Bundle::where('is_subscription_type', true)->where('is_active', true)->latest('id')->first()?->price;

        if (! $subscriptionPrice) {
            return false;
        }

        return $this->standaloneProgramsTotal() > (float) $subscriptionPrice;
    }

    public static function badgeClassForStatusName(?string $statusName): string
    {
        return self::BADGE_CLASSES[$statusName ?? ''] ?? 'badge-neutral';
    }
}

