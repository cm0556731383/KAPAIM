<?php

namespace App\Models;

use App\Services\ActivityLogger;
use App\Services\HebrewCalendar;
use App\Services\Integrations\ExternalOperationRunner;
use App\Services\Integrations\SummitClient;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Build-plan 06 — a DEAL is always tied to exactly one customer (FR-3.2) and
 * to exactly one of program/bundle, never both/neither (FR-3.3/FR-8.4) — see
 * createForCustomer() below, the only place a Deal row is created.
 * program_*_snapshot / bundle_*_snapshot freeze the sold item's name and
 * price at the moment of sale (FR-3.6) so a deal's history stays stable even
 * if the live program/bundle is later renamed, repriced, or disabled.
 *
 * A deal is never deleted, even when cancelled (FR-3.5): cancelling is just
 * a status change via updateStatusWithLock() below, which is guarded by
 * optimistic locking on `version` (FR-8.19).
 */
#[Fillable([
    'customer_id', 'program_id', 'bundle_id', 'status_id', 'agreed_amount', 'students_count', 'price_per_student', 'discount_percent', 'vat_percent',
    'program_price_snapshot', 'bundle_price_snapshot', 'class_tier', 'program_name_snapshot', 'bundle_name_snapshot',
    'payment_method_id', 'special_request', 'order_purpose', 'is_past_deal', 'purchased_at', 'expected_payment_date', 'completed_at', 'version',
])]
class Deal extends Model
{
    use HasFactory;

    /** Opens/closes the deal's handling tasks (App\Services\DealTasks). */
    protected static function booted(): void
    {
        // תאריך צפי תשלום: the day the deal was opened, until changed on its card.
        static::creating(function (self $deal) {
            $deal->expected_payment_date ??= $deal->purchased_at;
            $deal->status_changed_at ??= $deal->purchased_at ?? now();
        });
        // The query updates (updateStatusWithLock(), recordPayment()) stamp it themselves.
        static::updating(function (self $deal) {
            if ($deal->isDirty('status_id')) {
                $deal->status_changed_at = now();
            }
        });
        static::saved(fn (self $deal) => \App\Services\DealTasks::sync($deal));
    }

    public const DEFAULT_STATUS_NAME = 'פתוחה';

    public const CANCELLED_STATUS_NAME = 'מבוטלת';

    /** Build-plan 08 (FR-4.32/FR-4.33): a deal reaches this status only once fully paid. */
    public const PAID_STATUS_NAME = 'שולמה';

    public const INVOICE_SENT_STATUS_NAME = 'נשלחה חשבונית';

    /** Terminal statuses (build-plan 06 judgment call) mark `completed_at`. */
    private const TERMINAL_STATUS_NAMES = ['שולמה', 'מבוטלת'];

    private const BADGE_CLASSES = [
        'פתוחה' => 'badge-info',
        'נשלחה חשבונית' => 'badge-warning',
        'שולמה' => 'badge-success',
        'מבוטלת' => 'badge-error',
    ];

    protected function casts(): array
    {
        return [
            'agreed_amount' => 'decimal:2',
            'price_per_student' => 'decimal:2',
            'discount_percent' => 'decimal:2',
            'vat_percent' => 'decimal:2',
            'program_price_snapshot' => 'decimal:2',
            'bundle_price_snapshot' => 'decimal:2',
            'purchased_at' => 'datetime',
            'status_changed_at' => 'datetime',
            'expected_payment_date' => 'date',
            'completed_at' => 'datetime',
            'is_past_deal' => 'boolean',
        ];
    }

    /**
     * Deals that still need handling — not past deals (2026-11-30: imported
     * from before the system, or marked so on the deal card). A past deal
     * gets no collection task and no "משימות ופריטי טיפול" item.
     */
    public function scopeNeedsHandling(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->where('deals.is_past_deal', false);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function bundle(): BelongsTo
    {
        return $this->belongsTo(Bundle::class);
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(StatusDefinition::class, 'status_id');
    }

    /** The SUMIT company this deal is locked to — see lockToBusinessEntity(). */
    public function businessEntity(): BelongsTo
    {
        return $this->belongsTo(BusinessEntity::class);
    }

    /**
     * Once SUMIT issued anything for this deal (invoice, receipt, credit
     * note, charge, standing order — SummitClient calls this on success),
     * the deal is locked to that entity: every later SUMIT document for it
     * must come from the same one. The first lock wins (a plain conditional
     * UPDATE, outside the `version` optimistic lock — it's not a user edit).
     */
    public function lockToBusinessEntity(BusinessEntity $entity): void
    {
        if ($this->business_entity_id) {
            return;
        }

        self::whereKey($this->id)->whereNull('business_entity_id')->update(['business_entity_id' => $entity->id]);
        $this->business_entity_id = self::whereKey($this->id)->value('business_entity_id');
        $this->syncOriginalAttribute('business_entity_id');
        $this->unsetRelation('businessEntity');
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    /**
     * Build-plan 07: the deal's document chain (quote -> order_form ->
     * contract -> invoice) — see Document::generateFor(), the only place a
     * Document row is ever created.
     */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class)->orderBy('id');
    }

    /** Deals whose contract was signed (Document::markSigned()) — materials go out only after that. */
    public function scopeWithSignedContract(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->whereHas('documents', fn ($d) => $d->where('document_type', 'contract')->whereNotNull('signed_at'));
    }

    /**
     * The deal's latest invoice that was actually issued — sent (which,
     * for an invoice, only happens once Summit accepted it; see
     * Document::sendTo()) and with a real amount. A draft, an empty invoice,
     * or one whose Summit issuance failed doesn't count as invoiced anywhere:
     * monthly payment, receipts, credit notes, the dashboard.
     */
    /**
     * Who SUMIT's documents (invoices, credit notes, receipts) go to — every
     * accounting contact with an email (business owner, 2026-11-18: all of
     * them, not only the first); with none, the first primary contact with
     * an email. One entry per address, oldest contact first. Only contacts
     * that belong to this deal (Contact::scopeForDeal()).
     *
     * @return \Illuminate\Support\Collection<int, Contact>
     */
    public function billingContacts(): \Illuminate\Support\Collection
    {
        $contacts = Contact::where('customer_id', $this->customer_id)->forDeal($this)->orderBy('id')->get()
            ->filter(fn (Contact $c) => filled($c->email) && filter_var(trim($c->email), FILTER_VALIDATE_EMAIL))
            ->unique(fn (Contact $c) => mb_strtolower(trim($c->email)));

        $accounting = $contacts->where('is_accounting_contact', true);

        return ($accounting->isNotEmpty() ? $accounting : $contacts->where('is_primary', true)->take(1))->values();
    }

    /** billingContacts()' addresses — or, with none, the school's own email. */
    public function billingEmails(): array
    {
        $emails = $this->billingContacts()->map(fn (Contact $c) => trim($c->email))->all();
        $school = trim((string) $this->customer?->school?->email);

        return $emails ?: (filter_var($school, FILTER_VALIDATE_EMAIL) ? [$school] : []);
    }

    public function issuedInvoice(): ?Document
    {
        return $this->documents()
            ->where('document_type', 'invoice')
            ->whereNotNull('sent_at')
            ->get()
            ->filter(fn (Document $invoice) => $invoice->totalAmount() > 0)
            ->last();
    }

    /**
     * Why the agreed amount can no longer change, or null while it still can:
     * the balance owed is computed from it, so once SUMIT issued the invoice
     * (or the deal was cancelled) a new amount would no longer match it.
     */
    public function amountLockReason(): ?string
    {
        if ($this->status?->name === self::CANCELLED_STATUS_NAME) {
            return 'העסקה מבוטלת — לא ניתן לשנות את הסכום המוסכם.';
        }

        if ($this->issuedInvoice()) {
            return 'לעסקה כבר הופקה חשבונית — לא ניתן לשנות את הסכום המוסכם. לתיקון יש להפיק חשבונית זיכוי.';
        }

        return null;
    }

    /**
     * Build-plan 08: every recorded payment against this deal — see
     * recordPayment() below, the only place a Payment row is ever created.
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('id');
    }

    /**
     * Build-plan 09: at most one — see openSubscriptionIfApplicable() below,
     * the only place a Subscription row is ever created.
     */
    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class);
    }

    /**
     * FR-4.32/FR-4.33: always computed from recorded payments — never a
     * stored column. A check counts only once cleared and receipted
     * (Payment::isSettled()); until then it's in pendingChecks().
     */
    public function totalPaid(): float
    {
        return (float) $this->payments()->with('paymentMethod')->get()
            ->filter(fn (Payment $payment) => $payment->isSettled())
            ->sum('amount');
    }

    /** Checks recorded on the deal that haven't cleared and been receipted yet. */
    public function pendingChecks()
    {
        return $this->payments()->with('paymentMethod')->get()
            ->filter(fn (Payment $payment) => $payment->isCheck() && ! $payment->isSettled());
    }

    /**
     * What was credited off the deal: credit notes issued in SUMIT (a draft,
     * or one SUMIT refused, doesn't count — only a sent one,
     * Document::sendTo()) — or, for a cancelled subscription, the credit set
     * in its cancellation window, already before its credit note is issued
     * (that note is for the same amount, so it's never counted twice).
     */
    public function totalCredited(): float
    {
        return max($this->issuedCreditTotal(), $this->subscriptionCancellationCredit());
    }

    public function issuedCreditTotal(): float
    {
        return (float) DocumentLine::whereHas('document', fn ($q) => $q
            ->where('deal_id', $this->id)
            ->where('document_type', 'credit_note')
            ->whereNotNull('sent_at'))
            ->sum('amount');
    }

    /** The cancelled subscription's credit (Subscription::cancel()), 0 with none. */
    public function subscriptionCancellationCredit(): float
    {
        $subscription = $this->subscription;

        return $subscription?->cancelled_at ? (float) $subscription->cancellation_credit : 0.0;
    }

    /** What the customer owes in all: the agreed amount less what was credited. */
    public function amountDue(): float
    {
        return max(0.0, (float) $this->agreed_amount - $this->totalCredited());
    }

    /** FR-4.33: the balance still owed — visible on the deal/customer card. */
    public function outstandingBalance(): float
    {
        return max(0.0, $this->amountDue() - $this->totalPaid());
    }

    /**
     * The balance that's really still open: what checks already received
     * (not yet cleared) will cover is not a debt — the business owner's
     * call, 2026-10-18. Drives every debt alert (collections, dashboard,
     * the customer card's debt badge, collection tasks); the pending checks
     * themselves show inside the deal and customer cards.
     */
    public function uncoveredBalance(): float
    {
        return max(0.0, $this->outstandingBalance() - (float) $this->pendingChecks()->sum('amount'));
    }

    public function isFullyPaid(): bool
    {
        return $this->totalPaid() >= $this->amountDue();
    }

    public static function badgeClassForStatusName(?string $statusName): string
    {
        return self::BADGE_CLASSES[$statusName ?? ''] ?? 'badge-neutral';
    }

    /**
     * FR-3.2/FR-3.3/FR-8.4: a deal for one program or one bundle — exactly
     * one of $programId/$bundleId. Kept for every caller that sells a single
     * item; see createWithItems() for the general case (several lines).
     *
     * @throws RuntimeException on a business-rule violation.
     */
    public static function createForCustomer(
        Customer $customer,
        ?Program $program,
        ?Bundle $bundle,
        ?float $agreedAmount = null,
        ?string $specialRequest = null,
        ?int $paymentMethodId = null,
        ?\DateTimeInterface $purchasedAt = null,
        ?string $classTier = null,
    ): self {
        if (($program === null) === ($bundle === null)) {
            throw new RuntimeException('יש לבחור תוכנית אחת או מארז אחד בלבד עבור העסקה — לא שניהם ולא אף אחד.');
        }

        return self::createWithItems(
            $customer,
            [['program' => $program, 'bundle' => $bundle, 'amount' => $agreedAmount]],
            $specialRequest,
            $paymentMethodId,
            $purchasedAt,
            $classTier,
        );
    }

    /**
     * The only place a Deal row is ever created (FR-3.2/FR-8.4) — a
     * customer is always required, and at least one line (2026-11-24:
     * several programs/bundles in one deal). Each line is
     * ['program' => ?Program, 'bundle' => ?Bundle, 'amount' => ?float] with
     * exactly one of program/bundle; FR-8.5: each must be active. A line's
     * amount defaults to its classes-tier price (FR-3.11 discount included);
     * the deal's agreed_amount is the lines' sum.
     *
     * @param  array<int, array{program?: ?Program, bundle?: ?Bundle, amount?: ?float}>  $items
     *
     * @throws RuntimeException on a business-rule violation — the caller
     *                          shows the message as a friendly error.
     */
    public static function createWithItems(
        Customer $customer,
        array $items,
        ?string $specialRequest = null,
        ?int $paymentMethodId = null,
        ?\DateTimeInterface $purchasedAt = null,
        ?string $classTier = null,
        ?float $discountPercent = null,
        bool $allowEndedSchoolYear = false,
        bool $includesVat = false,
    ): self {
        $discountPercent = (float) $discountPercent > 0 ? round((float) $discountPercent, 2) : null;
        $vatPercent = $includesVat ? self::VAT_PERCENT : null;

        // Prices by classes per grade (2026-11-24): the tier picked in the
        // new-deal window, else the one from the customer's school.
        $classTier = array_key_exists((string) $classTier, Program::CLASS_TIERS)
            ? $classTier
            : Program::classTierFor($customer->school?->classes_per_grade);

        $lines = self::buildItemLines($customer, $items, $classTier);

        foreach ($lines as $line) {
            $bundle = $line['bundle'];

            // A subscription bundle whose school year is over can't be sold (2026-11-24) —
            // except a past subscription recorded by the deals import (2026-12-15).
            if ($bundle?->is_subscription_type && $bundle->schoolYearHasEnded() && ! $allowEndedSchoolYear) {
                throw new RuntimeException("שנת הלימודים של המארז \"{$bundle->name}\" ({$bundle->schoolYearLabel()}) כבר הסתיימה — לא ניתן למכור אותו.");
            }

            // The same subscription twice at once is a duplicate sale (e.g. a
            // second click) — renewing means next year's bundle, a different one.
            if ($bundle?->is_subscription_type && $customer->subscriptions()
                ->whereHas('deal', fn ($q) => $q->withItem($bundle))
                ->get()->contains->isActive()) {
                throw new RuntimeException("ללקוחה כבר יש מנוי פעיל במארז \"{$bundle->name}\" — לא ניתן למכור לה אותו מנוי פעם נוספת.");
            }
        }

        $status = StatusDefinition::firstOrCreate(
            ['scope' => 'deal', 'name' => self::DEFAULT_STATUS_NAME],
            ['is_active' => true, 'sort_order' => 1],
        );

        $deal = DB::transaction(function () use ($customer, $lines, $classTier, $status, $paymentMethodId, $specialRequest, $purchasedAt, $discountPercent, $vatPercent) {
            $deal = self::create([
                'customer_id' => $customer->id,
                'status_id' => $status->id,
                'agreed_amount' => self::finalAmount(array_sum(array_column($lines, 'amount')), $discountPercent, $vatPercent),
                'discount_percent' => $discountPercent,
                'vat_percent' => $vatPercent,
                'class_tier' => $classTier,
                'payment_method_id' => $paymentMethodId,
                'special_request' => $specialRequest,
                'purchased_at' => $purchasedAt ?? now(),
                'version' => 0,
            ] + self::primaryItemColumns($lines[0]));

            $deal->writeItems($lines);

            if ($subscriptionLine = collect($lines)->first(fn ($line) => $line['bundle']?->is_subscription_type)) {
                $deal->openSubscriptionIfApplicable($subscriptionLine['bundle'], self::finalAmount($subscriptionLine['amount'], $discountPercent, $vatPercent));

                // A past year's subscription (deals import) is recorded already ended.
                if ($subscriptionLine['bundle']->schoolYearHasEnded()) {
                    $subscription = $deal->subscription()->sole();
                    $subscription->update([
                        'status_id' => StatusDefinition::firstOrCreate(
                            ['scope' => 'subscription', 'name' => Subscription::ENDED_STATUS_NAME],
                            ['is_active' => true, 'sort_order' => 2],
                        )->id,
                        'end_date' => $subscription->periodEndDate()->toDateString(),
                    ]);
                }
            }

            return $deal;
        });

        // Mailing lists (Smove calls) once the deal is saved — as before. A
        // subscription whose school year is over joins no list: it's history.
        foreach ($lines as $line) {
            if ($line['program']) {
                $deal->assignMailingListsForProgramPurchase($line['program']);
            } elseif ($line['bundle']->is_subscription_type && ! $line['bundle']->schoolYearHasEnded()) {
                $deal->assignMailingListsForBundlePurchase($line['bundle']);
            }
        }

        return $deal;
    }

    /**
     * Validates and prices the requested lines.
     *
     * @return list<array{program: ?Program, bundle: ?Bundle, amount: float, list_price: float, name: string}>
     */
    private static function buildItemLines(Customer $customer, array $items, ?string $classTier): array
    {
        $lines = [];

        foreach (array_values($items) as $item) {
            $program = $item['program'] ?? null;
            $bundle = $item['bundle'] ?? null;

            if (($program === null) === ($bundle === null)) {
                throw new RuntimeException('יש לבחור תוכנית אחת או מארז אחד בלבד עבור העסקה — לא שניהם ולא אף אחד.');
            }

            if ($program && ! $program->is_active) {
                throw new RuntimeException('לא ניתן ליצור עסקה עבור תוכנית שהושבתה.');
            }

            if ($bundle && ! $bundle->is_active) {
                throw new RuntimeException('לא ניתן ליצור עסקה עבור מארז שהושבת.');
            }

            $amount = $item['amount'] ?? null;

            $lines[] = [
                'program' => $program,
                'bundle' => $bundle,
                'amount' => round($amount !== null ? (float) $amount : self::defaultAgreedAmount($customer, $program, $bundle, $classTier), 2),
                'list_price' => ($program ?? $bundle)->priceForClassTier($classTier),
                'name' => ($program ?? $bundle)->name,
            ];
        }

        if ($lines === []) {
            throw new RuntimeException('יש לבחור לפחות תוכנית אחת או מארז אחד עבור העסקה.');
        }

        if (collect($lines)->filter(fn ($line) => $line['bundle']?->is_subscription_type)->count() > 1) {
            throw new RuntimeException('עסקה יכולה לכלול מארז מנוי אחד בלבד.');
        }

        return $lines;
    }

    /** deals.program_id/bundle_id + snapshots mirror the first line (see the deal_items migration). */
    private static function primaryItemColumns(array $line): array
    {
        return [
            'program_id' => $line['program']?->id,
            'bundle_id' => $line['bundle']?->id,
            'program_price_snapshot' => $line['program'] ? $line['list_price'] : null,
            'bundle_price_snapshot' => $line['bundle'] ? $line['list_price'] : null,
            'program_name_snapshot' => $line['program'] ? $line['name'] : null,
            'bundle_name_snapshot' => $line['bundle'] ? $line['name'] : null,
        ];
    }

    private function writeItems(array $lines): void
    {
        foreach ($lines as $index => $line) {
            $this->items()->create([
                'program_id' => $line['program']?->id,
                'bundle_id' => $line['bundle']?->id,
                'name_snapshot' => $line['name'],
                'list_price' => $line['list_price'],
                'amount' => $line['amount'],
                'sort_order' => $index + 1,
            ]);
        }

        $this->unsetRelation('items');
    }

    /** The deal's file folder — uploaded PDFs/images, newest first (2026-11-24). */
    public function files(): HasMany
    {
        return $this->hasMany(DealFile::class)->latest()->orderByDesc('id');
    }

    /** The programs/bundles sold in this deal, in order (2026-11-24). */
    public function items(): HasMany
    {
        return $this->hasMany(DealItem::class)->orderBy('sort_order')->orderBy('id');
    }

    /** Deals that include $item (a Program or a Bundle) in one of their lines. */
    public function scopeWithItem($query, Program|Bundle $item)
    {
        return $query->whereHas('items', fn ($q) => $q->where($item instanceof Program ? 'program_id' : 'bundle_id', $item->id));
    }

    /** Deals that include any of these program ids in one of their lines. */
    public function scopeWithAnyProgram($query, iterable $programIds)
    {
        return $query->whereHas('items', fn ($q) => $q->whereIn('program_id', collect($programIds)->all()));
    }

    /** What was sold, for headings and lists: "A", or "A + B + C". */
    public function itemsLabel(): string
    {
        $names = $this->items->pluck('name_snapshot')->filter();

        if ($names->isEmpty()) {
            $names = collect([$this->program_name_snapshot ?? $this->bundle_name_snapshot])->filter();
        }

        return $names->implode(' + ') ?: "עסקה #{$this->id}";
    }

    /** The subscription-type bundle sold in this deal, if any. */
    public function subscriptionBundle(): ?Bundle
    {
        return $this->items->map->bundle->filter()->first(fn (Bundle $bundle) => $bundle->is_subscription_type)
            ?? ($this->bundle?->is_subscription_type ? $this->bundle : null);
    }

    /** Programs sold directly in this deal (not through a bundle). */
    public function programIds(): \Illuminate\Support\Collection
    {
        return $this->items->pluck('program_id')->filter()->values();
    }

    /** Bundles sold in this deal. */
    public function bundleIds(): \Illuminate\Support\Collection
    {
        return $this->items->pluck('bundle_id')->filter()->values();
    }

    /**
     * Why the lines can't change any more, or null: a cancelled deal, an
     * invoice issued (as for the amount — amountLockReason()), or a document
     * already sent to the customer (quote / order form / contract).
     */
    public function itemsLockReason(): ?string
    {
        if ($reason = $this->amountLockReason()) {
            return str_replace('הסכום המוסכם', 'התוכניות והסכומים בעסקה', $reason);
        }

        if ($this->documents()->whereNotNull('sent_at')->exists()) {
            return 'כבר נשלח ללקוחה מסמך על עסקה זו — לא ניתן לשנות בה תוכניות או סכומים.';
        }

        return null;
    }

    /**
     * Replaces the deal's lines (deal card, until itemsLockReason()) — same
     * $items shape as createWithItems(). The subscription bundle can't be
     * added or removed here (it opens / closes a whole subscription); new
     * programs join their mailing lists. Optimistic lock as every deal edit.
     *
     * @throws RuntimeException
     */
    public function replaceItems(int $expectedVersion, array $items): void
    {
        $this->loadMissing('customer.school', 'items.bundle');

        if ($reason = $this->itemsLockReason()) {
            throw new RuntimeException($reason);
        }

        $lines = self::buildItemLines($this->customer, $items, $this->class_tier);

        $before = $this->subscriptionBundle()?->id;
        $after = collect($lines)->first(fn ($line) => $line['bundle']?->is_subscription_type)['bundle']?->id ?? null;

        if ($before !== $after) {
            throw new RuntimeException('לא ניתן להוסיף או להסיר מארז מנוי בעסקה קיימת — יש לפתוח עסקה חדשה או לבטל את המנוי.');
        }

        $oldProgramIds = $this->programIds();

        DB::transaction(function () use ($expectedVersion, $lines) {
            $this->updateDetailsWithLock($expectedVersion, [
                'agreed_amount' => self::finalAmount(array_sum(array_column($lines, 'amount')), $this->discount_percent, $this->vat_percent),
            ] + self::primaryItemColumns($lines[0]));

            $this->items()->delete();
            $this->writeItems($lines);
        });

        $this->unsetRelation('items');
        $this->syncSubscriptionPrice();

        foreach ($lines as $line) {
            if ($line['program'] && ! $oldProgramIds->contains($line['program']->id)) {
                $this->assignMailingListsForProgramPurchase($line['program']);
            }
        }

        $this->load('items.program', 'items.bundle');
    }

    /**
     * Build-plan 10 (FR-5.22): purchasing a plain program joins the customer
     * to that program's own mailing list. Never touched for a bundle
     * purchase — FR-5.22 only ever concerns a program.
     *
     * Build-plan 12: MailingMembership::addCustomer() below now also pushes
     * each membership change to Smove for real (docs/erd.md: "קריאות
     * ל-Smove, לא רק שינוי מקומי") — nothing to change here, the push lives
     * entirely inside MailingMembership.
     */
    private function assignMailingListsForProgramPurchase(Program $program): void
    {
        MailingMembership::addCustomer(MailingList::forProgram($program), $this->customer);
    }

    /**
     * Build-plan 10 (FR-5.23), moved here 2026-09-09 along with
     * is_subscription_type itself (Program -> Bundle): purchasing the
     * subscription-type bundle joins the "subscribers" list plus the list of
     * every program included in that bundle in the catalog (owner's call,
     * 2026-10-14 — was every active non-premium program). Programs added to
     * the bundle later reach existing subscribers via
     * Bundle::syncSubscriberProgramList().
     * A plain (non-subscription-type) bundle purchase never joins any list
     * (FR-5.22 only ever concerns a program, or now the subscription bundle).
     */
    private function assignMailingListsForBundlePurchase(Bundle $bundle): void
    {
        if (! $bundle->is_subscription_type) {
            return;
        }

        MailingMembership::addCustomer(MailingList::subscribersList(), $this->customer);

        $bundle->allPrograms()->each(
            fn (Program $program) => MailingMembership::addCustomer(MailingList::forProgram($program), $this->customer)
        );
    }

    /**
     * FR-3.4/FR-3.12/FR-3.13: when the deal's bundle is the subscription-
     * type bundle (build-plan 03's is_subscription_type discriminator, moved
     * from Program to Bundle 2026-09-09), deal creation opens a real
     * SUBSCRIPTION row plus exactly 10 SUBSCRIPTION_DELIVERY rows (one per
     * future program slot) — the specific catalog program for each slot is
     * chosen later, at the moment it's marked supplied
     * (Subscription::markDeliverySupplied()), not upfront. The deal itself
     * is always created normally either way — this only ever adds to it,
     * never changes deal creation itself.
     */
    public function openSubscriptionIfApplicable(?Bundle $bundle = null, ?float $agreedPrice = null): void
    {
        $bundle ??= $this->subscriptionBundle();

        if (! $bundle?->is_subscription_type) {
            return;
        }

        $activeStatus = StatusDefinition::firstOrCreate(
            ['scope' => 'subscription', 'name' => Subscription::ACTIVE_STATUS_NAME],
            ['is_active' => true, 'sort_order' => 1],
        );

        $subscription = Subscription::create([
            'customer_id' => $this->customer_id,
            'deal_id' => $this->id,
            'status_id' => $activeStatus->id,
            'start_date' => now()->toDateString(),
            // The bundle's school year decides the months (2026-11-24); a bundle without one follows the sale date.
            'first_month_date' => ($bundle->subscriptionFirstMonth() ?? HebrewCalendar::cycleStartFor(now(), HebrewCalendar::startMonth(), Subscription::TOTAL_DELIVERIES))->toDateString(),
            'agreed_price' => $agreedPrice ?? $this->agreed_amount,
            'version' => 0,
        ]);

        for ($sequenceNumber = 1; $sequenceNumber <= Subscription::TOTAL_DELIVERIES; $sequenceNumber++) {
            $subscription->deliveries()->create([
                'sequence_number' => $sequenceNumber,
                'program_id' => null,
                'is_supplied' => false,
            ]);
        }
    }

    /** FR-3.11's prerequisite: does $customer currently have an active subscription? */
    /**
     * FR-3.11: the chosen item's price — 10% off when it's a premium program
     * bought by a customer with an active subscription. The new-deal window
     * fills this in (editable) before the deal is created.
     */
    public static function defaultAgreedAmount(Customer $customer, ?Program $program, ?Bundle $bundle, ?string $classTier = null): float
    {
        $price = ($program ?? $bundle)?->priceForClassTier($classTier) ?? 0.0;

        return self::hasSubscriberDiscount($customer, $program) ? round($price * 0.9, 2) : $price;
    }

    public static function hasSubscriberDiscount(Customer $customer, ?Program $program): bool
    {
        return $program !== null && $program->is_premium && self::customerHasActiveSubscription($customer);
    }

    private static function customerHasActiveSubscription(Customer $customer): bool
    {
        return Subscription::where('customer_id', $customer->id)
            ->whereHas('status', fn ($q) => $q->where('name', Subscription::ACTIVE_STATUS_NAME))
            ->exists();
    }

    /**
     * FR-8.19 (this stage's slice): optimistic-locking status update — the
     * caller supplies the `version` it loaded the deal with; the UPDATE only
     * takes effect `WHERE id = ? AND version = ?`. A 0-row result means
     * another user changed the deal in the meantime, surfaced as a friendly
     * conflict error rather than silently overwritten.
     *
     * @throws RuntimeException on a version conflict.
     */
    public function updateStatusWithLock(int $expectedVersion, int $newStatusId): void
    {
        $newStatus = StatusDefinition::findOrFail($newStatusId);

        $attributes = ['status_id' => $newStatusId, 'version' => DB::raw('version + 1')];

        if ((int) $this->status_id !== $newStatusId) {
            $attributes['status_changed_at'] = now();
        }

        if (in_array($newStatus->name, self::TERMINAL_STATUS_NAMES, true) && ! $this->completed_at) {
            $attributes['completed_at'] = now();
        }

        $affected = self::where('id', $this->id)
            ->where('version', $expectedVersion)
            ->update($attributes);

        if ($affected === 0) {
            throw new RuntimeException('העסקה עודכנה על ידי משתמשת אחרת בינתיים — נא לרענן ולנסות שוב.');
        }

        $this->refresh();
        // A query update fires no model event: the handling tasks follow here.
        \App\Services\DealTasks::sync($this);
    }

    /**
     * Why a user may not move this deal to $newStatus by hand, or null when
     * they may. "שולמה" and "נשלחה חשבונית" follow from what actually
     * happened (payments, a sent invoice), so the dropdown can't claim them
     * on its own — and can't take a fully paid deal out of "שולמה" either.
     * A cancellation is final, and a subscription deal is cancelled from the
     * subscription (which credits the cancelled months), not from here.
     */
    public function manualStatusChangeError(StatusDefinition $newStatus): ?string
    {
        $current = $this->status?->name;
        $target = $newStatus->name;

        if ($target === $current) {
            return null;
        }

        if ($current === self::CANCELLED_STATUS_NAME) {
            return 'העסקה בוטלה, וביטול אינו הפיך — לא ניתן לפתוח אותה מחדש. לעסקה חדשה יש ליצור עסקה בכרטיס הלקוחה.';
        }

        if ($target === self::CANCELLED_STATUS_NAME) {
            return $this->subscription
                ? 'עסקת מנוי מבטלים מכרטיס הלקוחה (ביטול המנוי), כדי שהחודשים והזיכוי יחושבו נכון.'
                : null;
        }

        if ($target === self::PAID_STATUS_NAME && ! $this->isFullyPaid()) {
            return 'העסקה עוד לא שולמה במלואה. היא תסומן "שולמה" אוטומטית כשהתשלומים יכסו את הסכום.';
        }

        if ($target === self::INVOICE_SENT_STATUS_NAME && ! $this->issuedInvoice()) {
            return 'עוד לא נשלחה חשבונית לעסקה. הסטטוס יתעדכן אוטומטית עם שליחת החשבונית.';
        }

        if ($current === self::PAID_STATUS_NAME && $this->isFullyPaid()) {
            return 'העסקה שולמה במלואה, ולכן הסטטוס נשאר "שולמה". אם נרשם תשלום בטעות, יש לתקן אותו ברשימת התשלומים.';
        }

        if ($target !== self::PAID_STATUS_NAME && $this->isFullyPaid()) {
            return 'העסקה שולמה במלואה, ולכן הסטטוס שלה הוא "שולמה".';
        }

        return null;
    }

    /**
     * Document::sendTo(): sending an invoice moves a still-open, not yet
     * paid deal to "נשלחה חשבונית" (bumping version like any status
     * change). A deal already further along keeps its status.
     */
    public function markInvoiceSent(ActivityLogger $activityLogger): void
    {
        $this->refresh();
        $oldStatusName = $this->status?->name;

        if ($oldStatusName !== self::DEFAULT_STATUS_NAME || $this->isFullyPaid()) {
            return;
        }

        $status = StatusDefinition::firstOrCreate(
            ['scope' => 'deal', 'name' => self::INVOICE_SENT_STATUS_NAME],
            ['is_active' => true, 'sort_order' => 2],
        );

        $this->updateStatusWithLock((int) $this->version, $status->id);

        $activityLogger->log('deal.status_changed', "סטטוס עסקה #{$this->id} שונה מ\"{$oldStatusName}\" ל\"{$status->name}\" עם שליחת החשבונית", [
            'deal_id' => $this->id,
            'customer_id' => $this->customer_id,
            'metadata' => ['old_status' => $oldStatusName, 'new_status' => $status->name],
        ]);
    }

    /**
     * Subscription::cancel()'s deal side: the subscription deal becomes
     * "מבוטלת" (bumping version like updateStatusWithLock(), so a stale tab
     * editing this deal is refused).
     */
    public function cancelForSubscription(): void
    {
        $cancelled = StatusDefinition::firstOrCreate(
            ['scope' => 'deal', 'name' => self::CANCELLED_STATUS_NAME],
            ['is_active' => true, 'sort_order' => 4],
        );

        $this->updateStatusWithLock((int) self::whereKey($this->id)->value('version'), $cancelled->id);
    }

    /**
     * The deal's planned payment method — information for the business owner
     * only (owner's call, 2026-10-13, replacing FR-4.30/FR-4.31's "one method,
     * locked after a payment"). Each payment carries its own method, chosen
     * when it's recorded, so a deal can be paid in several ways.
     */
    /**
     * The deal-details form (amount, payment method, students, special
     * request) — guarded by the same version check as a status change, so a
     * save from a stale tab can't silently overwrite someone else's edit.
     *
     * @throws RuntimeException on a version conflict.
     */
    public function updateDetailsWithLock(int $expectedVersion, array $attributes): void
    {
        $affected = self::where('id', $this->id)
            ->where('version', $expectedVersion)
            ->update($attributes + ['version' => DB::raw('version + 1'), 'updated_at' => now()]);

        if ($affected === 0) {
            throw new RuntimeException('העסקה עודכנה על ידי משתמשת אחרת בינתיים — נא לרענן ולנסות שוב.');
        }

        $this->refresh();
        // A query update fires no model event: the handling tasks follow here.
        \App\Services\DealTasks::sync($this);
    }

    /**
     * The price before the deal's discount (2026-12-02) — its lines' sum.
     * agreed_amount is after the discount (afterDiscount()).
     */
    public function amountBeforeDiscount(): float
    {
        $this->loadMissing('items');

        return $this->items->isNotEmpty() ? round((float) $this->items->sum('amount'), 2) : (float) $this->agreed_amount;
    }

    public function hasDiscount(): bool
    {
        return (float) $this->discount_percent > 0;
    }

    /** The discount in shekels — before minus after. */
    public function discountAmount(): float
    {
        return $this->hasDiscount() ? round($this->amountBeforeDiscount() - $this->amountBeforeVat(), 2) : 0.0;
    }

    /** Israel's VAT rate, frozen on a deal (vat_percent) when its "כולל מע"מ" is ticked (2026-12-16). */
    public const VAT_PERCENT = 18.0;

    /** The deal includes VAT: agreed_amount is the final price with it, its invoice comes from a licensed dealer. */
    public function includesVat(): bool
    {
        return (float) $this->vat_percent > 0;
    }

    /** The price after the discount and before VAT — agreed_amount without its VAT. */
    public function amountBeforeVat(): float
    {
        return $this->includesVat()
            ? self::afterDiscount($this->amountBeforeDiscount(), $this->discount_percent)
            : (float) $this->agreed_amount;
    }

    /** The VAT in shekels — 0 without VAT. */
    public function vatAmount(): float
    {
        return $this->includesVat() ? round((float) $this->agreed_amount - $this->amountBeforeVat(), 2) : 0.0;
    }

    /** "18%". */
    public function vatLabel(): string
    {
        return rtrim(rtrim(number_format((float) ($this->vat_percent ?: self::VAT_PERCENT), 2, '.', ''), '0'), '.').'%';
    }

    /** $amount plus $percent % VAT. */
    public static function withVat(float|string $amount, float|string|null $percent): float
    {
        return round((float) $amount * (1 + (float) $percent / 100), 2);
    }

    /** The final price: $amount less the discount, plus VAT — the deal's agreed_amount. */
    public static function finalAmount(float|string $amount, float|string|null $discountPercent, float|string|null $vatPercent): float
    {
        return self::withVat(self::afterDiscount($amount, $discountPercent), $vatPercent);
    }

    /**
     * Why "כולל מע"מ" can no longer change, or null while it can: the amount
     * is locked, or the deal is already locked to an entity of the other kind.
     */
    public function vatLockReason(bool $includesVat): ?string
    {
        if ($reason = $this->amountLockReason()) {
            return $reason;
        }

        $entity = $this->businessEntity;

        if ($entity && $entity->isExempt() === $includesVat) {
            return "לעסקה כבר הופקו מסמכים ב-SUMIT מהעוסק \"{$entity->name}\" ({$entity->classification}) — לא ניתן לשנות את סימון המע\"מ.";
        }

        return null;
    }

    /** Whether $entity may issue this deal's invoice: a licensed dealer with VAT, an exempt one without (2026-12-16). */
    public function entityFitsVat(BusinessEntity $entity): bool
    {
        return $entity->isExempt() !== $this->includesVat();
    }

    /** $amount less $percent %. */
    public static function afterDiscount(float|string $amount, float|string|null $percent): float
    {
        return round((float) $amount * (1 - (float) $percent / 100), 2);
    }

    /**
     * The subscription's agreed price follows its line after the deal's
     * discount — called when the amount or the discount changes.
     */
    public function syncSubscriptionPrice(): void
    {
        $line = $this->items()->get()->first(fn ($item) => $item->isSubscriptionBundle());
        $subscription = $this->subscription;

        if ($line && $subscription) {
            $price = self::finalAmount($line->amount, $this->discount_percent, $this->vat_percent);

            if (abs($price - (float) $subscription->agreed_price) >= 0.005) {
                $subscription->update(['agreed_price' => $price]);
            }
        }
    }

    /** "10%" / "12.5%". */
    public function discountLabel(): string
    {
        return rtrim(rtrim(number_format((float) $this->discount_percent, 2, '.', ''), '0'), '.').'%';
    }

    /**
     * The invoice's lines: one per program/bundle sold at its price, then —
     * with a discount — a negative "הנחה X%" line, so they add up to the
     * agreed amount. Lines that don't add up (shouldn't happen) fall back to one.
     *
     * @return list<array{description: string, amount: float}>
     */
    public function invoiceLines(?string $suffix = null): array
    {
        $label = fn (string $item) => $suffix ? "{$item} — {$suffix}" : $item;
        $items = $this->items->filter(fn ($item) => (float) $item->amount > 0);
        $discount = $this->discountAmount();

        // Lines before VAT: an invoice adds its own VAT line (Document::syncVatLine()).
        $net = $this->amountBeforeVat();

        if ($items->isEmpty() || abs((float) $items->sum('amount') - $discount - $net) >= 0.005) {
            return [['description' => $label($this->itemsLabel()), 'amount' => $net]];
        }

        $lines = $items->map(fn ($item) => ['description' => $label($item->name_snapshot), 'amount' => (float) $item->amount])->values()->all();

        if ($discount > 0) {
            $lines[] = ['description' => 'הנחה '.$this->discountLabel(), 'amount' => -$discount];
        }

        return $lines;
    }

    /** Priced by number of students: the agreed amount is students × price per student. */
    public function isPricedPerStudent(): bool
    {
        return $this->price_per_student !== null;
    }

    /** students × price per student, or null when not priced per student. */
    public static function perStudentAmount(int|string|null $studentsCount, float|string|null $pricePerStudent): ?float
    {
        if ($pricePerStudent === null || $pricePerStudent === '' || $studentsCount === null || $studentsCount === '') {
            return null;
        }

        return round((int) $studentsCount * (float) $pricePerStudent, 2);
    }

    public function updatePaymentMethod(?int $paymentMethodId): void
    {
        if ($paymentMethodId !== $this->payment_method_id) {
            $this->update(['payment_method_id' => $paymentMethodId]);
        }
    }

    /**
     * FR-8.19 (this stage's slice): the only place a Payment row is ever
     * created, guarded by the exact same optimistic-locking pattern as
     * updateStatusWithLock() above — the caller supplies the deal's
     * `version`; the atomic `WHERE id = ? AND version = ?` update is what
     * actually "reserves" this recording, so two users recording a payment
     * on the same deal at the same time can never both succeed against a
     * stale version (one gets the friendly conflict below and must reload).
     *
     * FR-4.32/FR-4.33: the deal only flips to PAID_STATUS_NAME once the sum
     * of its payments (including this one) reaches agreed_amount — a
     * partial payment leaves the deal's current status untouched.
     *
     * FR-4.39/FR-4.40: $amount is accepted as-is even when it differs from
     * agreed_amount (e.g. a network-institution branch paying a
     * network-negotiated amount) — never blocked here, only tracked.
     *
     * @throws RuntimeException on a version conflict, or when no payment
     *                          method is given and the deal has none.
     */
    public function recordPayment(int $expectedVersion, float $amount, ?string $paymentDate = null, ?int $paymentMethodId = null, ?string $checkNumber = null, ?string $checkDueDate = null): Payment
    {
        // The payment's own method; the deal's planned one when none is given.
        $method = PaymentMethod::find($paymentMethodId ?? $this->payment_method_id);

        if (! $method) {
            throw new RuntimeException('יש לבחור אמצעי תשלום לפני רישום תשלום.');
        }

        if ($amount <= 0) {
            throw new RuntimeException('סכום התשלום חייב להיות גדול מאפס.');
        }

        return DB::transaction(function () use ($expectedVersion, $amount, $paymentDate, $method, $checkNumber, $checkDueDate) {
            $isCheck = $method->type === 'check';
            // A check doesn't pay the deal yet — only once it clears and is receipted.
            $prospectiveTotal = $this->totalPaid() + ($isCheck ? 0 : $amount);
            $becomesFullyPaid = $prospectiveTotal >= $this->amountDue();

            $attributes = ['version' => DB::raw('version + 1')];

            // A cancelled deal stays cancelled — paying off what's left after its
            // credit doesn't reopen it as "שולמה" (refreshPaidStatus() does the same).
            if ($becomesFullyPaid && ! in_array($this->status?->name, [self::PAID_STATUS_NAME, self::CANCELLED_STATUS_NAME], true)) {
                $paidStatus = StatusDefinition::firstOrCreate(
                    ['scope' => 'deal', 'name' => self::PAID_STATUS_NAME],
                    ['is_active' => true, 'sort_order' => 3],
                );
                $attributes['status_id'] = $paidStatus->id;
                $attributes['status_changed_at'] = now();
                $attributes['completed_at'] = $this->completed_at ?? now();
            }

            $affected = self::where('id', $this->id)
                ->where('version', $expectedVersion)
                ->update($attributes);

            if ($affected === 0) {
                throw new RuntimeException('העסקה עודכנה על ידי משתמשת אחרת בינתיים — נא לרענן ולנסות שוב.');
            }

            // A check waits until it clears and is receipted (Payment::syncStatus()).
            $paymentStatus = StatusDefinition::firstOrCreate(
                ['scope' => 'payment', 'name' => $isCheck ? Payment::STATUS_PENDING_NAME : Payment::STATUS_SETTLED_NAME],
                ['is_active' => true, 'sort_order' => $isCheck ? 1 : 2],
            );

            $payment = $this->payments()->create([
                'payment_method_id' => $method->id,
                'status_id' => $paymentStatus->id,
                'amount' => $amount,
                'check_status' => $isCheck ? Payment::CHECK_RECEIVED : null,
                'check_number' => $isCheck ? ($checkNumber ?: null) : null,
                'check_due_date' => $isCheck ? ($checkDueDate ?: null) : null,
                'payment_date' => $paymentDate ?? now(),
                'cleared_date' => null,
            ]);

            $this->refresh();

            return $payment;
        });
    }

    /**
     * Corrects a mistaken payment (Payment::isEditable() only) — same
     * optimistic lock as recordPayment(), and the deal's paid status follows
     * the new total.
     *
     * @param  array{amount: float, payment_date: string, check_number?: ?string, check_due_date?: ?string, check_bank_number?: ?string, check_branch_number?: ?string, check_account_number?: ?string}  $attributes
     *
     * @throws RuntimeException on a version conflict, a non-editable payment, or a non-positive amount.
     */
    public function updatePayment(int $expectedVersion, Payment $payment, array $attributes): void
    {
        $this->assertPaymentEditable($payment);

        if ((float) $attributes['amount'] <= 0) {
            throw new RuntimeException('סכום התשלום חייב להיות גדול מאפס.');
        }

        if (! $payment->isCheck()) {
            $attributes = array_intersect_key($attributes, array_flip(['amount', 'payment_date']));
        }

        DB::transaction(function () use ($expectedVersion, $payment, $attributes) {
            $this->bumpVersion($expectedVersion);
            $payment->update($attributes);
            $this->refreshPaidStatus();
        });
    }

    /**
     * Removes a mistaken payment (Payment::isEditable() only) — a logical
     * delete; the deal's paid status follows the new total.
     *
     * @throws RuntimeException on a version conflict or a non-editable payment.
     */
    public function deletePayment(int $expectedVersion, Payment $payment): void
    {
        $this->assertPaymentEditable($payment);

        DB::transaction(function () use ($expectedVersion, $payment) {
            $this->bumpVersion($expectedVersion);
            $payment->delete();
            $this->refreshPaidStatus();
        });
    }

    private function assertPaymentEditable(Payment $payment): void
    {
        if ($payment->deal_id !== $this->id) {
            throw new RuntimeException('התשלום אינו שייך לעסקה זו.');
        }

        if (! $payment->isEditable()) {
            throw new RuntimeException('לא ניתן לערוך או למחוק תשלום שהופקה עבורו קבלה, שהתקבל דרך SUMIT או צ\'ק שכבר נפרע.');
        }
    }

    private function bumpVersion(int $expectedVersion): void
    {
        $affected = self::where('id', $this->id)->where('version', $expectedVersion)->update(['version' => DB::raw('version + 1')]);

        if ($affected === 0) {
            throw new RuntimeException('העסקה עודכנה על ידי משתמשת אחרת בינתיים — נא לרענן ולנסות שוב.');
        }
    }

    /**
     * After a payment is corrected/removed, a check cleared or a receipt
     * issued: fully paid → "שולמה" (as recordPayment() does); a "שולמה" deal
     * no longer fully paid goes back to "נשלחה חשבונית" (or "פתוחה" with no
     * issued invoice). A cancelled deal keeps its status.
     */
    public function refreshPaidStatus(): void
    {
        $this->refresh();
        $statusName = $this->status?->name;

        // Each payment's own status follows the same events (cleared, receipted, edited).
        $this->payments()->with(['paymentMethod', 'receipt'])->get()->each->syncStatus();

        if ($statusName === self::CANCELLED_STATUS_NAME) {
            return;
        }

        $fullyPaid = $this->totalPaid() >= $this->amountDue();

        if ($fullyPaid && $statusName !== self::PAID_STATUS_NAME) {
            $status = StatusDefinition::firstOrCreate(['scope' => 'deal', 'name' => self::PAID_STATUS_NAME], ['is_active' => true, 'sort_order' => 3]);
            $this->update(['status_id' => $status->id, 'completed_at' => $this->completed_at ?? now()]);
        } elseif (! $fullyPaid && $statusName === self::PAID_STATUS_NAME) {
            $name = $this->issuedInvoice() ? 'נשלחה חשבונית' : self::DEFAULT_STATUS_NAME;
            $status = StatusDefinition::firstOrCreate(['scope' => 'deal', 'name' => $name], ['is_active' => true, 'sort_order' => $name === self::DEFAULT_STATUS_NAME ? 1 : 2]);
            $this->update(['status_id' => $status->id, 'completed_at' => null]);
        }
    }

    /**
     * Several checks received together (often post-dated, one per month) —
     * each a check payment of its own with its number and due date; its
     * receipt is issued when it clears. All or none: a failure records none.
     *
     * @param  array<int, array{number: string, due_date: string, amount: float|string, bank?: ?string, branch?: ?string, account?: ?string}>  $checks
     * @return array<int, Payment>
     *
     * @throws RuntimeException on a version conflict or when there's no check.
     */
    public function recordChecks(int $expectedVersion, array $checks, ?int $paymentMethodId = null): array
    {
        $method = PaymentMethod::find($paymentMethodId) ?? PaymentMethod::forType('check');

        if ($method->type !== 'check') {
            throw new RuntimeException("אמצעי התשלום שנבחר אינו צ'קים.");
        }

        if ($checks === []) {
            throw new RuntimeException("יש להזין לפחות צ'ק אחד.");
        }

        return DB::transaction(function () use ($expectedVersion, $checks, $method) {
            $version = $expectedVersion;
            $payments = [];

            foreach ($checks as $check) {
                $payment = $this->recordPayment($version, (float) $check['amount'], null, $method->id, (string) $check['number'], (string) $check['due_date']);
                $payment->update([
                    'check_bank_number' => filled($check['bank'] ?? null) ? (int) $check['bank'] : null,
                    'check_branch_number' => filled($check['branch'] ?? null) ? trim((string) $check['branch']) : null,
                    'check_account_number' => filled($check['account'] ?? null) ? trim((string) $check['account']) : null,
                ]);
                $payments[] = $payment;
                $version = $this->version;
            }

            return $payments;
        });
    }

    /** Payment pages sent to the customer for this deal (PaymentLink). */
    public function paymentLinks(): HasMany
    {
        return $this->hasMany(PaymentLink::class)->orderByDesc('id');
    }

    /**
     * Records a payment SUMIT already took — a paid payment page
     * (PaymentLink::complete()) or a standing-order collection found by the
     * payment sync (sumit:sync-payments). $sumitPayment is SUMIT's Payment
     * object. Recorded once per SUMIT payment ID, however many times it's
     * seen (the customer's return from the payment page and the sync can
     * both report it). SUMIT already issued the receipt for these
     * (DocumentID) and emailed it, so none is issued here — it's linked.
     *
     * Returns null for a payment SUMIT reports as not valid.
     */
    public function recordSumitPayment(array $sumitPayment, ExternalOperationRunner $runner, string $methodType = 'card'): ?Payment
    {
        $sumitId = (string) ($sumitPayment['ID'] ?? '');

        if ($sumitId === '' || ! ($sumitPayment['ValidPayment'] ?? false)) {
            return null;
        }

        $lock = Cache::lock("sumit-payment-{$sumitId}", 60);
        $lock->block(30);

        try {
            if ($existing = Payment::where('sumit_payment_id', $sumitId)->first()) {
                return $existing;
            }

            $this->refresh();
            $documentId = (string) ($sumitPayment['DocumentID'] ?? '');
            $documentId = $documentId !== '' && $documentId !== '0' ? $documentId : null;

            $payment = $this->recordPayment($this->version, (float) $sumitPayment['Amount'], $sumitPayment['Date'] ?? null, PaymentMethod::forType($methodType)->id);
            $payment->update(['sumit_payment_id' => $sumitId, 'sumit_document_id' => $documentId]);

            if ($documentId) {
                Receipt::linkIssuedBySumit($this, $payment, $documentId, $runner);
                // SUMIT emailed it to the customer card's address (the first
                // billing address) — the other accounting contacts get a copy.
                app(SummitClient::class)->emailCopies($this, $documentId, array_slice($this->billingEmails(), 1), $runner);
            }

            return $payment;
        } finally {
            $lock->release();
        }
    }

    /**
     * Build-plan 12 — PRD §1.4 "סליקת אשראי": an explicit, user-triggered
     * action (never automatic on recordPayment() — the secretary decides
     * when to actually run the card) that charges via Summit FIRST, and only
     * records the local Payment once Summit confirms it (unlike every other
     * payment method, where the money already changed hands before the
     * secretary opens this screen). recordPayment() still enforces every one
     * of its own rules (FR-4.30 payment method, FR-8.19 lock) exactly as for
     * any other payment.
     *
     * @throws RuntimeException when the deal's payment method isn't a card,
     *                          or Summit declines/fails the charge.
     */
    public function chargeCardViaSummit(int $expectedVersion, float $amount, ExternalOperationRunner $runner, SummitClient $summit): Payment
    {
        // The version check must come before the card is charged: once SUMIT
        // took the money, the payment is recorded no matter what (below).
        if ((int) self::whereKey($this->id)->value('version') !== $expectedVersion) {
            throw new RuntimeException('העסקה עודכנה על ידי משתמשת אחרת בינתיים — נא לרענן ולנסות שוב.');
        }

        $operation = $runner->run(
            'summit',
            'card_charge',
            'user_action',
            fn () => $summit->chargeCard($this, $amount),
            [
                'deal_id' => $this->id,
                'description' => "סליקת אשראי בסך ₪{$amount} עבור עסקה #{$this->id}",
            ],
        );

        if ($operation->failed()) {
            throw new RuntimeException("הסליקה מול Summit נכשלה: {$operation->error_message}");
        }

        // The card was charged — record it against the current version even if
        // the deal changed meanwhile, so a charge is never left unrecorded.
        return $this->recordPayment((int) self::whereKey($this->id)->value('version'), $amount, null, PaymentMethod::forType('card')->id);
    }

    /**
     * Build-plan 12 — PRD §1.4 "ניהול הוראות קבע": sets up the monthly
     * recurring charge in SUMIT (SummitClient::registerStandingOrder()).
     * SUMIT charges the first month at once — that payment and its receipt
     * are recorded right here — and every later month by itself; the payment
     * sync (sumit:sync-payments) records those as they're collected, finding
     * this deal by the recurring item IDs kept as the operation's reference
     * (standingOrderItemIds()). SUMIT issues and emails each month's receipt
     * (FR-4.27 — automatic, no staff action).
     *
     * @throws RuntimeException when one is already registered, the deal is
     *                          paid or its subscription cancelled, or SUMIT
     *                          fails the request.
     */
    public function registerStandingOrderWithSummit(ExternalOperationRunner $runner, SummitClient $summit, ?float $monthly = null): ?Payment
    {
        if ($this->standingOrderItemIds() !== []) {
            throw new RuntimeException('לעסקה זו כבר נרשמה הוראת קבע ב-SUMIT — רישום נוסף יחייב את הלקוחה פעמיים.');
        }

        if ($this->outstandingBalance() <= 0) {
            throw new RuntimeException('העסקה שולמה במלואה — אין מה לגבות בהוראת קבע.');
        }

        if ($this->subscription && ! $this->subscription->isActive()) {
            throw new RuntimeException('המנוי של העסקה אינו פעיל — לא ניתן לרשום עבורו הוראת קבע.');
        }

        $result = [];
        $plan = $this->standingOrderPlan($monthly);

        $operation = $runner->run(
            'summit',
            'standing_order_registered',
            'user_action',
            function () use ($summit, $plan, &$result) {
                $result = $summit->registerStandingOrder($this, $plan);

                return implode(',', (array) ($result['RecurringCustomerItemIDs'] ?? []));
            },
            [
                'deal_id' => $this->id,
                'description' => "רישום הוראת קבע מול Summit עבור עסקה #{$this->id}",
            ],
        );

        if ($operation->failed()) {
            throw new RuntimeException("רישום הוראת הקבע מול Summit נכשל: {$operation->error_message}");
        }

        $firstCharge = (array) ($result['Payment'] ?? []);

        return $firstCharge
            ? $this->recordSumitPayment($firstCharge + ['DocumentID' => $result['DocumentID'] ?? null, 'Amount' => $plan['monthly']], $runner, 'recurring')
            : null;
    }

    /**
     * What the standing order charges: $monthly (or, by default, the
     * subscription's monthly payment — the whole balance with no
     * subscription) for as many months as the balance still needs. When the
     * deal was already paid in part — typically the first month, paid through
     * a standing-order payment link, which is also how the customer's card
     * gets saved in SUMIT — it starts next month, so that month isn't charged
     * twice.
     *
     * @return array{monthly: float, months: int, startDate: ?string}
     */
    public function standingOrderPlan(?float $monthly = null): array
    {
        $balance = $this->outstandingBalance();
        $monthly = min($monthly ?? ($this->subscription?->monthlyPayment() ?? $balance), $balance);

        return [
            'monthly' => round($monthly, 2),
            'months' => $monthly > 0 ? max(1, (int) ceil(round($balance / $monthly, 2))) : 1,
            'startDate' => $this->payments()->exists() ? now()->addMonthNoOverflow()->toDateString() : null,
        ];
    }

    /**
     * What the deal's registered standing order is still expected to collect:
     * it was sized to the balance owed when it was registered, so it's that
     * balance less what it has collected since. Null with no standing order,
     * or once the user marked it stopped in SUMIT (markStandingOrderStopped()).
     */
    public function standingOrderRemaining(): ?float
    {
        $registeredAt = ExternalOperation::where('deal_id', $this->id)
            ->where('system', 'summit')
            ->where('operation_type', 'standing_order_registered')
            ->where('status', ExternalOperation::STATUS_SUCCESS)
            ->min('created_at');

        if (! $registeredAt || $this->standingOrderStopped()) {
            return null;
        }

        $settled = $this->payments()->with('paymentMethod')->get()->filter(fn (Payment $payment) => $payment->isSettled());
        $paidBefore = $settled->filter(fn (Payment $payment) => $payment->created_at < $registeredAt)->sum('amount');
        $collectedSince = $settled->filter(fn (Payment $payment) => $payment->created_at >= $registeredAt && $payment->paymentMethod?->type === 'recurring')->sum('amount');

        return max(0.0, $this->amountDue() - $paidBefore - $collectedSince);
    }

    public function standingOrderStopped(): bool
    {
        return ExternalOperation::where('deal_id', $this->id)->where('operation_type', 'standing_order_stopped')->exists();
    }

    /**
     * SUMIT has no API to stop a standing order: the user stops it there, then
     * marks it here so it no longer counts as money on its way.
     */
    public function markStandingOrderStopped(): void
    {
        ExternalOperation::create([
            'deal_id' => $this->id,
            'triggered_by_user_id' => auth()->id(),
            'system' => 'summit',
            'operation_type' => 'standing_order_stopped',
            'trigger_source' => 'user_action',
            'status' => ExternalOperation::STATUS_SUCCESS,
            'attempted_at' => now(),
            'completed_at' => now(),
        ]);
    }

    /**
     * Risk of the customer paying twice or more than she owes: what was paid
     * plus everything still on its way — checks not yet cleared, payment
     * links not yet paid, a standing order still collecting — comes to more
     * than the deal's amount due. Null when there's no such risk, or the
     * deal is cancelled (cancelling has its own standing-order warning).
     *
     * @return ?array{due: float, paid: float, committed: float, checks: \Illuminate\Support\Collection, links: \Illuminate\Support\Collection, standingOrder: ?float}
     */
    public function paymentRisk(): ?array
    {
        if ($this->status?->name === self::CANCELLED_STATUS_NAME) {
            return null;
        }

        return $this->committedPayments();
    }

    /**
     * Asked before a new payment, check, or payment link is recorded: the
     * warning to confirm when $amount on top of what was paid and is still
     * on its way would come to more than the amount due — null when it
     * wouldn't. A payment above the balance gets a SUMIT receipt right away,
     * which can't be taken back, so a typo must be caught before, not after.
     */
    public function overpaymentWarning(float $amount): ?string
    {
        $due = $this->amountDue();
        $committed = $this->committedPayments(always: true)['committed'];

        if ($committed + $amount <= $due + 0.005) {
            return null;
        }

        return 'הסכום (₪'.number_format($amount, 2).') גבוה מהיתרה לתשלום (₪'.number_format(max(0.0, $due - $committed), 2).').'
            ."\nהקבלה שתופק עליו היא סופית. לרשום בכל זאת?";
    }

    /** @return ?array{due: float, paid: float, committed: float, checks: \Illuminate\Support\Collection, links: \Illuminate\Support\Collection, standingOrder: ?float} */
    private function committedPayments(bool $always = false): ?array
    {
        $due = $this->amountDue();
        $paid = $this->totalPaid();
        $checks = $this->pendingChecks();
        $links = $this->paymentLinks()->where('status', PaymentLink::STATUS_PENDING)->get()->reject->isExpired()->values();
        $standingOrder = $this->standingOrderRemaining();
        $committed = $paid + $checks->sum('amount') + $links->sum('amount') + ($standingOrder ?? 0);

        if (! $always && $committed <= $due + 0.005) {
            return null;
        }

        return compact('due', 'paid', 'committed', 'checks', 'links', 'standingOrder');
    }

    /** SUMIT's recurring item IDs of this deal's registered standing order (empty when none). */
    public function standingOrderItemIds(): array
    {
        return ExternalOperation::where('deal_id', $this->id)
            ->where('system', 'summit')
            ->where('operation_type', 'standing_order_registered')
            ->where('status', ExternalOperation::STATUS_SUCCESS)
            ->pluck('external_reference')
            ->flatMap(fn ($reference) => array_filter(explode(',', (string) $reference)))
            ->values()
            ->all();
    }
}

