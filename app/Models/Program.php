<?php

namespace App\Models;

use App\Concerns\HasClassTierPrices;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * program_type / duration / havara / suitable_grades (סוג תכנית, אורך,
 * הברה, מתאים לכיתות — 2026-11-29): optional free text shown in the
 * catalog; files() = קבצים נלווים.
 *
 * is_subscription_type moved to Bundle 2026-09-09 — see Bundle's own
 * docblock and Deal::openSubscriptionIfApplicable().
 */
#[Fillable(['name', 'description', 'program_type', 'duration', 'havara', 'suitable_grades', 'price', 'price_3_4', 'price_5_6', 'is_premium', 'is_active', 'contract_template_id'])]
class Program extends Model
{
    use HasClassTierPrices;
    use HasFactory;

    /** The contract its order form + contract pair is generated with (Document::generateOrderFormAndContract()). */
    public function contractTemplate(): BelongsTo
    {
        return $this->belongsTo(DocumentTemplate::class, 'contract_template_id');
    }

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'price_3_4' => 'decimal:2',
            'price_5_6' => 'decimal:2',
            'is_premium' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** קבצים נלווים (2026-11-29). */
    public function files(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ProgramFile::class)->orderBy('created_at')->orderBy('id');
    }

    public function bundles(): BelongsToMany
    {
        return $this->belongsToMany(Bundle::class);
    }
}
