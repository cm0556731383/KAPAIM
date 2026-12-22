<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Build-plan 09 — SUBSCRIPTION_DELIVERY. All 10 rows for a subscription are
 * created up front by Deal::openSubscriptionIfApplicable() and are only ever
 * updated by Subscription::markDeliverySupplied() — never created or updated
 * anywhere else. FR-3.15: program_id/is_supplied/supplied_at/supplied_by are
 * set purely by that manual action; nothing in this model reacts to, or is
 * aware of, materials sending (build-plan 10) — the count of supplied
 * programs everywhere in the app comes only from is_supplied here.
 */
#[Fillable(['subscription_id', 'program_id', 'bundle_id', 'supplied_by', 'sequence_number', 'is_supplied', 'supplied_at'])]
class SubscriptionDelivery extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'is_supplied' => 'boolean',
            'supplied_at' => 'date',
        ];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /** A whole bundle included in the subscription bundle, chosen instead of a program (2026-12-22). */
    public function bundle(): BelongsTo
    {
        return $this->belongsTo(Bundle::class);
    }

    public function hasChoice(): bool
    {
        return $this->program_id !== null || $this->bundle_id !== null;
    }

    /** The dropdown value of the choice: "p:<id>" / "b:<id>", '' when none. */
    public function choiceKey(): string
    {
        return $this->bundle_id ? 'b:'.$this->bundle_id : ($this->program_id ? 'p:'.$this->program_id : '');
    }

    public function choiceName(): ?string
    {
        return $this->bundle ? 'מארז: '.$this->bundle->name : $this->program?->name;
    }

    /**
     * The programs this row stands for — its program, or every program of its bundle.
     *
     * @return \Illuminate\Support\Collection<int, Program>
     */
    public function coveredPrograms(): \Illuminate\Support\Collection
    {
        return $this->bundle ? $this->bundle->allPrograms() : collect($this->program ? [$this->program] : []);
    }

    public function suppliedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supplied_by');
    }
}
