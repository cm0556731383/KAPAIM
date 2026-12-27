<?php

namespace App\Models;

use App\Services\Integrations\ExternalOperationRunner;
use App\Services\Integrations\SmoveClient;
use App\Services\SmoveContactMatch;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Build-plan 10 — MAILING_MEMBERSHIP. Every membership change in this app
 * flows through addLead()/addCustomer()/removeCustomer() below — nothing
 * else should touch this table directly. Removal NEVER hard-deletes a row
 * (this codebase's universal convention) — membership_status flips to
 * 'removed' with removed_at stamped instead, and a later re-join reuses
 * (rather than duplicates) the same row, keyed by (mailing_list_id,
 * customer_id) or (mailing_list_id, lead_id).
 *
 * lead_id exists ahead of docs/erd.md's bare block — see the
 * mailing_memberships migration's docblock for why (FR-1.17's "a lead, not
 * yet a customer, joins the primary list" needs a real FK to hang that row
 * on) — Lead::convertToCustomer() backfills customer_id onto the same row.
 *
 * Build-plan 12: every join/removal below also pushes to Smove via
 * pushToSmove() — a real HTTP call, but never blocking or rolling back the
 * local membership row above it, which is always written first and stays
 * the source of truth (1.5) regardless of whether the push succeeds (see
 * ExternalOperationRunner's docblock for why).
 */
#[Fillable(['mailing_list_id', 'lead_id', 'customer_id', 'supplier_id', 'membership_status', 'joined_at', 'removed_at'])]
class MailingMembership extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_REMOVED = 'removed';

    /** Emails (lower-cased) not to push to Smove right now — see withoutPushing(). */
    private static array $skipSmoveEmails = [];

    /**
     * Runs $callback with no Smove push for these emails. The customer import
     * uses it for contacts already on the Smove list: they're linked, never
     * re-joined, since a join resets a confirmed contact's consent (see
     * SmoveClient::syncMailingListMembership()) and would resubscribe one who
     * unsubscribed.
     */
    public static function withoutPushing(array $emails, \Closure $callback): mixed
    {
        $previous = self::$skipSmoveEmails;
        self::$skipSmoveEmails = array_merge($previous, array_map(fn ($email) => mb_strtolower(trim((string) $email)), $emails));

        try {
            return $callback();
        } finally {
            self::$skipSmoveEmails = $previous;
        }
    }

    /** Emails (lower-cased) that couldn't be checked against Smove — see deferring(). */
    private static array $deferSmoveEmails = [];

    /**
     * Runs $callback with these emails' joins kept for later (SmovePendingSync)
     * instead of pushed: Smove was down when they were looked up, so whether
     * they're already there is checked by smove:sync-pending before joining.
     */
    public static function deferring(array $emails, \Closure $callback): mixed
    {
        $previous = self::$deferSmoveEmails;
        self::$deferSmoveEmails = array_merge($previous, array_map(SmovePendingSync::normalize(...), $emails));

        try {
            return $callback();
        } finally {
            self::$deferSmoveEmails = $previous;
        }
    }

    protected function casts(): array
    {
        return [
            'joined_at' => 'datetime',
            'removed_at' => 'datetime',
        ];
    }

    public function mailingList(): BelongsTo
    {
        return $this->belongsTo(MailingList::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * FR-1.17/FR-5.21: a brand-new lead joining the primary list, before any
     * customer exists.
     *
     * Only pushes to Smove when the membership is actually new/reactivated
     * (never for an already-active one) — Smove's own /Contacts endpoint
     * treats a repeated `lists_ToSubscribe` on an already-subscribed contact
     * as a fresh subscription request, which resets `canReceiveEmails` back
     * to false pending re-confirmation (confirmed empirically 2026-09-06:
     * re-posting the exact same join payload for an already-confirmed real
     * Smove contact flipped its canReceiveEmails from true to false). A
     * caller that just wants Smove's display name refreshed (e.g. after a
     * school rename) piggybacks on this method — that's a much smaller
     * tradeoff (a stale name in Smove) than silently revoking a lead's
     * mailing consent on every unrelated edit.
     */
    public static function addLead(MailingList $list, Lead $lead): self
    {
        $membership = self::firstOrNew(['mailing_list_id' => $list->id, 'lead_id' => $lead->id]);
        $wasActive = $membership->exists && $membership->membership_status === self::STATUS_ACTIVE;

        if (! $membership->exists) {
            $membership->joined_at = now();
        }

        $membership->membership_status = self::STATUS_ACTIVE;
        $membership->removed_at = null;
        $membership->save();

        if (! $wasActive) {
            self::pushToSmove('join', $list, [
                'email' => $lead->email,
                'name' => $lead->school?->name ?? $lead->email,
            ], ['lead_id' => $lead->id]);
        }

        return $membership;
    }

    /**
     * FR-5.21-FR-5.23: joins (or re-activates a previously removed
     * membership for) $customer on $list — safe to call repeatedly for the
     * same customer/list pair (see addLead()'s docblock above for why the
     * Smove push itself is skipped when the membership was already active —
     * same reasoning applies here for the several "re-push to refresh the
     * Smove display name" callers in ⚡customer-detail.blade.php).
     *
     * 2026-09-08 fix: pushes EVERY contact with an email (contactsToSync()),
     * not just the first primary one — a customer can have more than one
     * contact (FR-2.8: "one or more" primary), and each needs its own Smove
     * contact for a mailing-list send to actually reach them. See
     * syncContact() below for the equally-necessary other half: a contact
     * added *after* this membership is already active, which this method
     * alone would never re-push (by design, per the docblock above).
     */
    public static function addCustomer(MailingList $list, Customer $customer): self
    {
        $membership = self::firstOrNew(['mailing_list_id' => $list->id, 'customer_id' => $customer->id]);
        $wasActive = $membership->exists && $membership->membership_status === self::STATUS_ACTIVE;

        if (! $membership->exists) {
            $membership->joined_at = now();
        }

        $membership->membership_status = self::STATUS_ACTIVE;
        $membership->removed_at = null;
        $membership->save();

        if ($wasActive) {
            return $membership;
        }

        foreach (self::contactsToSync($customer) as $contact) {
            self::pushToSmove('join', $list, $contact, ['customer_id' => $customer->id]);
        }

        return $membership;
    }

    /**
     * 2026-09-08 request: "when adding another contact to a customer, send
     * them to Smove too, so an email to the customer reaches every
     * contact." addCustomer()/removeCustomer() only push at the moment the
     * CUSTOMER's overall list membership changes — adding a second (or
     * third) CONTACT row to an already-active customer never touches Smove
     * at all otherwise (addCustomer() deliberately no-ops once already
     * active). Call this right after creating a new Contact
     * (⚡customer-detail.blade.php's addContact()) to join it, individually,
     * to every list $customer is CURRENTLY an active member of — tagged
     * with its own externalId (contactsToSync()) so Smove holds one
     * traceable record per Contact row rather than merging them under a
     * single shared name/email.
     */
    public static function syncContact(Customer $customer, Contact $contact): void
    {
        if (empty($contact->email) || $contact->isAccountingOnly()) {
            return;
        }

        $lists = self::where('customer_id', $customer->id)
            ->where('membership_status', self::STATUS_ACTIVE)
            ->with('mailingList')
            ->get()
            ->pluck('mailingList')
            ->filter();

        foreach ($lists as $list) {
            self::pushToSmove('join', $list, [
                'email' => $contact->email,
                'name' => $contact->name,
                'external_id' => "contact-{$contact->id}",
                'contact_id' => $contact->id,
            ], ['customer_id' => $customer->id, 'contact_id' => $contact->id]);
        }
    }

    /**
     * Contacts that reached the customer card from a returning customer's lead
     * (Lead::joinReturningCustomer(), business owner's request, 2026-12-23):
     * they join Smove by the same rules as one added on the card — see
     * SmoveContactMatch. One already on the Smove list is only linked, never
     * re-joined. When Smove can't be read nobody is joined blindly:
     * they wait for it, like any contact added meanwhile (deferring()).
     *
     * @param  array<int, int>  $contactIds
     */
    public static function syncJoinedContacts(Customer $customer, array $contactIds): void
    {
        // Read again: the deal opened from a confirmed quote may have joined them already.
        $contacts = Contact::whereKey($contactIds)->whereNull('smove_contact_id')->get()
            ->filter(fn (Contact $contact) => filled($contact->email) && ! $contact->isAccountingOnly())
            ->keyBy('id');

        if ($contacts->isEmpty()) {
            return;
        }

        $result = app(SmoveContactMatch::class)->find(
            $contacts->map(fn (Contact $contact) => ['name' => (string) $contact->name, 'email' => $contact->email])->all(),
            $customer->id,
        );

        [$links, $noPush] = SmoveContactMatch::linksAndNoPush($result['matches']);

        self::deferring($result['unchecked'], fn () => self::withoutPushing($noPush, function () use ($customer, $contacts, $links) {
            foreach ($contacts as $contact) {
                if ($link = $links[mb_strtolower(trim((string) $contact->email))] ?? null) {
                    $contact->update(['smove_contact_id' => $link['id']]);
                }

                self::syncContact($customer, $contact);
            }
        }));
    }

    /** Every CONTACT row (2026-09-08: all of them, not just the primary; 2026-11-16: minus accounting-only ones, which get accounting mail only) with a real email, shaped for pushToSmove()'s $contact param — tagged with a per-contact externalId so Smove keeps one distinct record per row. */
    private static function contactsToSync(Customer $customer, bool $includeAccountingOnly = false): array
    {
        return $customer->contacts()
            ->get()
            ->filter(fn (Contact $contact) => filled($contact->email) && ($includeAccountingOnly || ! $contact->isAccountingOnly()))
            ->map(fn (Contact $contact) => [
                'email' => $contact->email,
                'name' => $contact->name,
                'external_id' => "contact-{$contact->id}",
                'contact_id' => $contact->id,
            ])
            ->all();
    }

    /**
     * Build-plan 11 (FR-5.26/FR-6.14-15): a new supplier joining the
     * singleton "ספקים" list — same idempotent shape as addCustomer() above,
     * keyed by (mailing_list_id, supplier_id).
     */
    public static function addSupplier(MailingList $list, Supplier $supplier): self
    {
        $membership = self::firstOrNew(['mailing_list_id' => $list->id, 'supplier_id' => $supplier->id]);
        $wasActive = $membership->exists && $membership->membership_status === self::STATUS_ACTIVE;

        if (! $membership->exists) {
            $membership->joined_at = now();
        }

        $membership->membership_status = self::STATUS_ACTIVE;
        $membership->removed_at = null;
        $membership->save();

        if (! $wasActive) {
            self::pushToSmove('join', $list, [
                'email' => $supplier->email,
                'name' => $supplier->name,
            ], []);
        }

        return $membership;
    }

    /** A deleted supplier leaves the "ספקים" list — same logical removal as removeCustomer() below. */
    public static function removeSupplier(MailingList $list, Supplier $supplier): void
    {
        $affected = self::where('mailing_list_id', $list->id)
            ->where('supplier_id', $supplier->id)
            ->where('membership_status', self::STATUS_ACTIVE)
            ->update(['membership_status' => self::STATUS_REMOVED, 'removed_at' => now()]);

        if ($affected > 0) {
            self::pushToSmove('remove', $list, ['email' => $supplier->email, 'name' => $supplier->name], []);
        }
    }

    /**
     * FR-5.24: a logical removal only — flips membership_status, never
     * deletes the row. A no-op if $customer has no active membership on
     * $list to begin with.
     *
     * 2026-09-08: unsubscribes every contact (contactsToSync()), matching
     * addCustomer() joining every contact — a secondary contact synced in
     * by syncContact() would otherwise stay subscribed in Smove forever
     * after the customer's own membership on this list ends.
     */
    public static function removeCustomer(MailingList $list, Customer $customer): void
    {
        $affected = self::where('mailing_list_id', $list->id)
            ->where('customer_id', $customer->id)
            ->where('membership_status', self::STATUS_ACTIVE)
            ->update(['membership_status' => self::STATUS_REMOVED, 'removed_at' => now()]);

        if ($affected > 0) {
            // Including accounting-only contacts, in case one was joined before that rule.
            foreach (self::contactsToSync($customer, includeAccountingOnly: true) as $contact) {
                // Smove keeps ONE contact per email: an email another customer still
                // on this list also uses must stay subscribed for that customer.
                if (self::emailUsedByAnotherActiveCustomer($list, $customer, $contact['email'])) {
                    continue;
                }

                self::pushToSmove('remove', $list, $contact, ['customer_id' => $customer->id]);
            }
        }
    }

    /**
     * Build-plan 12: fire-and-forget best-effort Smove push, shared by every
     * factory method above — never throws (ExternalOperationRunner swallows
     * SmoveClient's RuntimeException, including "not configured yet", into a
     * failed EXTERNAL_OPERATION + ACTIVITY_LOG row) and never returns
     * anything the caller needs, since the local membership row above it is
     * already the durable fact.
     */
    /**
     * A contact with no email yet (e.g. no primary Contact set on the
     * customer) is a normal, unremarkable state — not a Smove failure worth
     * recording — so it's skipped here entirely, same as ProcessMaterial
     * Reminders/ProcessExpenseReminders skip a reminder for the same reason.
     *
     * 2026-11-07, the business owner's decision: 'join' is pushed to Smove
     * even when the contact already exists there with confirmed consent
     * (the earlier skip via SmoveClient::hasConfirmedConsent() is gone), so
     * contacts already in Smove get added to the system's list too. The
     * join request itself sends canReceiveEmails: true.
     *
     * Since 2026-10-14 there is exactly one Smove list (SmoveClient::listId())
     * — every join targets it, whichever local list $list is, so a contact
     * confirms once and every later local list join (a program, the
     * subscribers list) is purely local.
     */
    /**
     * A contact's email was changed (on every customer sharing it — the
     * shared-contact question in ⚡customer-detail.blade.php): the old address
     * leaves the Smove list, unless something here still uses it — another
     * contact, or a lead/supplier on a list (Smove keeps one contact per email).
     */
    public static function removeEmailIfUnused(string $email, array $context = []): void
    {
        $email = mb_strtolower(trim($email));

        if ($email === '') {
            return;
        }

        $sameEmail = fn ($query) => $query->whereRaw('LOWER(TRIM(email)) = ?', [$email]);
        $active = self::where('membership_status', self::STATUS_ACTIVE);

        if (Contact::where($sameEmail)->exists()
            || (clone $active)->whereIn('lead_id', Lead::where($sameEmail)->select('id'))->exists()
            || (clone $active)->whereIn('supplier_id', Supplier::where($sameEmail)->select('id'))->exists()) {
            return;
        }

        self::pushToSmove('remove', MailingList::primaryList(), ['email' => $email], $context);
    }

    /** Whether someone active on a mailing list here (customer's contact, lead or supplier) still uses this email. */
    public static function emailShouldBeListed(string $email): bool
    {
        $sameEmail = fn ($query) => $query->whereRaw('LOWER(TRIM(email)) = ?', [SmovePendingSync::normalize($email)]);
        $active = self::where('membership_status', self::STATUS_ACTIVE);

        return Contact::where($sameEmail)->receivesGeneralMail()
            ->whereIn('customer_id', (clone $active)->whereNotNull('customer_id')->select('customer_id'))->exists()
            || (clone $active)->whereIn('lead_id', Lead::where($sameEmail)->select('id'))->exists()
            || (clone $active)->whereIn('supplier_id', Supplier::where($sameEmail)->select('id'))->exists();
    }

    private static function emailUsedByAnotherActiveCustomer(MailingList $list, Customer $customer, string $email): bool
    {
        $activeCustomers = self::where('mailing_list_id', $list->id)
            ->where('membership_status', self::STATUS_ACTIVE)
            ->whereNotNull('customer_id')
            ->where('customer_id', '!=', $customer->id)
            ->select('customer_id');

        return Contact::whereIn('customer_id', $activeCustomers)
            ->whereRaw('LOWER(TRIM(email)) = ?', [mb_strtolower(trim($email))])
            ->exists();
    }

    private static function pushToSmove(string $action, MailingList $list, array $contact, array $context): void
    {
        if (empty($contact['email'])) {
            return;
        }

        if (in_array(mb_strtolower(trim($contact['email'])), self::$skipSmoveEmails, true)) {
            // On the list and staying there: a removal still waiting for Smove is off.
            SmovePendingSync::forEmail($contact['email'])?->finish();

            return;
        }

        // Smove holds one list for everyone (SmoveClient::listId()): leaving a
        // program/subscribers list here still leaves the contact on it — only
        // leaving the general list would mean leaving Smove's list.
        if ($action === 'remove' && $list->list_type !== MailingList::TYPE_PRIMARY) {
            return;
        }

        $smove = app(SmoveClient::class);
        $pending = SmovePendingSync::forEmail($contact['email']);

        // Smove couldn't be asked about this email yet: smove:sync-pending asks, then joins.
        $unchecked = $action === 'join' && ($pending?->unchecked
            || in_array(SmovePendingSync::normalize($contact['email']), self::$deferSmoveEmails, true));

        if ($unchecked || ($smove->isConfigured() && SmovePendingSync::smoveJustFailed())) {
            SmovePendingSync::queue($action, $contact, $context, $unchecked);

            return;
        }

        $outage = null;

        $operation = app(ExternalOperationRunner::class)->run(
            'smove',
            'mailing_list_'.$action,
            'app_action',
            function () use ($smove, $action, $contact, &$outage) {
                try {
                    return $smove->syncMailingListMembership($smove->listId(), $action, $contact);
                } catch (\Throwable $e) {
                    $outage = SmovePendingSync::isOutage($e) ? $e : null;

                    throw $e;
                }
            },
            array_merge($context, [
                'failure_note' => function () use (&$outage) {
                    return $outage ? 'הפעולה נשמרה ותישלח אוטומטית כש-Smove יחזור לפעול.' : null;
                },
                'description' => ($action === 'join' ? 'הצטרפות' : 'הסרה')." מרשימת תפוצה \"{$list->name}\"",
            ]),
        );

        // Smove is down: kept, and sent by smove:sync-pending once it's back.
        if ($outage) {
            SmovePendingSync::queue($action, $contact, $context, attempt: [
                'external_operation_id' => $operation->id,
                'last_error' => \Illuminate\Support\Str::limit($outage->getMessage(), 500),
                'last_attempt_at' => now(),
            ]);

            return;
        }

        if ($operation->succeeded()) {
            $pending?->finish();
        }

        // A joined contact is linked to its Smove contact (contacts.smove_contact_id),
        // like the customer import links them — the card shows it as "Smove".
        // A lead joins by its own email, with no contact row named: whoever has that email is linked.
        if ($action === 'join' && $smove->lastContactId && $operation->status === ExternalOperation::STATUS_SUCCESS) {
            Contact::query()
                ->when(
                    $contact['contact_id'] ?? null,
                    fn ($query, $id) => $query->whereKey($id),
                    fn ($query) => $query->whereRaw('LOWER(TRIM(email)) = ?', [SmovePendingSync::normalize($contact['email'])]),
                )
                ->update(['smove_contact_id' => $smove->lastContactId]);
        }
    }
}
