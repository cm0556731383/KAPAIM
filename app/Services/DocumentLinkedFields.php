<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\Deal;

/**
 * Build-plan 07 (FR-4.10): the fixed set of "linked" fields a
 * DOCUMENT_TEMPLATE_FIELD can point at — everything shown on the customer
 * card (school details, contacts, the customer's own status/balance) plus
 * the document's deal and its subscription — a concrete list instead of a
 * generic field-mapping DSL. Keys here are stored verbatim in
 * document_template_fields.linked_field and inside documents.field_values,
 * so an existing key must never be renamed.
 */
class DocumentLinkedFields
{
    /** value => Hebrew label, shown in the template-field editor's picker. */
    public const OPTIONS = [
        'customer.school_name' => 'שם בית הספר (לקוחה)',
        'customer.school_address' => 'כתובת בית הספר (לקוחה)',
        'customer.school_city' => 'עיר (לקוחה)',
        'customer.school_phone' => 'טלפון (לקוחה)',
        'customer.school_email' => 'דוא"ל (לקוחה)',
        'customer.school_invoice_name' => 'שם לחשבונית (לקוחה)',
        'customer.school_business_number' => 'ח.פ. (לקוחה)',
        'customer.school_syllable' => 'הברה (לקוחה)',
        'customer.school_classes_per_grade' => 'מספר כיתות בשנתון (לקוחה)',
        'customer.school_ownership_name' => 'בעלות בית ספר (לקוחה)',
        'customer.school_gefen_budget' => 'תקציב גפן (לקוחה)',
        'customer.school_content_format' => 'וידאו או שקופיות (לקוחה)',
        'customer.school_notes' => 'הערות (לקוחה)',
        'customer_info.since' => 'לקוחה מאז',
        'customer_info.status' => 'סטטוס הלקוחה',
        'customer_info.lead_source' => 'מקור הפנייה',
        'customer_info.assigned_user' => 'מטפלת בלקוחה',
        'customer_info.contacts_names' => 'כל אנשי הקשר',
        'customer_info.outstanding_balance' => 'יתרת חוב כוללת של הלקוחה',
        'contact_primary.name' => 'שם איש הקשר הראשי',
        'contact_primary.role' => 'תפקיד איש הקשר הראשי',
        'contact_primary.phone' => 'טלפון איש הקשר הראשי',
        'contact_primary.phone_secondary' => 'טלפון נוסף של איש הקשר הראשי',
        'contact_primary.email' => 'דוא"ל איש הקשר הראשי',
        'contact_primary.email_secondary' => 'דוא"ל נוסף של איש הקשר הראשי',
        'contact_accounting.name' => 'שם הגורם החשבונאי',
        'contact_accounting.role' => 'תפקיד הגורם החשבונאי',
        'contact_accounting.phone' => 'טלפון הגורם החשבונאי',
        'contact_accounting.phone_secondary' => 'טלפון נוסף של הגורם החשבונאי',
        'contact_accounting.email' => 'דוא"ל הגורם החשבונאי',
        'contact_accounting.email_secondary' => 'דוא"ל נוסף של הגורם החשבונאי',
        'deal.program_name' => 'שם התוכנית/המארז שנרכש',
        'deal.items' => 'פירוט התוכניות והמארזים בעסקה (טבלה, שורה לכל פריט)',
        'deal.agreed_amount' => 'סכום העסקה המוסכם',
        'deal.price' => 'מחיר העסקה (כולל ש"ח, ובמחיר לפי תלמידות: מחיר לתלמידה וסה"כ)',
        'deal.students_count' => 'מספר תלמידות',
        'deal.price_per_student' => 'מחיר לתלמידה',
        'deal.discount_percent' => 'אחוז הנחה',
        'deal.amount_before_discount' => 'סכום לפני הנחה',
        'deal.vat_percent' => 'אחוז מע"מ',
        'deal.vat_amount' => 'סכום המע"מ',
        'deal.amount_before_vat' => 'סכום לפני מע"מ',
        'deal.class_tier' => 'מספר כיתות (לפיו המחיר)',
        'deal.list_price' => 'מחיר מחירון',
        'deal.discount' => 'הנחה (מחיר מחירון פחות הסכום המוסכם)',
        'deal.purchased_at' => 'תאריך פתיחת העסקה',
        'deal.expected_payment_date' => 'תאריך צפי תשלום',
        'deal.status' => 'סטטוס העסקה',
        'deal.payment_method' => 'אמצעי תשלום',
        'deal.business_entity' => 'עוסק',
        'deal.special_request' => 'הערות לעסקה',
        'deal.order_purpose' => 'מטרת ההזמנה',
        'deal.total_paid' => 'סכום ששולם בעסקה',
        'deal.outstanding_balance' => 'יתרה לתשלום בעסקה',
        'deal.status_changed_at' => 'תאריך עדכון סטטוס העסקה',
        'deal.completed_at' => 'תאריך השלמת העסקה',
        'subscription.start_date' => 'תאריך תחילת המנוי',
        'subscription.end_date' => 'תאריך סיום המנוי',
        'subscription.agreed_price' => 'מחיר המנוי שסוכם',
        'subscription.monthly_payment' => 'תשלום חודשי',
        'general.today' => 'תאריך היום',
    ];

    /** Headings for the quick-insert picker, keyed by OPTIONS key prefix, in display order. */
    public const GROUPS = [
        'customer' => 'פרטי בית הספר',
        'customer_info' => 'פרטי הלקוחה',
        'contact_primary' => 'איש קשר ראשי',
        'contact_accounting' => 'גורם חשבונאי',
        'deal' => 'העסקה',
        'subscription' => 'מנוי',
        'general' => 'כללי',
    ];

    /**
     * The catalog fields of each program / bundle sold in the deal, numbered
     * by position (2026-11-30): program_<N>.<field> / bundle_<N>.<field>,
     * e.g. program_2.duration = "אורך תוכנית 2". Programs are counted in the
     * deal's line order, a bundle line counting each program it gives
     * (dealPrograms()). Read-only — nothing is written back to the catalog.
     */
    public const PROGRAM_SLOTS = 6;

    public const BUNDLE_SLOTS = 3;

    /** program_<N>.<field> => label prefix ("אורך" → "אורך תוכנית 2"). */
    public const PROGRAM_FIELDS = [
        'name' => 'שם',
        'description' => 'תיאור',
        'program_type' => 'סוג',
        'duration' => 'אורך',
        'havara' => 'הברה',
        'suitable_grades' => 'מתאים לכיתות',
        'accompanying_files' => 'קבצים נלווים',
        'is_premium' => 'פרימיום',
        'price' => 'מחיר מחירון',
    ];

    /** bundle_<N>.<field> => label prefix. */
    public const BUNDLE_FIELDS = [
        'name' => 'שם',
        'description' => 'תיאור',
        'school_year' => 'שנת לימודים',
        'programs' => 'התוכניות ב',
    ];

    /** customer.* key => SCHOOL column. */
    private const SCHOOL_COLUMNS = [
        'customer.school_name' => 'name',
        'customer.school_address' => 'address',
        'customer.school_city' => 'city',
        'customer.school_phone' => 'phone',
        'customer.school_email' => 'email',
        'customer.school_invoice_name' => 'invoice_name',
        'customer.school_business_number' => 'business_number',
        'customer.school_syllable' => 'syllable',
        'customer.school_classes_per_grade' => 'classes_per_grade',
        'customer.school_ownership_name' => 'ownership_name',
        'customer.school_notes' => 'notes',
    ];

    /** contact_*.<column> — the CONTACT columns a template may reference. */
    private const CONTACT_COLUMNS = ['name', 'role', 'phone', 'phone_secondary', 'email', 'email_secondary'];

    /**
     * The name an invoice is made out to: the customer card's "שם לחשבונית",
     * else the school's own name — the same fallback SummitClient uses for
     * the SUMIT customer name.
     */
    public static function invoiceName(Deal $deal): ?string
    {
        $school = $deal->loadMissing('customer.school')->customer?->school;

        return filled($school?->invoice_name) ? $school->invoice_name : $school?->name;
    }

    /** Between an item's name and its amount in a 'deal.items' line. */
    public const ITEM_SEPARATOR = ' — ₪';

    /**
     * A field's value as HTML in the rendered document: escaped text, except
     * 'deal.items' — one "name — ₪amount" line per item — which becomes a
     * table (2026-11-24: several programs/bundles in one deal).
     */
    public static function valueHtml(?string $linkedField, string $value): string
    {
        if ($linkedField !== 'deal.items') {
            return e($value);
        }

        $rows = collect(preg_split('/\r\n|\n|\r/', $value))->map(fn ($line) => trim($line))->filter();

        if ($rows->isEmpty()) {
            return '';
        }

        $cell = 'style="border:1px solid #d9d4c7; padding:6px 10px; text-align:right"';
        $html = '<table class="deal-items" dir="rtl" style="border-collapse:collapse; width:100%; margin:8px 0">'
            .'<thead><tr><th '.$cell.'>פריט</th><th '.$cell.'>סכום</th></tr></thead><tbody>';

        foreach ($rows as $line) {
            $pos = mb_strrpos($line, self::ITEM_SEPARATOR);
            [$name, $amount] = $pos === false ? [$line, ''] : [mb_substr($line, 0, $pos), '₪'.mb_substr($line, $pos + mb_strlen(self::ITEM_SEPARATOR))];
            $html .= '<tr><td '.$cell.'>'.e($name).'</td><td '.$cell.' dir="ltr">'.e($amount).'</td></tr>';
        }

        return $html.'</tbody></table>';
    }

    /** Fields whose value spans several lines (edited in a textarea). */
    public static function isMultiline(?string $linkedField): bool
    {
        return $linkedField === 'deal.items';
    }

    public static function resolve(string $key, Deal $deal): ?string
    {
        $deal->loadMissing('customer.school', 'customer.contacts', 'customer.status', 'customer.lead.source', 'customer.lead.assignedUser', 'status', 'paymentMethod', 'businessEntity', 'subscription');

        if (preg_match('/^(program|bundle)_(\d+)\.(\w+)$/', $key, $m)) {
            return $m[1] === 'program'
                ? self::programValue(self::dealPrograms($deal)->get((int) $m[2] - 1), $m[3], $deal)
                : self::bundleValue(self::dealBundles($deal)->get((int) $m[2] - 1), $m[3]);
        }

        if ($key === 'customer.school_invoice_name') {
            return self::invoiceName($deal);
        }

        if (isset(self::SCHOOL_COLUMNS[$key])) {
            $value = $deal->customer?->school?->{self::SCHOOL_COLUMNS[$key]};

            return $value === null ? null : (string) $value;
        }

        if ($column = self::contactColumn($key)) {
            return self::contactFor($key, $deal)?->{$column};
        }

        $customer = $deal->customer;
        $subscription = $deal->subscription;
        $listPrice = $deal->items->isNotEmpty() && $deal->items->every(fn ($item) => $item->list_price !== null)
            ? (float) $deal->items->sum('list_price')
            : ($deal->program_price_snapshot ?? $deal->bundle_price_snapshot);

        return match ($key) {
            'customer.school_gefen_budget' => $customer?->school ? ($customer->school->gefen_budget ? 'כן' : 'לא') : null,
            'customer.school_content_format' => \App\Models\School::CONTENT_FORMATS[$customer?->school?->content_format] ?? null,
            'customer_info.since' => $customer?->converted_at?->format('d/m/Y'),
            'customer_info.status' => $customer?->status?->name,
            'customer_info.lead_source' => $customer?->lead?->source?->name,
            'customer_info.assigned_user' => $customer?->lead?->assignedUser?->name,
            'customer_info.contacts_names' => $customer?->contacts->sortByDesc('is_primary')->pluck('name')->filter()->implode(', ') ?: null,
            'customer_info.outstanding_balance' => $customer ? self::money($customer->outstandingBalance()) : null,
            'deal.program_name' => $deal->itemsLabel(),
            'deal.items' => $deal->items->isEmpty() ? null : $deal->items
                ->map(fn ($item) => $item->name_snapshot.self::ITEM_SEPARATOR.self::money($item->amount))
                ->implode("\n"),
            'deal.agreed_amount' => self::money($deal->agreed_amount),
            'deal.price' => self::priceText($deal),
            'deal.students_count' => $deal->students_count === null ? null : (string) $deal->students_count,
            'deal.price_per_student' => self::money($deal->price_per_student),
            'deal.discount_percent' => $deal->hasDiscount() ? $deal->discountLabel() : null,
            'deal.amount_before_discount' => self::money($deal->amountBeforeDiscount()),
            'deal.vat_percent' => $deal->includesVat() ? $deal->vatLabel() : null,
            'deal.vat_amount' => $deal->includesVat() ? self::money($deal->vatAmount()) : null,
            'deal.amount_before_vat' => self::money($deal->amountBeforeVat()),
            'deal.class_tier' => $deal->class_tier ? (\App\Models\Program::CLASS_TIERS[$deal->class_tier] ?? $deal->class_tier) : null,
            'deal.list_price' => self::money($listPrice),
            'deal.discount' => $listPrice !== null && (float) $listPrice > (float) $deal->agreed_amount
                ? self::money((float) $listPrice - (float) $deal->agreed_amount)
                : null,
            'deal.purchased_at' => $deal->purchased_at?->format('d/m/Y'),
            'deal.expected_payment_date' => $deal->expected_payment_date?->format('d/m/Y'),
            'deal.status' => $deal->status?->name,
            'deal.payment_method' => $deal->paymentMethod?->name,
            'deal.business_entity' => $deal->businessEntity?->name,
            'deal.special_request' => $deal->special_request,
            'deal.order_purpose' => $deal->order_purpose,
            'deal.total_paid' => self::money($deal->totalPaid()),
            'deal.outstanding_balance' => self::money($deal->outstandingBalance()),
            'deal.status_changed_at' => $deal->status_changed_at?->format('d/m/Y'),
            'deal.completed_at' => $deal->completed_at?->format('d/m/Y'),
            'subscription.start_date' => $subscription?->start_date?->format('d/m/Y'),
            'subscription.end_date' => $subscription?->end_date?->format('d/m/Y'),
            'subscription.agreed_price' => $subscription ? self::money($subscription->agreed_price) : null,
            'subscription.monthly_payment' => $subscription ? self::money($subscription->monthlyPayment()) : null,
            'general.today' => now()->format('d/m/Y'),
            default => null,
        };
    }

    /**
     * FR-4.12: a value entered for a linked field updates the underlying
     * business record after the digital form is submitted. Only the
     * customer card's own editable details — plus the deal's student count,
     * which the customer is the one to know — are written back (isWritable());
     * everything else — the deal's terms, balances, statuses, dates — is a
     * computed or sale-time value the recipient can't change. A contact
     * field is written only when that contact already exists on the card
     * (a lone phone/email value isn't enough to create a new contact from).
     */
    public static function applyBack(string $key, Deal $deal, string $value): void
    {
        $deal->loadMissing('customer.school', 'customer.contacts');

        if (isset(self::SCHOOL_COLUMNS[$key])) {
            $column = self::SCHOOL_COLUMNS[$key];

            if ($column === 'classes_per_grade' && ! ctype_digit($value)) {
                return;
            }

            $deal->customer?->school?->update([$column => $value]);

            return;
        }

        if ($column = self::contactColumn($key)) {
            self::contactFor($key, $deal)?->update([$column => $value]);

            return;
        }

        if ($key === 'deal.students_count' && ctype_digit($value)) {
            $deal->update(['students_count' => (int) $value]);

            // Priced per student: the amount follows the new count while it may still change.
            $amount = Deal::perStudentAmount((int) $value, $deal->price_per_student);

            if ($amount > 0 && abs($amount - $deal->amountBeforeDiscount()) >= 0.005
                && ! $deal->amountLockReason() && $deal->items()->count() <= 1) {
                $deal->items()->first()?->update(['amount' => $amount]);
                $deal->update(['agreed_amount' => Deal::finalAmount($amount, $deal->discount_percent, $deal->vat_percent)]);
            }
        }
    }

    /**
     * Optional linked fields that show nothing at all when empty (2026-12-02:
     * the notes) — no "[field name]", no blank line, nothing for the
     * customer to fill in.
     */
    public const BLANK_WHEN_EMPTY = ['deal.special_request', 'customer.school_notes'];

    public static function blankWhenEmpty(?string $key): bool
    {
        return $key !== null && in_array($key, self::BLANK_WHEN_EMPTY, true);
    }

    /** Whether a value submitted for this key is written back to the customer card (see applyBack()). */
    public static function isWritable(string $key): bool
    {
        return isset(self::SCHOOL_COLUMNS[$key]) || self::contactColumn($key) !== null || $key === 'deal.students_count';
    }

    /** Every option, for the template editor's grouped quick-insert picker (⚡document-templates.blade.php). */
    public static function pickerOptions(): array
    {
        $general = array_filter(self::OPTIONS, fn ($key) => str_starts_with($key, 'general.'), ARRAY_FILTER_USE_KEY);

        // The catalog groups go after the deal/subscription ones, "כללי" last.
        return array_diff_key(self::OPTIONS, $general) + self::catalogOptions() + $general;
    }

    /** "אורך תוכנית 1" … "התוכניות במארז 3" — see PROGRAM_SLOTS. */
    public static function catalogOptions(): array
    {
        $options = [];

        for ($n = 1; $n <= self::PROGRAM_SLOTS; $n++) {
            foreach (self::PROGRAM_FIELDS as $field => $label) {
                $options["program_{$n}.{$field}"] = "{$label} תוכנית {$n}";
            }
        }

        for ($n = 1; $n <= self::BUNDLE_SLOTS; $n++) {
            foreach (self::BUNDLE_FIELDS as $field => $label) {
                $options["bundle_{$n}.{$field}"] = $field === 'programs' ? "{$label}מארז {$n}" : "{$label} מארז {$n}";
            }
        }

        return $options;
    }

    /** A key's picker label, or null when it isn't one. */
    public static function labelFor(string $key): ?string
    {
        return self::pickerOptions()[$key] ?? null;
    }

    /** Picker headings by key prefix, in display order. */
    public static function groups(): array
    {
        $groups = self::GROUPS;
        $general = array_pop($groups);

        for ($n = 1; $n <= self::PROGRAM_SLOTS; $n++) {
            $groups["program_{$n}"] = "תוכנית {$n}";
        }

        for ($n = 1; $n <= self::BUNDLE_SLOTS; $n++) {
            $groups["bundle_{$n}"] = "מארז {$n}";
        }

        return $groups + ['general' => $general];
    }

    /**
     * The programs the deal gives, in line order: a program line is one, a
     * bundle line every program in it (Bundle::allPrograms()). Each program once.
     *
     * @return \Illuminate\Support\Collection<int, \App\Models\Program>
     */
    public static function dealPrograms(Deal $deal): \Illuminate\Support\Collection
    {
        $deal->loadMissing('items.program', 'items.bundle.programs', 'items.bundle.includedBundles.programs');

        return $deal->items
            ->flatMap(fn ($item) => $item->program ? [$item->program] : ($item->bundle?->allPrograms()->all() ?? []))
            ->unique('id')
            ->values();
    }

    /** @return \Illuminate\Support\Collection<int, \App\Models\Bundle> */
    public static function dealBundles(Deal $deal): \Illuminate\Support\Collection
    {
        $deal->loadMissing('items.bundle.programs', 'items.bundle.includedBundles.programs');

        return $deal->items->pluck('bundle')->filter()->unique('id')->values();
    }

    private static function programValue(?\App\Models\Program $program, string $field, Deal $deal): ?string
    {
        if (! $program || ! isset(self::PROGRAM_FIELDS[$field])) {
            return null;
        }

        return match ($field) {
            'is_premium' => $program->is_premium ? 'כן' : 'לא',
            'price' => self::money($program->priceForClassTier($deal->class_tier)),
            default => filled($program->{$field}) ? (string) $program->{$field} : null,
        };
    }

    private static function bundleValue(?\App\Models\Bundle $bundle, string $field): ?string
    {
        if (! $bundle || ! isset(self::BUNDLE_FIELDS[$field])) {
            return null;
        }

        return match ($field) {
            'school_year' => $bundle->schoolYearLabel(),
            'programs' => $bundle->allPrograms()->pluck('name')->implode(', ') ?: null,
            default => filled($bundle->{$field}) ? (string) $bundle->{$field} : null,
        };
    }

    private static function contactColumn(string $key): ?string
    {
        [$prefix, $column] = array_pad(explode('.', $key, 2), 2, null);

        return in_array($prefix, ['contact_primary', 'contact_accounting'], true) && in_array($column, self::CONTACT_COLUMNS, true)
            ? $column
            : null;
    }

    /** The primary contact falls back to the customer's first contact when none is flagged; the accounting contact has no fallback. */
    private static function contactFor(string $key, Deal $deal): ?Contact
    {
        $contacts = $deal->customer?->contacts?->sortBy('id');

        if (! $contacts) {
            return null;
        }

        return str_starts_with($key, 'contact_primary.')
            ? ($contacts->firstWhere('is_primary', true) ?? $contacts->first())
            : $contacts->firstWhere('is_accounting_contact', true);
    }

    /** "4,800" — or "4,800.50" when there are agorot. */
    /**
     * The deal's price as a sentence (2026-12-02): "Y ש"ח", or — priced per
     * student — "X ש"ח לתלמידה בהתאם למספר התלמידות, סה"כ Y ש"ח".
     */
    private static function priceText(Deal $deal): ?string
    {
        // With VAT (2026-12-16) every sum is before it, followed by "+ מע"מ".
        $vat = $deal->includesVat() ? ' + מע"מ' : '';
        $total = self::money($deal->amountBeforeVat());

        if ($total === null) {
            return null;
        }

        // With a discount: the price before it, then "בניכוי X% הנחה: <after> ש"ח".
        $discount = $deal->hasDiscount()
            ? ', בניכוי '.$deal->discountLabel()." הנחה: {$total} ש\"ח{$vat}"
            : '';
        $before = $deal->hasDiscount() ? self::money($deal->amountBeforeDiscount()) : $total;

        if (! $deal->isPricedPerStudent()) {
            return "{$before} ש\"ח{$vat}{$discount}";
        }

        return self::money($deal->price_per_student)." ש\"ח{$vat} לתלמידה בהתאם למספר התלמידות, סה\"כ {$before} ש\"ח{$vat}{$discount}";
    }

    private static function money(mixed $amount): ?string
    {
        if ($amount === null) {
            return null;
        }

        $amount = (float) $amount;

        return number_format($amount, floor($amount) == $amount ? 0 : 2);
    }
}
