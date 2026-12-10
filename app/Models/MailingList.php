<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Build-plan 10 — MAILING_LIST. Every list this app ever needs is obtained
 * through the factory methods below (all firstOrCreate()-backed) — nothing
 * anywhere else in the codebase should call MailingList::create() directly,
 * the same "sole creation point(s)" convention as Deal::createForCustomer()
 * etc. See MailingListsSeeder for pre-seeding one row per currently-catalog
 * program plus the three singleton lists.
 */
#[Fillable(['name', 'list_type', 'program_id', 'is_active'])]
class MailingList extends Model
{
    use HasFactory;

    public const TYPE_PRIMARY = 'primary';

    public const TYPE_PROGRAM = 'program';

    public const TYPE_SUBSCRIPTION = 'subscription';

    public const TYPE_SUPPLIER = 'supplier';

    /** Computed, not kept as memberships: see recipients() / formerSubscriberCustomers(). */
    public const TYPE_FORMER_SUBSCRIPTION = 'former_subscription';

    public const PRIMARY_LIST_NAME = 'רשימה ראשית';

    public const SUBSCRIBERS_LIST_NAME = 'מנויים';

    public const SUPPLIERS_LIST_NAME = 'ספקים';

    public const FORMER_SUBSCRIBERS_LIST_NAME = 'מנויים לשעבר';

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(MailingMembership::class);
    }

    /** The general list reads as "כללית" wherever lists are offered. */
    public function displayName(): string
    {
        return $this->list_type === self::TYPE_PRIMARY ? 'כללית' : $this->name;
    }

    /**
     * recipients() across several lists — one entry per address.
     *
     * @param  iterable<MailingList>  $lists
     * @return array<int, array{email: string, name: ?string}>
     */
    public static function recipientsOf(iterable $lists, ?array $ownerships = null): array
    {
        return collect($lists)
            ->flatMap(fn (MailingList $list) => $list->recipients($ownerships))
            ->unique(fn (array $r) => mb_strtolower(trim($r['email'])))
            ->values()
            ->all();
    }

    /**
     * Who an email to this list reaches: each active member's email(s) — a
     * lead's own, every contact with an email of a customer (except an
     * accounting-only one, Contact::isAccountingOnly()), a supplier's —
     * one entry per address.
     *
     * $ownerships (2026-12-10) narrows it to schools whose בעלות is one of
     * these School::OWNERSHIP_OPTIONS ('' = a school with none set); a
     * supplier has no school, so it's left out. null/[] = no narrowing.
     *
     * @return array<int, array{email: string, name: ?string}>
     */
    public function recipients(?array $ownerships = null): array
    {
        $ownerships = $ownerships ? array_map(fn ($o) => (string) $o, $ownerships) : null;
        $ownedBy = fn (?School $school) => $ownerships === null || in_array((string) ($school?->ownership_name ?? ''), $ownerships, true);

        // Former subscribers are worked out from the subscriptions each time
        // (Customer::formerSubscribers()) — no membership rows, so nothing
        // here is ever pushed to Smove's list.
        if ($this->list_type === self::TYPE_FORMER_SUBSCRIPTION) {
            return self::formerSubscriberCustomers()
                ->filter(fn (Customer $customer) => $ownedBy($customer->school))
                ->flatMap(fn (Customer $customer) => $customer->contacts->reject(fn ($c) => $c->isAccountingOnly())->map(fn ($c) => ['email' => $c->email, 'name' => $c->name]))
                ->filter(fn (array $r) => filled($r['email']) && filter_var($r['email'], FILTER_VALIDATE_EMAIL))
                ->unique(fn (array $r) => mb_strtolower(trim($r['email'])))
                ->values()
                ->all();
        }

        return $this->memberships()
            ->where('membership_status', MailingMembership::STATUS_ACTIVE)
            ->with(['lead.school', 'customer.contacts', 'customer.school', 'supplier'])
            ->get()
            ->filter(fn (MailingMembership $m) => $ownerships === null || match (true) {
                $m->customer_id !== null => $ownedBy($m->customer?->school),
                $m->lead_id !== null => $ownedBy($m->lead?->school),
                default => false,
            })
            // A converted lead's membership keeps its lead_id next to the
            // new customer_id (Lead::convertToCustomer()) — the customer's
            // contacts are who it reaches from then on.
            ->flatMap(fn (MailingMembership $m) => match (true) {
                $m->customer_id !== null => ($m->customer?->contacts ?? collect())->reject(fn ($c) => $c->isAccountingOnly())->map(fn ($c) => ['email' => $c->email, 'name' => $c->name])->all(),
                $m->lead_id !== null => [['email' => $m->lead?->email, 'name' => $m->lead?->school?->name]],
                $m->supplier_id !== null => [['email' => $m->supplier?->email, 'name' => $m->supplier?->name]],
                default => [],
            })
            ->filter(fn (array $r) => filled($r['email']) && filter_var($r['email'], FILTER_VALIDATE_EMAIL))
            ->unique(fn (array $r) => mb_strtolower(trim($r['email'])))
            ->values()
            ->all();
    }

    /** FR-1.17/FR-5.21: the singleton every lead/customer ends up on. */
    public static function primaryList(): self
    {
        return self::firstOrCreate(
            ['list_type' => self::TYPE_PRIMARY],
            ['name' => self::PRIMARY_LIST_NAME, 'is_active' => true],
        );
    }

    /** FR-5.23/FR-5.24: the singleton "subscribers" list. */
    public static function subscribersList(): self
    {
        return self::firstOrCreate(
            ['list_type' => self::TYPE_SUBSCRIPTION],
            ['name' => self::SUBSCRIBERS_LIST_NAME, 'is_active' => true],
        );
    }

    /**
     * FR-5.26: the singleton "ספקים" shell — seeded empty now
     * (MailingListsSeeder). Actually populating it happens in build-plan 11
     * once SUPPLIER exists; not this stage's job.
     */
    public static function suppliersList(): self
    {
        return self::firstOrCreate(
            ['list_type' => self::TYPE_SUPPLIER],
            ['name' => self::SUPPLIERS_LIST_NAME, 'is_active' => true],
        );
    }

    /** The singleton "מנויים לשעבר" list — its members are computed (recipients()). */
    public static function formerSubscribersList(): self
    {
        return self::firstOrCreate(
            ['list_type' => self::TYPE_FORMER_SUBSCRIPTION],
            ['name' => self::FORMER_SUBSCRIBERS_LIST_NAME, 'is_active' => true],
        );
    }

    /** @return \Illuminate\Support\Collection<int, Customer> */
    public static function formerSubscriberCustomers()
    {
        return Customer::formerSubscribers()->with(['contacts', 'school'])->get();
    }

    /** FR-5.22: one list per catalog PROGRAM, created lazily on first use. */
    public static function forProgram(Program $program): self
    {
        return self::firstOrCreate(
            ['list_type' => self::TYPE_PROGRAM, 'program_id' => $program->id],
            ['name' => $program->name, 'is_active' => true],
        );
    }

    /** Read-only ⚡mailing-lists.blade.php's member-count column. */
    public function activeMemberCount(): int
    {
        if ($this->list_type === self::TYPE_FORMER_SUBSCRIPTION) {
            return Customer::formerSubscribers()->count();
        }

        return $this->memberships()->where('membership_status', MailingMembership::STATUS_ACTIVE)->count();
    }
}
