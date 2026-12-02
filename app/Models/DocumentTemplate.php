<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Build-plan 07 — DOCUMENT_TEMPLATE (US-015). Like EmailTemplate, a template
 * is never deleted — only deactivated via is_active. FR-4.14: editing or
 * deactivating a template must affect future generations only; it never
 * reaches back into documents already generated from it, because
 * Document::generateFor() snapshots renderContent()'s output (and the field
 * values used) onto the DOCUMENT row at generation time. This model itself
 * stays a pure, stateless renderer so calling it again later for a preview
 * is always safe.
 */
#[Fillable(['document_type', 'name', 'content', 'is_active'])]
class DocumentTemplate extends Model
{
    use HasFactory;

    /** The document types this app lays out and sends itself — the only ones with a template. */
    public const TYPES = [
        'quote' => 'הצעת מחיר',
        'order_form' => 'טופס הזמנה',
        'contract' => 'חוזה',
    ];

    /**
     * Created with no template: SUMIT lays out and emails an invoice/credit
     * note from its lines, and an expense invoice is the supplier's own
     * document (Expense::attachInvoice()) — a template had no effect on any
     * of them (business owner's call, 2026-10-13).
     */
    public const SYSTEM_TYPES = ['invoice', 'credit_note', 'expense_invoice'];

    /** A new program/bundle's default contract, until changed in the catalog (2026-10-27). */
    public const STANDARD_CONTRACT_NAME = 'חוזה סטנדרטי';

    /** The active "חוזה סטנדרטי" — or, with none by that name, the first active contract. */
    public static function standardContract(): ?self
    {
        $active = self::where('is_active', true)->where('document_type', 'contract')->orderBy('name')->orderBy('id');

        return (clone $active)->where('name', self::STANDARD_CONTRACT_NAME)->first() ?? $active->first();
    }

    /**
     * The contract a deal's order form + contract pair defaults to (still
     * changeable in the deal card's window): the one contract all its
     * programs/bundles share, else the standard one (2026-11-24).
     */
    public static function defaultContractFor(Deal $deal): ?self
    {
        $items = $deal->items->map->item()->filter();

        if ($items->isEmpty()) {
            $items = collect([$deal->program ?? $deal->bundle])->filter();
        }

        // Each item's contract (an inactive / missing one means the standard one).
        $contracts = $items->map(fn ($item) => $item->contractTemplate?->is_active && $item->contractTemplate->document_type === 'contract'
            ? $item->contractTemplate : null);

        return $contracts->unique(fn ($t) => $t?->id)->count() === 1 && $contracts->first()
            ? $contracts->first()
            : self::standardContract();
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function fields(): HasMany
    {
        return $this->hasMany(DocumentTemplateField::class)->orderBy('sort_order');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /**
     * The fields whose {{token}} actually appears in the template text. A
     * field row can outlive its token (the text was edited and the token
     * deleted, but the row stayed) — such a field has nowhere to show up in
     * the document, so the form must neither ask for it nor require it.
     */
    public function fieldsInContent(): Collection
    {
        return $this->fields->filter(fn (DocumentTemplateField $field) => str_contains((string) $this->content, $field->placeholderToken()))->values();
    }

    /**
     * Substitutes each field's {{placeholder}} token in the template body.
     * $valuesByFieldId is keyed by document_template_field_id => string
     * value; a field with no supplied value falls back to a bracketed
     * "[field name]" placeholder, which is exactly what the template-manager
     * preview screen wants to show before any real document exists.
     *
     * $printFriendly (Document::printFriendlyContent(), the PDF send) swaps
     * that fallback for a bare "________________" line instead — the token
     * already sits inside the template's own sentence ("בכתובת ____"), so
     * repeating the field name there would read twice. A bracket
     * makes sense on screen, but a printed/downloaded document has no
     * interactive field for the recipient to fill, so it gets a blank line
     * to write on by hand instead, right where the field actually sits in
     * the text (matching the online form's own field, not a generic notice).
     *
     * `content` (and therefore this method's output) is real HTML now —
     * authored by staff via ⚡document-templates.blade.php's rich-text
     * editor and rendered raw ({!! !!}) everywhere so bold/italic/underline/
     * font-size actually show up. $value, in contrast, is never trusted:
     * for a "digital form" document it can be text a customer typed into
     * the public sign form (⚡document-sign.blade.php, no auth at all) —
     * escaping it here, the one place every value gets substituted in, is
     * what stops a submitted "<script>..."/"<img onerror=...>" from
     * becoming stored XSS shown back on both the customer's own page and
     * staff's ⚡document-view.blade.php.
     */
    /**
     * The online sign form's version of the body: each field's token is
     * replaced by whatever HTML $renderField returns for it (an inline
     * input, in ⚡document-sign.blade.php), so the field is filled in right
     * where it sits in the sentence instead of in a separate list. The
     * callback owns escaping of anything it puts in that HTML.
     *
     * @param  callable(DocumentTemplateField): string  $renderField
     */
    public function renderFormContent(callable $renderField): string
    {
        $content = (string) $this->content;

        foreach ($this->fieldsInContent() as $field) {
            $content = str_replace($field->placeholderToken(), $renderField($field), $content);
        }

        return $content;
    }

    public function renderContent(array $valuesByFieldId = [], bool $printFriendly = false): string
    {
        $content = (string) $this->content;

        // No values at all = the template manager's preview, which shows every field's name.
        $isDocument = $valuesByFieldId !== [];

        foreach ($this->fields as $field) {
            $value = $valuesByFieldId[$field->id] ?? null;
            $blank = match (true) {
                $isDocument && $field->field_type === 'linked' && \App\Services\DocumentLinkedFields::blankWhenEmpty($field->linked_field) => '',
                $printFriendly => str_repeat('_', 24),
                default => '['.e($field->name).']',
            };
            $content = str_replace(
                $field->placeholderToken(),
                $value !== null && $value !== '' ? \App\Services\DocumentLinkedFields::valueHtml($field->linked_field, (string) $value) : $blank,
                $content,
            );
        }

        return $content;
    }
}
