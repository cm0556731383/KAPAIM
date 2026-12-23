<?php

namespace App\Models;

use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Many contacts per school (US-001); `is_primary` allows multiple true rows
 * ("אחד או יותר"). Removal is a logical delete (deleted_at) — never a real
 * one — and must be logged to ACTIVITY_LOG by the caller (build-plan 04).
 * `customer_id` exists now per docs/erd.md for stage 5 to use later.
 *
 * Build-plan 19 (FR-8.22): restore() below reverses that logical delete —
 * see ⚡lead-detail.blade.php / ⚡customer-detail.blade.php's "פריטים
 * שהוסרו לאחרונה" panel, the only callers.
 */
#[Fillable([
    'school_id', 'customer_id', 'lead_id', 'name', 'role', 'phone', 'phone_secondary',
    'email', 'email_secondary', 'is_primary', 'is_accounting_contact', 'smove_contact_id',
])]
class Contact extends Model
{
    use HasFactory, SoftDeletes {
        SoftDeletes::restore as private restoreSoftDelete;
    }

    protected static function booted(): void
    {
        // A new email is a different person on Smove: drop the old link until
        // the next join / smove:link-contacts finds the new one.
        static::updating(function (Contact $contact) {
            if ($contact->isDirty('email') && ! $contact->isDirty('smove_contact_id')
                && mb_strtolower(trim((string) $contact->email)) !== mb_strtolower(trim((string) $contact->getOriginal('email')))) {
                $contact->smove_contact_id = null;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'is_accounting_contact' => 'boolean',
        ];
    }

    /**
     * A contact flagged only as the accounting contact (גורם חשבונאי, not
     * also primary) receives accounting mail only — invoices, receipts,
     * payment links — never mailing-list sends, study materials or quotes.
     * A contact who is both primary and accounting gets everything.
     */
    public function isAccountingOnly(): bool
    {
        return $this->is_accounting_contact && ! $this->is_primary;
    }

    /** Contacts that may receive general (non-accounting) mail — see isAccountingOnly(). */
    public function scopeReceivesGeneralMail($query)
    {
        return $query->where(fn ($q) => $q->where('is_accounting_contact', false)->orWhere('is_primary', true));
    }

    /**
     * Deals this contact was unticked from on its edit form (2026-12-02) —
     * otherwise a contact belongs to every deal of its customer, new ones
     * included, and gets that deal's mail.
     */
    public function excludedDeals(): BelongsToMany
    {
        return $this->belongsToMany(Deal::class, 'contact_deal_exclusions')->withTimestamps();
    }

    /** Contacts that belong to this deal — see excludedDeals(). */
    public function scopeForDeal($query, Deal|int $deal)
    {
        $dealId = $deal instanceof Deal ? $deal->id : $deal;

        return $query->whereDoesntHave('excludedDeals', fn ($q) => $q->where('deals.id', $dealId));
    }

    public function belongsToDeal(Deal|int $deal): bool
    {
        $dealId = $deal instanceof Deal ? $deal->id : $deal;

        return ! $this->excludedDeals()->where('deals.id', $dealId)->exists();
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    /** The returning customer's lead this contact was entered on, if any — see Lead::cardContacts(). */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * FR-8.22: reverses a logical delete (removeContact() in
     * ⚡lead-detail.blade.php / ⚡customer-detail.blade.php) and logs the
     * restoration. Purely additive — restoring a contact can only ever add
     * a candidate for "primary" back, never remove one, so it cannot
     * violate FR-2.8/FR-2.9's "at least one primary contact" invariant
     * (that invariant is only ever checked when unmarking/removing a
     * primary, both blocked elsewhere already).
     */
    public function restore(ActivityLogger $activityLogger): bool
    {
        $result = $this->restoreSoftDelete();

        $activityLogger->log('contact.restored', "שוחזר איש קשר \"{$this->name}\"", [
            'customer_id' => $this->customer_id, 'school_id' => $this->school_id,
        ]);

        return $result;
    }
}
