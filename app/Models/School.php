<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * SCHOOL is its own entity separate from LEAD (build-plan 04) so a repeat
 * inquiry from the same school updates the existing lead instead of
 * creating a new one (FR-1.9) — see Lead::findDuplicateSchool() /
 * Lead::findFuzzyDuplicateSchool(). FR-2.1: a school has at most one
 * CUSTOMER card for the lifetime of the relationship (build-plan 05) — see
 * customer() below.
 */
#[Fillable(['name', 'phone', 'email', 'city', 'address', 'invoice_name', 'business_number', 'syllable', 'classes_per_grade', 'ownership_name', 'gefen_budget', 'content_format', 'logo_path', 'notes'])]
class School extends Model
{
    use HasFactory;

    /** ownership_name values — "בעלות בית ספר" on the customer card; stored as shown. */
    public const OWNERSHIP_OPTIONS = ['חינוך עצמאי', 'בני יוסף', 'פרטי', 'אחר'];

    /** content_format values — "וידאו או שקופיות" on the customer card. */
    public const CONTENT_FORMATS = ['video' => 'וידאו', 'slides' => 'שקופיות'];

    protected function casts(): array
    {
        return [
            'gefen_budget' => 'boolean',
        ];
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    public function customer(): HasOne
    {
        return $this->hasOne(Customer::class);
    }

    /**
     * The email/phone entered when a lead is opened live on the LEAD row,
     * but the lead card's "פרטי בית ספר" shows the SCHOOL's — copies them
     * over so they appear there, without overwriting anything already set.
     */
    public function fillContactDetailsIfBlank(?string $email, ?string $phone): void
    {
        $this->update(array_filter([
            'email' => blank($this->email) ? $email : null,
            'phone' => blank($this->phone) ? $phone : null,
        ]));
    }
}
