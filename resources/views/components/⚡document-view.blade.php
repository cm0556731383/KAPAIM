<?php

use App\Concerns\CleansEmails;
use App\Concerns\Notifies;
use App\Concerns\PreviewsEmails;
use App\Models\Contact;
use App\Models\Document;
use App\Models\ExternalOperation;
use App\Services\ActivityLogger;
use App\Services\Integrations\ExternalOperationRunner;
use App\Services\Integrations\SmoveClient;
use App\Services\Integrations\SummitClient;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Build-plan 07 — מסך מסמך בודד. A Document only ever exists via
 * Document::generateFor() (called from ⚡deal-detail.blade.php's "מסמכים"
 * section) — this component never creates one, only displays/progresses it:
 * filling the digital-form field values (FR-4.10-FR-4.13), editing invoice
 * lines before sending (FR-4.17-FR-4.19), marking an order form
 * received (the FR-4.3 gate's prerequisite)/a contract signed, and
 * sending (FR-4.2/FR-4.7/FR-4.8/FR-4.9).
 *
 * Build-plan 12 follow-up: there's now also a real external customer portal
 * — ⚡document-sign.blade.php (public, no auth, routes.php's documents.sign)
 * — that the customer opens from the emailed link and fills in themselves.
 * The fields here stay too: staff can still fill/edit them directly (e.g.
 * before the customer confirms, or if the info arrived by phone instead).
 */
new
#[Layout('layouts.app', ['title' => 'מסמך — כפיים'])]
class extends Component
{
    use CleansEmails;
    use Notifies;
    use PreviewsEmails;

    public Document $document;

    /** document_template_field_id => string value, editable while the document hasn't been sent yet. */
    public array $fieldValues = [];

    public ?string $fieldsError = null;

    // ===== שורות חשבונית (DOCUMENT_LINE) =====
    public string $lineDescription = '';
    public string $lineQuantity = '1';
    public string $lineUnitPrice = '';
    public string $lineAmount = '';
    public ?string $lineError = null;

    // ===== נמענים (DOCUMENT_RECIPIENT) — FR-2.11-FR-2.13/FR-4.8/FR-4.9 =====
    /** @var array<int, array{contact_id: ?int, name: string, email: ?string}> */
    public array $workingRecipients = [];
    public string $newRecipientName = '';
    public string $newRecipientEmail = '';
    public ?string $sendError = null;

    public function mount(Document $document): void
    {
        abort_unless($document->isViewableBy(auth()->user()), 403);

        $this->document = $document->load(['deal.customer.school', 'lead.school', 'expense.supplier', 'documentTemplate.fields', 'businessEntity', 'status', 'lines', 'recipients']);

        $this->fieldValues = $this->document->currentFieldValues();

        if (! $this->document->sent_at) {
            $this->workingRecipients = $this->document->defaultRecipients()
                ->map(fn (Contact $c) => ['contact_id' => $c->id, 'name' => $c->name, 'email' => $c->email])
                ->all();
        }
    }

    /** Whose edit permission applies here (AppServiceProvider's read-only guard) — see Document::isViewableBy(). */
    public function permissionPage(): string
    {
        return $this->document->isPendingLeadQuote() ? 'leads' : 'customers';
    }

    // ----- שדות טופס דיגיטלי -----

    public function saveFieldValues(): void
    {
        $this->fieldsError = null;

        try {
            $this->document->submitFieldValues($this->fieldValues);
        } catch (\RuntimeException $e) {
            $this->fieldsError = $e->getMessage();

            return;
        }

        $this->document->refresh();
    }

    /** FR-4.3/FR-8.7's prerequisite for a contract. */
    public function markReceived(ActivityLogger $activityLogger): void
    {
        $this->document->markReceived();

        $activityLogger->log('document.received', "טופס הזמנה עבור עסקה #{$this->document->deal_id} סומן כהתקבל", [
            'document_id' => $this->document->id, 'deal_id' => $this->document->deal_id,
        ]);
    }

    public function markSigned(ActivityLogger $activityLogger): void
    {
        $this->document->markSigned();

        $activityLogger->log('document.signed', "חוזה עבור עסקה #{$this->document->deal_id} סומן כנחתם", [
            'document_id' => $this->document->id, 'deal_id' => $this->document->deal_id,
        ]);
    }

    // ----- שורות חשבונית -----

    public function addLine(): void
    {
        $this->lineError = null;

        $data = $this->validate([
            'lineDescription' => ['required', 'string', 'max:255'],
            'lineQuantity' => ['required', 'numeric', 'gt:0', \App\Support\Money::maxRule()],
            'lineAmount' => ['required', 'numeric', 'gt:0', \App\Support\Money::maxRule()],
            'lineUnitPrice' => ['nullable', 'numeric', 'min:0', \App\Support\Money::maxRule()],
        ], [], ['lineDescription' => 'תיאור', 'lineAmount' => 'סכום']);

        try {
            $this->document->addLine(
                $data['lineDescription'],
                (float) $data['lineAmount'],
                (float) $data['lineQuantity'],
                $data['lineUnitPrice'] !== null && $data['lineUnitPrice'] !== '' ? (float) $data['lineUnitPrice'] : null,
            );
        } catch (\RuntimeException $e) {
            $this->lineError = $e->getMessage();

            return;
        }

        $this->reset(['lineDescription', 'lineUnitPrice', 'lineAmount']);
        $this->lineQuantity = '1';
        $this->document->refresh();
    }

    public function removeLine(int $lineId): void
    {
        $this->lineError = null;

        try {
            $this->document->removeLine($lineId);
        } catch (\RuntimeException $e) {
            $this->lineError = $e->getMessage();

            return;
        }

        $this->document->refresh();
    }

    // ----- נמענים -----

    public function addRecipient(): void
    {
        $this->cleanEmails('newRecipientEmail');

        $data = $this->validate([
            'newRecipientName' => ['required', 'string', 'max:255'],
            'newRecipientEmail' => ['nullable', 'email', 'max:255'],
        ], [], ['newRecipientName' => 'שם הנמען']);

        $this->workingRecipients[] = ['contact_id' => null, 'name' => $data['newRecipientName'], 'email' => $data['newRecipientEmail'] ?: null];
        $this->reset(['newRecipientName', 'newRecipientEmail']);
    }

    public function removeRecipient(int $index): void
    {
        unset($this->workingRecipients[$index]);
        $this->workingRecipients = array_values($this->workingRecipients);
    }

    /**
     * FR-4.2: a quote/order form/contract always goes out as the online
     * form with the PDF attached (Document::FORMAT_FORM_AND_PDF); an
     * invoice/credit note is issued through SUMIT ('digital'). FR-4.7: every
     * send is logged (inside Document::sendTo()). FR-2.12/FR-2.13: the
     * recipient rows created here are a permanent snapshot — never derived
     * live from contacts.is_primary again.
     */
    public function send(string $format, ActivityLogger $activityLogger, ExternalOperationRunner $runner, SummitClient $summit, SmoveClient $smove): void
    {
        $this->sendError = null;

        try {
            $operations = $this->document->sendTo($this->workingRecipients, $format, $activityLogger, $runner, $summit, $smove);
        } catch (\RuntimeException $e) {
            $this->sendError = $e->getMessage();

            return;
        }

        if ($operations['deleted'] ?? false) {
            $label = \App\Models\Document::TYPE_LABELS[$this->document->document_type] ?? 'המסמך';
            session()->flash('documentError', "ההפקה מול SUMIT נכשלה, ולכן טיוטת ה{$label} נמחקה. ניתן להפיק {$label} חדשה. פירוט השגיאה: ".$operations['summit']->error_message);
            $this->redirectRoute('deal-detail', $this->document->deal_id);

            return;
        }

        $this->document->refresh()->load('recipients');

        if ($operations['draft'] ?? false) {
            $this->notifyWarning('SUMIT במצב בדיקה — הופקה שם טיוטה בלבד, והיא לא נשלחה ללקוחה. כדי להפיק מסמך אמיתי, יש לכבות את מצב הבדיקה בהגדרות ולהפיק שוב.');

            return;
        }

        if ($operations['summit']?->status === ExternalOperation::STATUS_FAILED) {
            $this->sendError = 'ההפקה מול Summit נכשלה, ולכן המסמך לא נשלח ונשאר טיוטה: '.$operations['summit']->error_message;

            return;
        }

        if ($operations['smove']?->status === ExternalOperation::STATUS_FAILED) {
            $this->notifyWarning('המסמך נשלח, אך שליחת המייל דרך Smove נכשלה — ראו יומן פעילות.');

            return;
        }

        $this->notifySuccess($this->document->document_type === 'order_form' && $this->document->deal?->documents()->where('preceding_document_id', $this->document->id)->where('document_type', 'contract')->where('sent_at', $this->document->sent_at)->exists()
            ? 'טופס ההזמנה והחוזה נשלחו בהצלחה, במייל אחד.'
            : 'המסמך נשלח בהצלחה.');
    }

    /** The email exactly as it would go out — addressed to the first recipient with an email. */
    public function previewEmail(): void
    {
        $recipients = array_values(array_filter($this->workingRecipients, fn (array $r) => filled($r['email'] ?? null)));
        $first = $recipients[0] ?? ['name' => $this->document->partyName(), 'email' => ''];

        $this->showEmailPreview(
            $this->document->emailMessage((string) $first['name'], preview: true),
            $recipients ? collect($recipients)->map(fn (array $r) => "{$r['name']} <{$r['email']}>")->implode(', ') : 'אין עדיין נמען עם כתובת דוא"ל',
            'בתצוגה ובמייל הבדיקה הכפתור אינו פעיל, כדי שלא ייחתם המסמך האמיתי. '
                .(count($recipients) > 1 ? 'כל נמען מקבל מייל משלו, הפונה אליו בשמו.' : ''),
        );
    }

    #[Computed]
    public function chain()
    {
        return $this->document->deal?->documents()->with('status')->get() ?? collect([$this->document]);
    }
};
?>

<div>
    <div class="topbar">
        <div>
            <h1 style="margin-bottom:2px">{{ \App\Models\Document::TYPE_LABELS[$document->document_type] ?? $document->document_type }}</h1>
            <p style="color:var(--color-text-secondary); margin:0">{{ $document->partyName() }} · נוצר <span class="ltr-num">{{ $document->created_at->format('d/m/Y') }}</span></p>
        </div>
        <div style="display:flex; gap:var(--sp-sm); align-items:center">
            @if ($document->engagementStatusLabel())
                <span class="badge badge-neutral">{{ $document->engagementStatusLabel() }}</span>
            @endif
            @unless ($document->is_external)
                <a href="{{ route('document-print', $document) }}" target="_blank" class="btn btn-secondary">תצוגת הדפסה / PDF</a>
            @endunless
        </div>
    </div>

    <div class="doc-stepper">
        @foreach ($this->chain as $doc)
            <span class="doc-step {{ $doc->id === $document->id ? 'current' : 'done' }}">{{ \App\Models\Document::TYPE_LABELS[$doc->document_type] ?? $doc->document_type }}</span>
            @if (! $loop->last)<span class="doc-step-arrow">←</span>@endif
        @endforeach
    </div>

    <div class="cols2">
        <div>
            {{-- ===== תוכן המסמך (Snapshot) — a system document (invoice, credit note, expense invoice) has none: SUMIT lays it out from its lines. ===== --}}
            @if (filled(strip_tags((string) $document->rendered_content)))
                <div class="card" style="margin-bottom:var(--sp-lg)">
                    <h3>תוכן המסמך</h3>
                    <div style="white-space:pre-wrap; font-size:var(--fs-small); line-height:1.8">{!! $document->rendered_content !!}</div>
                </div>
            @endif

            @if ($document->document_type === 'invoice' && $document->businessEntity)
                <div class="card" style="margin-bottom:var(--sp-lg)">
                    <div class="field"><div class="k">עוסק</div><div class="v">{{ $document->businessEntity->name }} — {{ $document->businessEntity->classification }}</div></div>
                </div>
            @endif

            {{-- ===== שדות הטופס הדיגיטלי ===== --}}
            @if ($document->templateFields()->isNotEmpty())
                <div class="card" style="margin-bottom:var(--sp-lg)">
                    <h3>שדות הטופס</h3>
                    <div class="form-grid">
                        @foreach ($document->templateFields() as $field)
                            <div class="full">
                                <label>{{ $field->name }} @if ($field->is_required)<span style="color:var(--color-error)">*</span>@endif @if ($field->field_type === 'linked')<span class="scope-pill" style="margin-inline-start:6px">מקושר</span>@endif</label>
                                @if (\App\Services\DocumentLinkedFields::isMultiline($field->linked_field))
                                    <textarea wire:model="fieldValues.{{ $field->id }}" rows="3" @disabled($document->confirmed_at)></textarea>
                                @else
                                    <input type="text" wire:model="fieldValues.{{ $field->id }}" @disabled($document->confirmed_at)>
                                @endif
                            </div>
                        @endforeach
                        @if ($document->confirmed_at)
                            <p class="full text-text-secondary" style="font-size:var(--fs-caption); margin:0">הלקוחה אישרה את המסמך — שדותיו נעולים לעריכה.</p>
                        @else
                            <div class="full"><button type="button" wire:click="saveFieldValues" class="btn btn-primary">שמירת שדות</button></div>
                        @endif
                    </div>
                </div>
            @endif

            {{-- ===== שורות חשבונית ===== --}}
            @if ($document->document_type === 'invoice')
                <div class="card" style="margin-bottom:var(--sp-lg); padding:0; overflow:hidden">
                    <div style="padding: var(--sp-lg) var(--sp-lg) 0"><h3>פירוט</h3></div>
                    <div class="table-scroll">
                    <table>
                        <thead><tr><th>תיאור</th><th>כמות</th><th>מחיר יחידה</th><th>סכום</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($document->lines as $line)
                                <tr>
                                    <td>{{ $line->description }}</td>
                                    <td class="ltr-num">{{ $line->quantity }}</td>
                                    <td class="ltr-num">₪{{ number_format((float) $line->unit_price, 0) }}</td>
                                    <td class="ltr-num">₪{{ number_format((float) $line->amount, 0) }}</td>
                                    <td>
                                        @unless ($document->sent_at || $line->is_vat)
                                            <button type="button" wire:click="removeLine({{ $line->id }})" class="btn btn-ghost btn-sm">הסרה</button>
                                        @endunless
                                    </td>
                                </tr>
                            @endforeach
                            <tr class="total-row">
                                <td colspan="3">סה"כ לתשלום</td>
                                <td class="ltr-num">₪{{ number_format($document->totalAmount(), 0) }}</td>
                                <td></td>
                            </tr>
                        </tbody>
                    </table>
                    </div>
                    {{-- The balance owed follows the deal's amount, and the amount locks once the invoice is issued — so a mismatch here would stay. --}}
                    @php $invoiceMismatch = ! $document->sent_at && $document->deal && abs($document->totalAmount() - (float) $document->deal->agreed_amount) >= 0.005; @endphp
                    @if ($invoiceMismatch)
                        <div style="margin: var(--sp-md) var(--sp-lg) 0; background: var(--color-warning-bg); color: var(--color-warning); border-radius: var(--radius-control); padding: var(--sp-sm) var(--sp-md); font-size: var(--fs-small);">
                            סה"כ החשבונית (₪{{ number_format($document->totalAmount(), 2) }}) שונה מסכום העסקה (₪{{ number_format((float) $document->deal->agreed_amount, 2) }}). היתרה לתשלום מחושבת לפי סכום העסקה, ואחרי ההפקה לא ניתן לשנות אותו — כדאי לעדכן את סכום העסקה בכרטיס העסקה לפני ההפקה.
                        </div>
                    @endif
                    @unless ($document->sent_at)
                        {{-- Collapsed by default: the invoice already has its line(s); empty
                             inputs here read as "unfilled fields" rather than "add another line". --}}
                        <div style="padding: var(--sp-md) var(--sp-lg)" x-data="{ adding: {{ $errors->hasAny(['lineDescription', 'lineQuantity', 'lineAmount', 'lineUnitPrice']) ? 'true' : 'false' }} }">
                            <button type="button" x-show="! adding" x-on:click="adding = true" class="btn btn-ghost">+ הוספת שורה נוספת</button>
                            <form wire:submit="addLine" class="form-grid" x-show="adding" x-cloak>
                                <div><label>תיאור</label><input type="text" wire:model="lineDescription"></div>
                                <div><label>כמות</label><input type="text" class="ltr-num" dir="ltr" wire:model="lineQuantity"></div>
                                <div><label>מחיר יחידה (אופציונלי)</label><input type="text" class="ltr-num" dir="ltr" wire:model="lineUnitPrice"></div>
                                <div><label>סכום שורה</label><input type="text" class="ltr-num" dir="ltr" wire:model="lineAmount"></div>
                                <div class="full" style="display:flex; gap:var(--sp-sm)"><button type="submit" class="btn btn-secondary">הוספת השורה</button><button type="button" x-on:click="adding = false" class="btn btn-ghost">ביטול</button></div>
                            </form>
                        </div>
                    @endunless
                </div>
            @endif

            {{-- ===== חשבונית/זיכוי: הפקה מול Summit בלבד — אין טופס מקוון/PDF/נמענים במייל,
                 ההפקה החשבונאית מתבצעת ישירות מול Summit (לא Smove) בלחיצת הכפתור. ===== --}}
            @if ($document->is_external)
                <div class="card">
                    <h3>מסמך שנעשה מחוץ למערכת</h3>
                    @if ($document->external_number)<p style="margin:0">מספר המסמך: <span class="ltr-num">{{ $document->external_number }}</span></p>@endif
                </div>
            @elseif (in_array($document->document_type, ['invoice', 'credit_note'], true))
                <div class="card">
                    <h3>הפקה מול Summit</h3>
                    @if ($document->sent_at)
                        <p class="text-text-secondary" style="font-size:var(--fs-caption); margin-top:-4px">
                            הופק מול Summit בתאריך <span class="ltr-num">{{ $document->sent_at->format('d/m/Y H:i') }}</span>.
                        </p>
                    @else
                        @if ($document->summit_drafted_at)
                            <div style="margin-bottom: var(--sp-md); background: var(--color-warning-bg); color: var(--color-warning); border-radius: var(--radius-control); padding: var(--sp-sm) var(--sp-md); font-size: var(--fs-small);">
                                הופקה טיוטה ב-SUMIT בתאריך <span class="ltr-num">{{ $document->summit_drafted_at->format('d/m/Y H:i') }}</span>@if ($document->summit_draft_reference) (מס' <span class="ltr-num">{{ $document->summit_draft_reference }}</span>)@endif, במצב בדיקה — המסמך לא נשלח ללקוחה. ניתן להפיק אותו שוב.
                            </div>
                        @endif
                        <p style="font-size:var(--fs-small); margin:0">
                            SUMIT ישלח את המסמך אל:
                            @forelse ($workingRecipients as $recipient)
                                <span class="ltr-num" dir="ltr">{{ $recipient['email'] }}</span>@if ($recipient['name']) ({{ $recipient['name'] }})@endif{{ $loop->last ? '' : ',' }}
                            @empty
                                <span style="color:var(--color-warning)">אין ללקוחה גורם חשבונאי או איש קשר ראשי עם דוא"ל — SUMIT ישלח לכתובת שבכרטיס הלקוח אצלו, אם יש.</span>
                            @endforelse
                        </p>
                        <p class="text-text-secondary" style="font-size:var(--fs-caption); margin:4px 0 0">כל הגורמים החשבונאיים של הלקוחה (ובלעדיהם — איש הקשר הראשי).</p>
                        <div style="margin-top:var(--sp-lg)">
                            <button type="button" wire:click="send('digital')" class="btn btn-primary" @if ($document->document_type === 'invoice' && ($invoiceMismatch ?? false)) wire:confirm="סה&quot;כ החשבונית שונה מסכום העסקה, ואחרי ההפקה לא ניתן לשנות את סכום העסקה. להפיק בכל זאת?" @endif>{{ $document->summit_drafted_at ? 'הפקה שוב מול Summit' : 'הפקה מול Summit' }}</button>
                        </div>
                    @endif
                </div>
            @elseif ($document->document_type === 'expense_invoice')
                <div class="card">
                    <h3>חשבונית הוצאה</h3>
                    <p class="text-text-secondary" style="font-size:var(--fs-small); margin:0">חשבונית שהתקבלה מהספק {{ $document->partyName() }} — מסמך נכנס, אין לשלוח אותו.</p>
                </div>
            @else
                {{-- ===== נמענים ושליחה ===== --}}
                @php
                    $sendCompanions = $document->sendCompanions();
                    $pairedOrderForm = $document->pairedOrderForm();
                @endphp
                <div class="card">
                    <h3>נמענים</h3>

                    @if ($pairedOrderForm)
                        <p class="text-text-secondary" style="font-size:var(--fs-small); margin:0">החוזה נשלח יחד עם טופס ההזמנה, במייל אחד. בוחרים נמענים ושולחים <a href="{{ route('document-view', $pairedOrderForm) }}">במסך טופס ההזמנה</a>.</p>
                    @elseif ($document->sent_at)
                        <p class="text-text-secondary" style="font-size:var(--fs-caption); margin-top:-4px">נשלח בתאריך <span class="ltr-num">{{ $document->sent_at->format('d/m/Y H:i') }}</span> כ{{ $document->sentFormatLabel() }}.</p>
                        <div class="recipients-row">
                            @foreach ($document->recipients as $recipient)
                                <span class="chip-recipient">{{ $recipient->recipient_name }}</span>
                            @endforeach
                        </div>
                    @else
                        <p class="text-text-secondary" style="font-size:var(--fs-caption); margin-top:-4px">ברירת מחדל: אנשי קשר ראשיים · שינוי כאן משפיע רק על שליחה זו</p>
                        @if ($document->isPendingLeadQuote())
                            <p class="text-text-secondary" style="font-size:var(--fs-caption); margin-top:-4px">כשהנמענת תאשר את הצעת המחיר בטופס המקוון, הליד יומר אוטומטית ללקוחה ותיפתח עבורה עסקה לפי ההצעה.</p>
                        @endif
                        <div class="recipients-row">
                            @forelse ($workingRecipients as $index => $recipient)
                                <span class="chip-recipient">{{ $recipient['name'] }}<button type="button" wire:click="removeRecipient({{ $index }})" aria-label="הסרה">×</button></span>
                            @empty
                                <span class="text-text-secondary" style="font-size:var(--fs-small)">אין נמענים — יש להוסיף לפחות נמען אחד.</span>
                            @endforelse
                        </div>
                        <div class="form-grid">
                            <div><input type="text" wire:model="newRecipientName" placeholder="שם הנמען"></div>
                            <div><input type="text" wire:model="newRecipientEmail" class="ltr-num" dir="ltr" placeholder="דוא״ל (אופציונלי)"></div>
                            <div class="full"><button type="button" wire:click="addRecipient" class="btn btn-ghost">+ הוספת נמען לשליחה זו</button></div>
                        </div>
                        @if ($sendCompanions)
                            <p class="text-text-secondary" style="font-size:var(--fs-caption); margin:var(--sp-lg) 0 0">טופס ההזמנה והחוזה יישלחו יחד, במייל אחד: קישור לטופס המקוון של כל אחד מהם, ושניהם מצורפים גם כקובצי PDF.</p>
                        @else
                            <p class="text-text-secondary" style="font-size:var(--fs-caption); margin:var(--sp-lg) 0 0">הלקוחה תקבל מייל עם קישור לטופס המקוון, והמסמך מצורף אליו גם כקובץ PDF.</p>
                        @endif
                        <div style="display:flex; gap:var(--sp-sm); flex-wrap:wrap; margin-top:var(--sp-sm)">
                            <button type="button" wire:click="send('{{ \App\Models\Document::FORMAT_FORM_AND_PDF }}')" class="btn btn-primary">{{ $sendCompanions ? 'שליחת טופס ההזמנה והחוזה' : 'שליחה ללקוחה' }}</button>
                            <button type="button" wire:click="previewEmail" class="btn btn-secondary">תצוגה מקדימה</button>
                        </div>
                    @endif
                </div>
            @endif
        </div>

        <div>
            {{-- ===== סטטוס תהליך ===== --}}
            <div class="card">
                <h3>סטטוס תהליך</h3>
                <div class="field"><div class="k">נשלח</div><div class="v ltr-num">{{ $document->sent_at?->format('d/m/Y H:i') ?? '—' }}</div></div>
                <div class="field"><div class="k">נפתח ע"י הלקוחה</div><div class="v ltr-num">{{ $document->viewed_at?->format('d/m/Y H:i') ?? '—' }}</div></div>
                <div class="field"><div class="k">התקבל</div><div class="v ltr-num">{{ $document->received_at?->format('d/m/Y H:i') ?? '—' }}</div></div>
                <div class="field"><div class="k">נחתם</div><div class="v ltr-num">{{ $document->signed_at?->format('d/m/Y H:i') ?? '—' }}</div></div>
                <div class="field"><div class="k">אושר ע"י הלקוחה</div><div class="v ltr-num">{{ $document->confirmed_at?->format('d/m/Y H:i') ?? '—' }}</div></div>

                @if ($document->document_type === 'order_form' && ! $document->received_at)
                    <button type="button" wire:click="markReceived" class="btn btn-primary" style="margin-top:var(--sp-md)">סימון כטופס שהתקבל</button>
                @endif
                @if ($document->document_type === 'contract' && ! $document->signed_at)
                    <button type="button" wire:click="markSigned" class="btn btn-primary" style="margin-top:var(--sp-md)">סימון כחוזה שנחתם</button>
                @endif
            </div>
        </div>
    </div>
    <x-email-preview />
</div>
