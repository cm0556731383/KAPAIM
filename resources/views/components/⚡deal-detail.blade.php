<?php

use App\Concerns\CleansEmails;
use App\Concerns\Notifies;
use App\Concerns\PreviewsEmails;
use App\Models\BusinessEntity;
use App\Models\Deal;
use App\Models\DealFile;
use App\Models\Document;
use App\Models\DocumentTemplate;
use App\Models\Payment;
use App\Models\PaymentLink;
use App\Models\PaymentMethod;
use App\Models\ExternalOperation;
use App\Models\Receipt;
use App\Models\StatusDefinition;
use App\Models\Program;
use App\Models\Bundle;
use App\Support\DealLines;
use App\Services\ActivityLogger;
use App\Services\Integrations\ExternalOperationRunner;
use App\Services\Integrations\SmoveClient;
use App\Services\Integrations\SummitClient;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Build-plan 06 — מסך עסקה. A Deal only ever exists via
 * Deal::createForCustomer() (called from ⚡customer-detail.blade.php's
 * "עסקאות" tab) — this component never creates one, only displays it and
 * drives its status workflow (FR-8.19: optimistic locking on `version`).
 *
 * Build-plan 07 adds the "מסמכים" section below: the deal's document chain
 * (quote -> order_form -> contract -> invoice) and "generate next document"
 * buttons, gated by Document::canGenerate()/generateFor() (FR-4.3/FR-4.4,
 * FR-8.7/FR-8.8).
 *
 * Build-plan 08 adds the "תשלומים" section: payment history + outstanding
 * balance, a record-payment form (Deal::recordPayment(), FR-4.30-FR-4.34/
 * FR-8.19), "סימון כנפרע" for check payments (Payment::markCleared(),
 * FR-4.28), and receipt issuance (Receipt::issueFor(), FR-4.5/FR-4.23-FR-4.29).
 */
new
#[Layout('layouts.app', ['title' => 'כרטיס עסקה — כפיים'])]
class extends Component
{
    use CleansEmails;
    use Notifies;
    use PreviewsEmails;
    use WithFileUploads;

    public Deal $deal;

    /** Files chosen in the deal's "תיקיית קבצים" box — stored as soon as their upload finishes. */
    public array $dealUploads = [];

    /** The `version` this component loaded the deal with — see Deal::updateStatusWithLock(). */
    public int $loadedVersion;

    public string $selectedStatusId = '';

    public string $agreedAmount = '';

    public string $specialRequest = '';

    public string $orderPurpose = '';

    public bool $isPastDeal = false;

    /** תאריך צפי תשלום — the collection task shows from this date; emptied = the day the deal was opened. */
    public string $expectedPaymentDate = '';

    public string $studentsCount = '';

    /** Price by number of students — the agreed amount is students × price per student. */
    public bool $pricedPerStudent = false;

    public string $pricePerStudent = '';

    /** Discount percent (2026-12-02) — agreedAmount above is the price before it. */
    public string $discountPercent = '';

    /** "כולל מע\"מ" (2026-12-16) — agreed_amount then includes VAT, the invoice comes from a licensed dealer. */
    public bool $includesVat = false;

    public string $paymentMethodId = '';

    /** FR-8.19 conflict error — a friendly banner, not a silent overwrite. */
    public ?string $statusError = null;

    /** FR-4.30/FR-4.31 error from Deal::updatePaymentMethod() — a friendly banner, not a silent block. */
    public ?string $detailsError = null;

    // ===== מסמכים (DOCUMENT) =====
    public string $invoiceBusinessEntityId = '';

    /** Business-rule error from Document::generateFor() (FR-4.3/FR-4.4/FR-4.21/FR-8.7/FR-8.8/FR-8.9). */
    public ?string $documentError = null;

    // ===== תשלומים וקבלות (PAYMENT/RECEIPT) =====
    public string $paymentAmount = '';

    public string $paymentDate = '';

    /** Business-rule error from Deal::recordPayment()/Payment::markCleared()/Receipt::issueFor(). */
    public ?string $paymentError = null;

    /** The receipt waiting for its entity (Receipt::entityChoicesFor()): its payment (null = before payment) and the choice. */
    public ?int $receiptEntityPaymentId = null;

    public bool $receiptEntityPending = false;

    public string $receiptEntityId = '';

    /** Payment being corrected inline — only a Payment::isEditable() one. */
    public ?int $editingPaymentId = null;
    public string $editPaymentAmount = '';
    public string $editPaymentDate = '';
    public string $editCheckNumber = '';
    public string $editCheckDueDate = '';
    public string $editCheckBank = '';
    public string $editCheckBranch = '';
    public string $editCheckAccount = '';

    /** The payments box's chosen type for this payment — independent of the deal's planned method. */
    public string $payMethodId = '';

    /** Checks being recorded together: each {number, due_date, amount}. */
    public array $checkRows = [];

    // ===== קישור לתשלום (PaymentLink) =====
    public string $linkAmount = '';

    public string $linkEmail = '';

    // ===== תוכניות ומארזים בעסקה (DEAL_ITEM, 2026-11-24) =====
    public bool $editingItems = false;

    /** The lines being edited — App\Support\DealLines. */
    public array $itemLines = [];

    public string $itemPicker = '';

    public ?string $itemsError = null;

    public function editItems(): void
    {
        $this->itemsError = $this->deal->itemsLockReason();

        if ($this->itemsError) {
            return;
        }

        $this->resetValidation();
        $this->itemLines = DealLines::fromDeal($this->deal->load('items'));
        $this->editingItems = true;
    }

    public function cancelItemsEdit(): void
    {
        $this->reset(['editingItems', 'itemLines', 'itemPicker', 'itemsError']);
    }

    public function updatedItemPicker(): void
    {
        $this->itemLines = DealLines::add($this->itemLines, $this->itemPicker, $this->itemPriceFor(...));
        $this->itemPicker = '';
    }

    public function removeItemLine(int $index): void
    {
        unset($this->itemLines[$index]);
        $this->itemLines = array_values($this->itemLines);
    }

    private function itemPriceFor(?Program $program, ?Bundle $bundle): float
    {
        return Deal::defaultAgreedAmount($this->deal->customer, $program, $bundle, $this->deal->class_tier);
    }

    public function saveItems(ActivityLogger $activityLogger): void
    {
        $this->itemsError = null;
        $this->validate(DealLines::rules('itemLines'), [], DealLines::attributes('itemLines'));

        $before = $this->deal->itemsLabel().' (₪'.number_format((float) $this->deal->agreed_amount, 0).')';

        try {
            $this->deal->replaceItems($this->loadedVersion, DealLines::toItems($this->itemLines));
        } catch (\RuntimeException $e) {
            $this->itemsError = $e->getMessage();

            return;
        }

        $activityLogger->log('deal.items_updated', "עודכנו התוכניות בעסקה #{$this->deal->id}: {$before} ← {$this->deal->itemsLabel()} (₪".number_format((float) $this->deal->agreed_amount, 0).')', [
            'deal_id' => $this->deal->id, 'customer_id' => $this->deal->customer_id,
        ]);

        $this->cancelItemsEdit();
        $this->syncFields();
        $this->pairContractTemplateId = (string) (DocumentTemplate::defaultContractFor($this->deal)?->id ?? '');
        $this->notifySuccess('התוכניות והסכומים בעסקה עודכנו.');
    }

    #[Computed]
    public function catalogPrograms()
    {
        return Program::where('is_active', true)->orderBy('name')->get();
    }

    /** The deal's file folder (2026-11-24). */
    #[Computed]
    public function dealFiles()
    {
        return $this->deal->files()->with('uploader')->get();
    }

    /** Files chosen in the folder box are stored right away — DealFile::attachTo(). */
    public function updatedDealUploads(): void
    {
        $this->validate(
            ['dealUploads' => ['array', 'max:20'], 'dealUploads.*' => ['file', 'mimes:'.DealFile::MIMES, 'max:'.DealFile::MAX_KB]],
            [
                'dealUploads.*.mimes' => 'ניתן להעלות קובצי PDF או תמונות (JPG, PNG, WEBP, GIF, HEIC) בלבד.',
                'dealUploads.*.max' => 'קובץ גדול מדי — עד 10MB לקובץ.',
                'dealUploads.max' => 'עד 20 קבצים בכל העלאה.',
            ],
        );

        $logger = app(ActivityLogger::class);
        foreach ($this->dealUploads as $upload) {
            $file = DealFile::attachTo($this->deal, $upload, auth()->user());
            $logger->log('deal.file_uploaded', "הועלה הקובץ \"{$file->original_name}\" לעסקה #{$this->deal->id}", [
                'deal_id' => $this->deal->id, 'customer_id' => $this->deal->customer_id,
            ]);
        }

        $count = count($this->dealUploads);
        $this->dealUploads = [];
        unset($this->dealFiles);
        $this->notifySuccess($count === 1 ? 'הקובץ נשמר בתיקיית העסקה.' : "{$count} קבצים נשמרו בתיקיית העסקה.");
    }

    public function deleteDealFile(int $fileId, ActivityLogger $logger): void
    {
        $file = $this->deal->files()->findOrFail($fileId);
        $name = $file->original_name;
        $file->remove();
        $logger->log('deal.file_removed', "נמחק הקובץ \"{$name}\" מעסקה #{$this->deal->id}", [
            'deal_id' => $this->deal->id, 'customer_id' => $this->deal->customer_id,
        ]);
        unset($this->dealFiles);
        $this->notifySuccess('הקובץ נמחק.');
    }

    /** Programs in the edited lines that the customer already bought in another deal. */
    #[Computed]
    public function itemsAlreadyPurchased(): array
    {
        return $this->deal->customer->alreadyPurchasedIn($this->itemLines, $this->deal->id);
    }

    #[Computed]
    public function catalogBundles()
    {
        return Bundle::where('is_active', true)->where('is_subscription_type', false)->orderBy('name')->get();
    }

    public function mount(Deal $deal): void
    {
        abort_unless(auth()->user()->can('deals.view'), 403);

        $this->deal = $deal->load(['customer.school', 'program', 'bundle', 'status', 'paymentMethod', 'items.program', 'items.bundle']);
        $this->syncFields();
        // Locked once SUMIT issued anything for the deal (Deal::lockToBusinessEntity()).
        $this->invoiceBusinessEntityId = (string) ($this->deal->business_entity_id ?? '');
        $this->preselectInvoiceEntity();
        // Set by ⚡document-view when a failed Summit issuance deleted the invoice draft.
        $this->documentError = session('documentError');
        $this->payMethodId = (string) ($this->deal->payment_method_id ?? '');
        // The pair window opens on the program's/bundle's default contract (catalog).
        $this->pairContractTemplateId = (string) (\App\Models\DocumentTemplate::defaultContractFor($this->deal)?->id ?? '');
        $this->resetLinkForm();
        $this->addCheckRow();
    }

    /** The type ('card', 'recurring', 'check', ...) chosen in the payments box. */
    public function payType(): ?string
    {
        return $this->activePaymentMethods->firstWhere('id', (int) $this->payMethodId)?->type;
    }

    /** Defaults: the outstanding balance, to the billing contact (else the primary one). */
    private function resetLinkForm(): void
    {
        $balance = $this->deal->outstandingBalance();
        // A standing-order deal pays its first month by link; a card deal its balance.
        $amount = $this->payType() === 'recurring' ? $this->deal->standingOrderPlan()['monthly'] : $balance;
        $this->linkAmount = $balance > 0 ? (string) round($amount, 2) : '';
        $contacts = $this->linkRecipients;
        $this->linkEmail = (string) ($contacts->firstWhere('is_accounting_contact', true)?->email ?? $contacts->firstWhere('is_primary', true)?->email ?? $contacts->first()?->email ?? '');
    }

    private function syncFields(): void
    {
        $this->loadedVersion = $this->deal->version;
        $this->selectedStatusId = (string) $this->deal->status_id;
        // The amount field is the price before the discount; the deal keeps the one after it.
        $this->agreedAmount = (string) $this->deal->amountBeforeDiscount();
        $this->discountPercent = $this->deal->hasDiscount() ? rtrim($this->deal->discountLabel(), '%') : '';
        $this->specialRequest = (string) $this->deal->special_request;
        $this->orderPurpose = (string) $this->deal->order_purpose;
        $this->isPastDeal = (bool) $this->deal->is_past_deal;
        $this->expectedPaymentDate = (string) ($this->deal->expected_payment_date ?? $this->deal->purchased_at)?->toDateString();
        $this->includesVat = $this->deal->includesVat();
        $this->studentsCount = (string) ($this->deal->students_count ?? '');
        $this->pricedPerStudent = $this->deal->isPricedPerStudent();
        $this->pricePerStudent = $this->pricedPerStudent ? (string) (float) $this->deal->price_per_student : '';
        $this->paymentMethodId = (string) ($this->deal->payment_method_id ?? '');
    }

    /**
     * Saved through Deal::updateDetailsWithLock() — the same version check as
     * status changes and payments (FR-8.19), so a stale tab gets the
     * conflict message instead of overwriting. The amount locks once
     * invoiced (Deal::amountLockReason()).
     */
    /** Priced per student: the amount field shows students × price as they're typed. */
    public function updatedPricePerStudent(): void
    {
        $this->fillPerStudentAmount();
    }

    public function updatedStudentsCount(): void
    {
        $this->fillPerStudentAmount();
    }

    public function updatedPricedPerStudent(): void
    {
        $this->fillPerStudentAmount();
    }

    private function fillPerStudentAmount(): void
    {
        if (! $this->pricedPerStudent || ! is_numeric($this->pricePerStudent) || ! ctype_digit(trim($this->studentsCount))) {
            return;
        }

        $amount = Deal::perStudentAmount(trim($this->studentsCount), $this->pricePerStudent);
        $this->agreedAmount = (string) $amount;
    }

    public function saveDetails(ActivityLogger $activityLogger): void
    {
        $this->detailsError = null;

        if ($this->pricedPerStudent) {
            $this->validate([
                'pricePerStudent' => ['required', 'numeric', 'gt:0', \App\Support\Money::maxRule()],
                'studentsCount' => ['required', 'integer', 'min:1'],
            ], [], ['pricePerStudent' => 'מחיר לתלמידה', 'studentsCount' => 'מספר תלמידות']);

            $this->agreedAmount = (string) Deal::perStudentAmount($this->studentsCount, $this->pricePerStudent);
        }

        $data = $this->validate([
            'agreedAmount' => ['required', 'numeric', 'gt:0', \App\Support\Money::maxRule()],
            'specialRequest' => ['nullable', 'string'],
            'orderPurpose' => ['nullable', 'string', 'max:2000'],
            'isPastDeal' => ['boolean'],
            'expectedPaymentDate' => ['nullable', 'date_format:Y-m-d'],
            'paymentMethodId' => ['nullable', 'exists:payment_methods,id'],
            'studentsCount' => ['nullable', 'integer', 'min:0'],
            'discountPercent' => ['nullable', 'numeric', 'min:0', 'lt:100'],
            'includesVat' => ['boolean'],
        ], [], ['agreedAmount' => 'סכום מוסכם', 'studentsCount' => 'מספר תלמידות', 'orderPurpose' => 'מטרת ההזמנה', 'discountPercent' => 'אחוז הנחה', 'expectedPaymentDate' => 'תאריך צפי תשלום']);

        $expectedPaymentDate = $data['expectedPaymentDate'] ?: $this->deal->purchased_at->toDateString();
        $expectedDateChanged = $expectedPaymentDate !== $this->deal->expected_payment_date?->toDateString();

        $lockReason = $this->deal->amountLockReason();
        $discountPercent = (float) $data['discountPercent'] > 0 ? round((float) $data['discountPercent'], 2) : null;

        // agreedAmount is the price before the discount — the lines' sum.
        $grossChanged = abs((float) $data['agreedAmount'] - $this->deal->amountBeforeDiscount()) >= 0.005;
        $discountChanged = abs((float) $discountPercent - (float) $this->deal->discount_percent) >= 0.005;
        $vatChanged = (bool) $data['includesVat'] !== $this->deal->includesVat();
        $vatPercent = ! $data['includesVat'] ? null : ($vatChanged ? Deal::VAT_PERCENT : (float) $this->deal->vat_percent);
        $agreed = Deal::finalAmount($data['agreedAmount'], $discountPercent, $vatPercent);

        if ($lockReason && ($grossChanged || $discountChanged)) {
            $this->addError($grossChanged ? 'agreedAmount' : 'discountPercent', $lockReason);

            return;
        }

        if ($vatChanged && ($vatLock = $this->deal->vatLockReason((bool) $data['includesVat']))) {
            $this->addError('includesVat', $vatLock);

            return;
        }

        // With several lines the amount is their sum — changed through the lines.
        if ($grossChanged && $this->deal->items->count() > 1) {
            $this->addError('agreedAmount', 'בעסקה כמה תוכניות — הסכום הוא סכום השורות, ומשנים אותו בעריכת התוכניות בעסקה.');

            return;
        }

        try {
            if ($grossChanged && $this->deal->items->count() === 1) {
                $this->deal->items->first()->update(['amount' => $data['agreedAmount']]);
            }

            $this->deal->updateDetailsWithLock($this->loadedVersion, [
                'agreed_amount' => $agreed,
                'discount_percent' => $discountPercent,
                'vat_percent' => $vatPercent,
                'special_request' => $data['specialRequest'] ?: null,
                'order_purpose' => trim((string) $data['orderPurpose']) ?: null,
                'is_past_deal' => (bool) $data['isPastDeal'],
                'expected_payment_date' => $expectedPaymentDate,
                'students_count' => $data['studentsCount'] !== null && $data['studentsCount'] !== '' ? (int) $data['studentsCount'] : null,
                'price_per_student' => $this->pricedPerStudent ? round((float) $this->pricePerStudent, 2) : null,
                'payment_method_id' => $data['paymentMethodId'] ?: null,
            ]);
        } catch (\RuntimeException $e) {
            $this->detailsError = $e->getMessage();

            return;
        }

        if ($grossChanged || $discountChanged || $vatChanged) {
            $this->deal->refresh()->syncSubscriptionPrice();
        }

        if ($expectedDateChanged) {
            \App\Services\DealTasks::rescheduleCollection($this->deal);
        }

        $activityLogger->log('deal.updated', "עודכנו פרטי עסקה #{$this->deal->id}".($discountChanged ? ($discountPercent ? " — הנחה {$this->deal->discountLabel()}" : ' — ההנחה הוסרה') : '').($vatChanged ? ($vatPercent ? ' — כולל מע"מ' : ' — ללא מע"מ') : '').($expectedDateChanged ? ' — צפי תשלום '.$this->deal->expected_payment_date->format('d/m/Y') : ''), [
            'deal_id' => $this->deal->id, 'customer_id' => $this->deal->customer_id,
        ]);

        // A past deal needs no collecting — its open collection task closes now, not at tonight's run.
        if ($data['isPastDeal']) {
            \App\Models\Task::where('task_type', 'collection')->where('status', \App\Models\Task::STATUS_OPEN)
                ->where('deal_id', $this->deal->id)->get()->each->markDone();
        }

        $this->deal->refresh()->load('paymentMethod', 'items.program', 'items.bundle');
        $this->preselectInvoiceEntity();
        $this->syncFields();
    }

    /**
     * FR-8.19 (this stage's slice): status changes go through
     * Deal::updateStatusWithLock(), which enforces `WHERE id = ? AND
     * version = ?` — a conflict (someone else changed the deal first)
     * surfaces here as a friendly banner instead of silently overwriting.
     */
    public function updateStatus(ActivityLogger $activityLogger): void
    {
        $this->statusError = null;

        $data = $this->validate(['selectedStatusId' => ['required', \Illuminate\Validation\Rule::exists('status_definitions', 'id')->where('scope', 'deal')]]);

        $oldStatusName = $this->deal->status?->name;
        $newStatus = StatusDefinition::findOrFail($data['selectedStatusId']);

        // Cancellation is final; "שולמה"/"נשלחה חשבונית" follow payments and invoices.
        if ($error = $this->deal->manualStatusChangeError($newStatus)) {
            $this->statusError = $error;
            $this->syncFields();

            return;
        }

        try {
            $this->deal->updateStatusWithLock($this->loadedVersion, $newStatus->id);
        } catch (\RuntimeException $e) {
            $this->statusError = $e->getMessage();

            return;
        }

        $activityLogger->log('deal.status_changed', "סטטוס עסקה #{$this->deal->id} שונה מ\"{$oldStatusName}\" ל\"{$newStatus->name}\"", [
            'deal_id' => $this->deal->id,
            'customer_id' => $this->deal->customer_id,
            'metadata' => ['old_status' => $oldStatusName, 'new_status' => $newStatus->name],
        ]);

        $this->deal->load('status');
        $this->syncFields();

        $this->notifySuccess("סטטוס העסקה עודכן ל\"{$newStatus->name}\".");
    }

    /**
     * FR-7.24: the "עדכון סטטוס" submit button only needs a confirmation
     * when the selected status is the terminal/irreversible one — routine
     * status progression (quote -> paid, etc.) isn't warned. The select
     * uses wire:model.live so this re-evaluates server-side on every change.
     */
    public function isSelectedStatusCancellation(): bool
    {
        return optional($this->dealStatuses->firstWhere('id', (int) $this->selectedStatusId))->name === Deal::CANCELLED_STATUS_NAME;
    }

    #[Computed]
    public function dealStatuses()
    {
        return StatusDefinition::where('scope', 'deal')->where('is_active', true)->orderBy('sort_order')->get();
    }

    /** The dropdown offers only the current status and the ones a user may set by hand. */
    #[Computed]
    public function selectableDealStatuses()
    {
        return $this->dealStatuses
            ->filter(fn (StatusDefinition $status) => $status->id === $this->deal->status_id || ! $this->deal->manualStatusChangeError($status))
            ->values();
    }

    #[Computed]
    public function paymentMethods()
    {
        return PaymentMethod::where('is_active', true)->orderBy('name')->get();
    }

    // ----- מסמכים (DOCUMENT) -----

    /**
     * Generates the next document in the chain using the sole active
     * template of that type (the template-manager screen is where multiple
     * active templates per type, if ever needed, would be disambiguated —
     * out of scope here). Document::generateFor() is the only place a
     * Document row is ever created and re-checks every business rule
     * server-side regardless of what the UI already disabled.
     */
    /** A deal's own document types — a supplier's expense invoice belongs to the expenses screen. */
    public function dealDocumentTypes(): array
    {
        return array_diff_key(Document::TYPE_LABELS, ['expense_invoice' => true]);
    }

    /** Credit note for a cancelled non-subscription deal — the owner sets what it's for and how much. */
    public string $creditDescription = 'זיכוי בגין ביטול עסקה';
    public string $creditAmount = '';

    public function generateDealCreditNote(ActivityLogger $activityLogger, ExternalOperationRunner $runner, SummitClient $summit, SmoveClient $smove): void
    {
        $this->documentError = null;

        if ($this->deal->subscription) {
            $this->documentError = 'זיכוי על מנוי מופק מכרטיס הלקוח, בלשונית מנוי — לפי החודשים שבוטלו.';

            return;
        }

        $invoiceTotal = (float) ($this->deal->issuedInvoice()?->totalAmount() ?? 0);

        $data = $this->validate([
            'creditDescription' => ['required', 'string', 'max:255'],
            'creditAmount' => ['required', 'numeric', 'gt:0', \App\Support\Money::maxRule(), 'lte:'.$invoiceTotal],
        ], ['creditAmount.lte' => 'סכום הזיכוי לא יכול לעלות על סכום החשבונית (₪'.number_format($invoiceTotal, 2).').'],
            ['creditDescription' => 'פירוט', 'creditAmount' => 'סכום']);

        try {
            ['document' => $document, 'operations' => $operations] = Document::issueCreditNoteFor($this->deal, (float) $data['creditAmount'], $data['creditDescription'], $activityLogger, $runner, $summit, $smove);
        } catch (\RuntimeException $e) {
            $this->documentError = $e->getMessage();

            return;
        }

        $activityLogger->log('document.credit_note_generated', "הופקה חשבונית זיכוי בסך ₪{$data['creditAmount']} לעסקה #{$this->deal->id}: {$data['creditDescription']}", [
            'deal_id' => $this->deal->id, 'customer_id' => $this->deal->customer_id,
            'metadata' => ['document_id' => $document->id, 'amount' => (float) $data['creditAmount']],
        ]);

        unset($this->documents);
        $this->dispatch('close-modals');

        if (($operations['summit'] ?? null)?->status === \App\Models\ExternalOperation::STATUS_FAILED) {
            $this->documentError = 'ההפקה ב-SUMIT נכשלה, ולכן טיוטת הזיכוי נמחקה ולא נשלח דבר ללקוחה. אפשר לנסות שוב. פירוט השגיאה: '.$operations['summit']->error_message;

            return;
        }

        $this->notifySuccess('הזיכוי הופק ב-SUMIT ונשלח ללקוחה במייל.');
    }

    /**
     * The active templates of each template-based document type. With more
     * than one active template of a type, its "+ הפקת …" button asks which
     * one to use (the business owner's 2026-10-16 choice) instead of silently
     * taking the oldest.
     *
     * @return \Illuminate\Support\Collection<string, \Illuminate\Support\Collection<int, DocumentTemplate>>
     */
    #[Computed]
    public function activeTemplatesByType()
    {
        return DocumentTemplate::where('is_active', true)->orderBy('name')->orderBy('id')->get()->groupBy('document_type');
    }

    public function generateDocument(string $documentType, ?int $templateId = null): void
    {
        $this->documentError = null;

        // The order form and contract go out together only (generateOrderFormAndContract()).
        if (in_array($documentType, ['order_form', 'contract'], true)) {
            $this->documentError = 'טופס הזמנה וחוזה מופקים ונשלחים יחד, במייל אחד — בכפתור "+ הפקת טופס הזמנה וחוזה".';

            return;
        }

        if (in_array($documentType, DocumentTemplate::SYSTEM_TYPES, true)) {
            $template = $documentType;
        } else {
            $active = $this->activeTemplatesByType->get($documentType, collect());

            $template = match (true) {
                $templateId !== null => $active->firstWhere('id', $templateId),
                $active->count() > 1 => false,
                default => $active->first(),
            };

            if ($template === false) {
                $this->documentError = 'יש כמה תבניות פעילות לסוג מסמך זה — יש לבחור באיזו תבנית להשתמש.';

                return;
            }
        }

        if (! $template) {
            $this->documentError = $templateId !== null
                ? 'התבנית שנבחרה כבר אינה פעילה — יש לבחור תבנית אחרת.'
                : 'לא נמצאה תבנית פעילה עבור סוג מסמך זה — יש להגדיר תבנית תחילה במסך תבניות מסמכים.';
            $this->dispatch('close-modals');

            return;
        }

        try {
            $document = Document::generateFor(
                $this->deal,
                $template,
                'digital',
                $documentType === 'invoice' ? ($this->invoiceBusinessEntityId ?: null) : null,
            );
        } catch (\RuntimeException $e) {
            $this->documentError = $e->getMessage();
            $this->dispatch('close-modals');

            return;
        }

        unset($this->documents);

        $this->redirect(route('document-view', $document), navigate: false);
    }

    /**
     * 2026-09-08 request: a document sent with a PDF (Document::
     * canBeMarkedSignedByHand()) may come back signed on paper rather than
     * through the online form, and staff records that here instead. Reuses Document::confirm() as-is (same confirmed_at/
     * received_at/signed_at side effects a real online confirmation would
     * have triggered) rather than a parallel "mark signed" concept.
     */
    public function markDocumentSigned(int $documentId, ActivityLogger $activityLogger): void
    {
        $this->documentError = null;

        $document = $this->deal->documents()->findOrFail($documentId);

        try {
            $document->confirm([], $activityLogger);
        } catch (\RuntimeException $e) {
            $this->documentError = $e->getMessage();

            return;
        }

        unset($this->documents);
    }

    #[Computed]
    public function documents()
    {
        return $this->deal->documents()->with(['documentTemplate', 'status'])->get();
    }

    /**
     * 2026-12-16: the entity follows "כולל מע"מ" — a licensed dealer with VAT,
     * an exempt one without; when exactly one fits it's picked by itself.
     */
    private function preselectInvoiceEntity(): void
    {
        if ($this->deal->business_entity_id) {
            return;
        }

        $current = $this->activeBusinessEntities->firstWhere('id', (int) $this->invoiceBusinessEntityId);

        if ($current && $this->deal->entityFitsVat($current)) {
            return;
        }

        $fitting = $this->activeBusinessEntities->filter(fn ($entity) => $this->deal->entityFitsVat($entity));
        $this->invoiceBusinessEntityId = $fitting->count() === 1 ? (string) $fitting->first()->id : '';
    }

    #[Computed]
    public function activeBusinessEntities()
    {
        return BusinessEntity::where('is_active', true)->orderBy('name')->get();
    }

    /** Chosen in the "+ הפקת טופס הזמנה וחוזה" window when a type has several active templates. */
    public string $pairOrderFormTemplateId = '';
    public string $pairContractTemplateId = '';

    /**
     * The order form and the contract together, to go out in one email
     * (Document::generateOrderFormAndContract()) — opens the order form,
     * whose send sends both.
     */
    public function generateOrderFormAndContract(): void
    {
        $this->documentError = null;
        // Nothing chosen: the order form's first template, the deal's default contract (Document::generateOrderFormAndContract()).
        $pick = fn (string $type, string $id) => $id !== ''
            ? $this->activeTemplatesByType->get($type, collect())->firstWhere('id', (int) $id)
            : null;

        try {
            ['order_form' => $orderForm] = Document::generateOrderFormAndContract(
                $this->deal,
                $pick('order_form', $this->pairOrderFormTemplateId),
                $pick('contract', $this->pairContractTemplateId),
            );
        } catch (\RuntimeException $e) {
            $this->documentError = $e->getMessage();
            $this->dispatch('close-modals');

            return;
        }

        $this->redirect(route('document-view', $orderForm), navigate: false);
    }

    /** A deal gets its order form and contract as a pair until it has a contract. */
    public function canGenerateOrderFormAndContract(): bool
    {
        return ! $this->documents->contains('document_type', 'contract');
    }

    public function canGenerateDocument(string $documentType): bool
    {
        return Document::canGenerate($this->deal, $documentType);
    }

    // ----- תשלומים (PAYMENT) -----

    /**
     * FR-8.19/FR-4.30-FR-4.34: the only place this screen records a
     * payment — Deal::recordPayment() enforces the version-guarded
     * optimistic lock and the paid/partial status rules server-side.
     */
    public function editPayment(int $paymentId): void
    {
        $payment = $this->deal->payments()->findOrFail($paymentId);

        $this->paymentError = null;
        $this->resetErrorBag();
        $this->editingPaymentId = $payment->id;
        $this->editPaymentAmount = (string) (float) $payment->amount;
        $this->editPaymentDate = (string) $payment->payment_date?->format('Y-m-d');
        $this->editCheckNumber = (string) $payment->check_number;
        $this->editCheckDueDate = (string) $payment->check_due_date?->format('Y-m-d');
        $this->editCheckBank = (string) $payment->check_bank_number;
        $this->editCheckBranch = (string) $payment->check_branch_number;
        $this->editCheckAccount = (string) $payment->check_account_number;
    }

    public function cancelPaymentEdit(): void
    {
        $this->reset(['editingPaymentId', 'editPaymentAmount', 'editPaymentDate', 'editCheckNumber', 'editCheckDueDate', 'editCheckBank', 'editCheckBranch', 'editCheckAccount']);
    }

    public function updatePayment(ActivityLogger $activityLogger): void
    {
        $this->paymentError = null;

        $data = $this->validate([
            'editPaymentAmount' => ['required', 'numeric', 'gt:0', \App\Support\Money::maxRule()],
            'editPaymentDate' => ['required', 'date'],
            'editCheckNumber' => ['nullable', 'string', 'max:255'],
            'editCheckDueDate' => ['nullable', 'date'],
            'editCheckBank' => ['nullable', 'string', 'max:10'],
            'editCheckBranch' => ['nullable', 'string', 'max:10'],
            'editCheckAccount' => ['nullable', 'string', 'max:30'],
        ], [], ['editPaymentAmount' => 'סכום', 'editPaymentDate' => 'תאריך', 'editCheckDueDate' => 'תאריך פירעון']);

        $payment = $this->deal->payments()->findOrFail($this->editingPaymentId);

        try {
            $this->deal->updatePayment($this->loadedVersion, $payment, [
                'amount' => (float) $data['editPaymentAmount'],
                'payment_date' => $data['editPaymentDate'],
                'check_number' => $data['editCheckNumber'] ?: null,
                'check_due_date' => $data['editCheckDueDate'] ?: null,
                'check_bank_number' => $data['editCheckBank'] ?: null,
                'check_branch_number' => $data['editCheckBranch'] ?: null,
                'check_account_number' => $data['editCheckAccount'] ?: null,
            ]);
        } catch (\RuntimeException $e) {
            $this->paymentError = $e->getMessage();

            return;
        }

        $activityLogger->log('payment.updated', "עודכן תשלום #{$payment->id} בעסקה #{$this->deal->id} (₪{$data['editPaymentAmount']})", [
            'deal_id' => $this->deal->id, 'customer_id' => $this->deal->customer_id,
            'metadata' => ['payment_id' => $payment->id, 'amount' => $data['editPaymentAmount']],
        ]);

        $this->cancelPaymentEdit();
        $this->deal->refresh()->load('status');
        $this->syncFields();
        unset($this->payments);
        $this->notifySuccess('התשלום עודכן.');
    }

    public function deletePayment(int $paymentId, ActivityLogger $activityLogger): void
    {
        $this->paymentError = null;
        $payment = $this->deal->payments()->findOrFail($paymentId);

        try {
            $this->deal->deletePayment($this->loadedVersion, $payment);
        } catch (\RuntimeException $e) {
            $this->paymentError = $e->getMessage();

            return;
        }

        $activityLogger->log('payment.deleted', "נמחק תשלום #{$payment->id} בסך ₪".number_format((float) $payment->amount, 0)." בעסקה #{$this->deal->id} (מחיקה לוגית)", [
            'deal_id' => $this->deal->id, 'customer_id' => $this->deal->customer_id,
            'metadata' => ['payment_id' => $payment->id, 'amount' => (float) $payment->amount],
        ]);

        $this->cancelPaymentEdit();
        $this->deal->refresh()->load('status');
        $this->syncFields();
        unset($this->payments);
        $this->notifySuccess('התשלום נמחק.');
    }

    public function deleteDocument(int $documentId, ActivityLogger $activityLogger): void
    {
        $this->documentError = null;
        $document = $this->deal->documents()->findOrFail($documentId);
        $label = \App\Models\Document::TYPE_LABELS[$document->document_type] ?? $document->document_type;

        try {
            $document->deleteDraft();
        } catch (\RuntimeException $e) {
            $this->documentError = $e->getMessage();

            return;
        }

        $activityLogger->log('document.deleted', "נמחקה טיוטת {$label} בעסקה #{$this->deal->id}", [
            'deal_id' => $this->deal->id, 'customer_id' => $this->deal->customer_id,
            'metadata' => ['document_id' => $documentId, 'document_type' => $document->document_type],
        ]);

        unset($this->documents);
        $this->notifySuccess("טיוטת ה{$label} נמחקה.");
    }

    // ===== מסמך שנעשה מחוץ למערכת (Document::recordExternal(), 2026-11-25) =====
    public string $externalType = 'contract';
    public string $externalState = 'signed';
    public string $externalDate = '';
    public string $externalNumber = '';

    public function recordExternalDocument(ActivityLogger $activityLogger): void
    {
        $this->documentError = null;

        $data = $this->validate([
            'externalType' => ['required', \Illuminate\Validation\Rule::in(Document::EXTERNAL_TYPES)],
            'externalState' => ['required', \Illuminate\Validation\Rule::in(array_keys(Document::externalStates($this->externalType)))],
            'externalDate' => ['required', 'date', 'before_or_equal:today'],
            'externalNumber' => ['nullable', 'string', 'max:50'],
        ], [
            'externalState.in' => 'חשבונית נרשמת כ"הופקה ונשלחה" בלבד.',
            'externalDate.before_or_equal' => 'תאריך המסמך לא יכול להיות עתידי.',
        ], ['externalType' => 'סוג המסמך', 'externalState' => 'מצב', 'externalDate' => 'תאריך', 'externalNumber' => 'מספר']);

        try {
            Document::recordExternal($this->deal, $data['externalType'], $data['externalState'], \Carbon\Carbon::parse($data['externalDate']), $data['externalNumber'] ?: null, $activityLogger);
        } catch (\RuntimeException $e) {
            $this->documentError = $e->getMessage();
            $this->dispatch('close-modals');

            return;
        }

        $this->deal->refresh();
        $this->loadedVersion = (int) $this->deal->version;
        $this->selectedStatusId = (string) $this->deal->status_id;
        $this->reset(['externalType', 'externalState', 'externalDate', 'externalNumber']);
        unset($this->documents);
        $this->dispatch('close-modals');
        $this->notifySuccess('המסמך נרשם.');
    }

    /** The invoice can only be "sent" — switching to it resets the state picker. */
    public function updatedExternalType(): void
    {
        if (! array_key_exists($this->externalState, Document::externalStates($this->externalType))) {
            $this->externalState = 'sent';
        }
    }

    public function deleteExternalDocument(int $documentId, ActivityLogger $activityLogger): void
    {
        $this->documentError = null;

        try {
            $this->deal->documents()->findOrFail($documentId)->deleteExternal($activityLogger);
        } catch (\RuntimeException $e) {
            $this->documentError = $e->getMessage();

            return;
        }

        $this->deal->refresh();
        $this->loadedVersion = (int) $this->deal->version;
        $this->selectedStatusId = (string) $this->deal->status_id;
        unset($this->documents);
        $this->notifySuccess('המסמך נמחק.');
    }

    // ===== תשלום וקבלה שנעשו מחוץ למערכת (Receipt::recordExternalPayment(), 2026-11-25) =====
    public string $extPayMethodId = '';
    public string $extPayAmount = '';
    public string $extPayDate = '';
    public string $extCheckNumber = '';
    public string $extReceiptDate = '';
    public string $extReceiptNumber = '';

    public function recordExternalPayment(ActivityLogger $activityLogger, bool $overpaymentConfirmed = false): void
    {
        $this->paymentError = null;

        $data = $this->validate([
            'extPayMethodId' => ['required', 'integer', \Illuminate\Validation\Rule::exists('payment_methods', 'id')],
            'extPayAmount' => ['required', 'numeric', 'gt:0', \App\Support\Money::maxRule()],
            'extPayDate' => ['required', 'date', 'before_or_equal:today'],
            'extCheckNumber' => ['nullable', 'string', 'max:50'],
            'extReceiptDate' => ['nullable', 'date', 'before_or_equal:today'],
            'extReceiptNumber' => ['nullable', 'string', 'max:50'],
        ], [
            'extPayDate.before_or_equal' => 'התאריך לא יכול להיות עתידי.',
            'extReceiptDate.before_or_equal' => 'התאריך לא יכול להיות עתידי.',
        ], ['extPayMethodId' => 'אמצעי תשלום', 'extPayAmount' => 'סכום', 'extPayDate' => 'תאריך התשלום', 'extCheckNumber' => "מס' צ'ק", 'extReceiptDate' => 'תאריך הקבלה', 'extReceiptNumber' => 'מספר קבלה']);

        if ($this->askToConfirmOverpayment((float) $data['extPayAmount'], 'recordExternalPayment', $overpaymentConfirmed)) {
            return;
        }

        try {
            Receipt::recordExternalPayment(
                $this->deal, $this->loadedVersion, (int) $data['extPayMethodId'], (float) $data['extPayAmount'],
                \Carbon\Carbon::parse($data['extPayDate']), \Carbon\Carbon::parse($data['extReceiptDate'] ?: $data['extPayDate']),
                $data['extReceiptNumber'] ?: null, $data['extCheckNumber'] ?: null, $activityLogger,
            );
        } catch (\RuntimeException $e) {
            $this->paymentError = $e->getMessage();
            $this->dispatch('close-modals');

            return;
        }

        $this->reset(['extPayMethodId', 'extPayAmount', 'extPayDate', 'extCheckNumber', 'extReceiptDate', 'extReceiptNumber']);
        $this->afterExternalReceiptChange('התשלום והקבלה נרשמו.');
    }

    /** A payment already recorded here whose receipt was issued outside the system. */
    public function recordExternalReceiptFor(int $paymentId, ActivityLogger $activityLogger): void
    {
        $this->paymentError = null;

        $data = $this->validate([
            'extReceiptDate' => ['required', 'date', 'before_or_equal:today'],
            'extReceiptNumber' => ['nullable', 'string', 'max:50'],
        ], ['extReceiptDate.before_or_equal' => 'התאריך לא יכול להיות עתידי.'], ['extReceiptDate' => 'תאריך הקבלה', 'extReceiptNumber' => 'מספר קבלה']);

        try {
            Receipt::recordExternalFor($this->deal, $this->deal->payments()->findOrFail($paymentId), \Carbon\Carbon::parse($data['extReceiptDate']), $data['extReceiptNumber'] ?: null, $activityLogger);
        } catch (\RuntimeException $e) {
            $this->paymentError = $e->getMessage();
            $this->dispatch('close-modals');

            return;
        }

        $this->reset(['extReceiptDate', 'extReceiptNumber']);
        $this->afterExternalReceiptChange('הקבלה נרשמה.');
    }

    public function deleteExternalReceipt(int $receiptId, ActivityLogger $activityLogger): void
    {
        $this->paymentError = null;

        $receipt = Receipt::whereHas('payment', fn ($q) => $q->where('deal_id', $this->deal->id))->findOrFail($receiptId);

        try {
            $receipt->deleteExternal($activityLogger);
        } catch (\RuntimeException $e) {
            $this->paymentError = $e->getMessage();

            return;
        }

        $this->afterExternalReceiptChange('הרישום נמחק.');
    }

    private function afterExternalReceiptChange(string $message): void
    {
        $this->deal->refresh()->load('status');
        $this->syncFields();
        unset($this->payments, $this->beforePaymentReceipt);
        $this->dispatch('close-modals');
        $this->notifySuccess($message);
    }

    public function recordPayment(ActivityLogger $activityLogger, ExternalOperationRunner $runner, SummitClient $summit, bool $overpaymentConfirmed = false): void
    {
        $this->paymentError = null;

        $data = $this->validate([
            'paymentAmount' => ['required', 'numeric', 'gt:0', \App\Support\Money::maxRule()],
            'paymentDate' => ['nullable', 'date'],
        ], [], ['paymentAmount' => 'סכום שהתקבל']);

        if ($this->askToConfirmOverpayment((float) $data['paymentAmount'], 'recordPayment', $overpaymentConfirmed)) {
            return;
        }

        try {
            $payment = $this->deal->recordPayment(
                $this->loadedVersion,
                (float) $data['paymentAmount'],
                $data['paymentDate'] ?: null,
                (int) $this->payMethodId ?: null,
            );
        } catch (\RuntimeException $e) {
            $this->paymentError = $e->getMessage();

            return;
        }

        $activityLogger->log('payment.recorded', "נרשם תשלום בסך ₪{$data['paymentAmount']} עבור עסקה #{$this->deal->id}", [
            'deal_id' => $this->deal->id,
            'customer_id' => $this->deal->customer_id,
            'metadata' => ['amount' => $data['paymentAmount'], 'payment_id' => $payment->id],
        ]);

        $this->reset(['paymentAmount', 'paymentDate']);
        $this->deal->load('status');
        $this->syncFields();
        unset($this->payments);

        // A check's receipt waits for it to clear (FR-4.28) — markCheckCleared().
        if ($payment->isCheck()) {
            $this->notifySuccess("הצ'ק נרשם (₪{$data['paymentAmount']}). העסקה תסומן כשולמה כשהצ'ק ייפרע ותופק קבלה.");

            return;
        }

        $this->notifyPaymentWithReceipt($payment, "התשלום נרשם (₪{$data['paymentAmount']})", $runner, $summit);
    }

    // ----- צ'קים -----

    public function addCheckRow(): void
    {
        // A new row continues the last one: next number, a month later, same
        // amount — and the same bank/branch/account (same checkbook).
        $last = end($this->checkRows) ?: null;
        $this->checkRows[] = [
            'number' => $last && ctype_digit((string) $last['number']) ? (string) ((int) $last['number'] + 1) : '',
            'due_date' => $last && $last['due_date'] ? \Illuminate\Support\Carbon::parse($last['due_date'])->addMonthNoOverflow()->toDateString() : now()->toDateString(),
            'amount' => $last['amount'] ?? '',
            'bank' => $last['bank'] ?? '',
            'branch' => $last['branch'] ?? '',
            'account' => $last['account'] ?? '',
        ];
    }

    public function removeCheckRow(int $index): void
    {
        unset($this->checkRows[$index]);
        $this->checkRows = array_values($this->checkRows);

        if ($this->checkRows === []) {
            $this->addCheckRow();
        }
    }

    /** Records every check row as a check payment of its own; each one's receipt follows when it clears. */
    public function recordChecks(ActivityLogger $activityLogger, bool $overpaymentConfirmed = false): void
    {
        $this->paymentError = null;

        $this->validate([
            'checkRows' => ['required', 'array', 'min:1'],
            'checkRows.*.number' => ['required', 'string', 'max:50'],
            'checkRows.*.due_date' => ['required', 'date'],
            'checkRows.*.amount' => ['required', 'numeric', 'gt:0', \App\Support\Money::maxRule()],
            'checkRows.*.bank' => ['nullable', 'integer', 'between:1,999'],
            'checkRows.*.branch' => ['nullable', 'digits_between:1,5'],
            'checkRows.*.account' => ['nullable', 'regex:/^[0-9-]{2,20}$/'],
        ], [], [
            'checkRows.*.number' => "מס' צ'ק", 'checkRows.*.due_date' => 'תאריך פירעון', 'checkRows.*.amount' => 'סכום',
            'checkRows.*.bank' => 'בנק', 'checkRows.*.branch' => 'סניף', 'checkRows.*.account' => 'מס\' חשבון',
        ]);

        if ($this->askToConfirmOverpayment((float) array_sum(array_column($this->checkRows, 'amount')), 'recordChecks', $overpaymentConfirmed)) {
            return;
        }

        try {
            $payments = $this->deal->recordChecks($this->loadedVersion, $this->checkRows, (int) $this->payMethodId ?: null);
        } catch (\RuntimeException $e) {
            $this->paymentError = $e->getMessage();

            return;
        }

        $total = array_sum(array_map(fn (Payment $p) => (float) $p->amount, $payments));

        $activityLogger->log('payment.recorded', 'נרשמו '.count($payments)." צ'קים בסך ₪".number_format($total, 2)." עבור עסקה #{$this->deal->id}", [
            'deal_id' => $this->deal->id,
            'customer_id' => $this->deal->customer_id,
            'metadata' => ['amount' => $total, 'payment_ids' => array_map(fn (Payment $p) => $p->id, $payments)],
        ]);

        $this->checkRows = [];
        $this->addCheckRow();
        $this->deal->refresh()->load('status');
        $this->syncFields();
        unset($this->payments);

        $this->notifySuccess(count($payments)." צ'קים נרשמו (₪".number_format($total, 0).'). ביום הפירעון של כל צ\'ק תופיע תזכורת להפקת קבלה.');
    }

    /**
     * Pops up (sticky, via Notifies) whenever the deal risks a double or an
     * over-payment (Deal::paymentRisk()) — after recording any payment,
     * sending a link, registering a standing order, or just opening the deal.
     * A changed risk (other amounts) pops up again.
     */
    public ?string $paymentRiskWarning = null;

    public function rendering(): void
    {
        unset($this->paymentRisk);
        $risk = $this->paymentRisk;

        $this->paymentRiskWarning = $risk
            ? 'חשש לתשלום כפול או ביתר: שולם ועוד צפוי להתקבל ₪'.number_format($risk['committed'], 0).' — יותר מסכום העסקה (₪'.number_format($risk['due'], 0).'). בתיבת התשלומים אפשר לבטל את מה שמיותר.'
            : null;
    }

    /** @see Deal::paymentRisk() */
    #[Computed]
    public function paymentRisk(): ?array
    {
        return $this->deal->fresh()->paymentRisk();
    }

    /** Double payment: withdraws one pending payment link. */
    public function cancelPaymentLink(int $linkId, ActivityLogger $activityLogger): void
    {
        $this->paymentError = null;
        $link = $this->deal->paymentLinks()->findOrFail($linkId);

        try {
            $link->cancel();
        } catch (\RuntimeException $e) {
            $this->paymentError = $e->getMessage();

            return;
        }

        $activityLogger->log('payment_link.cancelled', 'בוטל קישור לתשלום בסך ₪'.number_format((float) $link->amount, 0)." בעסקה #{$this->deal->id}", [
            'deal_id' => $this->deal->id, 'customer_id' => $this->deal->customer_id, 'metadata' => ['payment_link_id' => $link->id],
        ]);

        unset($this->paymentLinks);
        $this->notifySuccess('הקישור לתשלום בוטל. אם הלקוחה כבר פתחה את דף התשלום, כדאי לעדכן אותה שאין לשלם בו.');
    }

    /** Double payment: removes one check not yet cleared (logically, as any mistaken payment). */
    public function cancelCheck(int $paymentId, ActivityLogger $activityLogger): void
    {
        $this->paymentError = null;
        $payment = $this->deal->payments()->findOrFail($paymentId);

        try {
            $this->deal->deletePayment($this->deal->fresh()->version, $payment);
        } catch (\RuntimeException $e) {
            $this->paymentError = $e->getMessage();

            return;
        }

        $activityLogger->log('payment.deleted', "בוטל צ'ק #{$payment->check_number} בסך ₪".number_format((float) $payment->amount, 0)." בעסקה #{$this->deal->id}", [
            'deal_id' => $this->deal->id, 'customer_id' => $this->deal->customer_id,
            'metadata' => ['payment_id' => $payment->id, 'amount' => (float) $payment->amount],
        ]);

        $this->deal->refresh()->load('status');
        $this->syncFields();
        unset($this->payments);
        $this->notifySuccess("הצ'ק בוטל.");
    }

    /** Double payment: the user stopped the standing order in SUMIT (no API for it) and records that here. */
    public function markStandingOrderStopped(ActivityLogger $activityLogger): void
    {
        $this->deal->markStandingOrderStopped();

        $activityLogger->log('deal.standing_order_stopped', "הוראת הקבע של עסקה #{$this->deal->id} סומנה כמופסקת ב-SUMIT", [
            'deal_id' => $this->deal->id, 'customer_id' => $this->deal->customer_id,
        ]);

        $this->notifySuccess('הוראת הקבע סומנה כמופסקת.');
    }

    /**
     * Issues the receipt for a payment just recorded/cleared and tells the
     * user how it went. The payment stands either way; a receipt that
     * couldn't be issued stays available from the payments table.
     */
    /**
     * More than the balance owed opens the app's confirm dialog instead of
     * recording, and only its "אישור" calls $method again, confirmed. True
     * when the action must stop here and wait for that answer.
     */
    private function askToConfirmOverpayment(float $amount, string $method, bool $confirmed): bool
    {
        $warning = $confirmed ? null : $this->deal->fresh()->overpaymentWarning($amount);

        if ($warning === null) {
            return false;
        }

        $this->js('confirmDialog('.json_encode($warning, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP).").then((ok) => ok && \$wire.{$method}(true))");

        return true;
    }

    private function notifyPaymentWithReceipt(Payment $payment, string $done, ExternalOperationRunner $runner, SummitClient $summit): void
    {
        if ($this->beforePaymentReceipt) {
            $this->notifySuccess("{$done} — מכוסה בקבלה שהופקה לפני התשלום.");

            return;
        }

        if (! $this->deal->issuedInvoice()) {
            $this->notifySuccess("{$done}. אחרי הפקת החשבונית יש להפיק את הקבלה מטבלת התשלומים (\"הפקת קבלה\").");

            return;
        }

        // An invoice from outside the system: the receipt asks which entity first.
        if ($this->askReceiptEntity($payment->id, $summit)) {
            $this->notifySuccess("{$done}.");

            return;
        }

        try {
            Receipt::issueFor($this->deal->refresh(), $payment, $runner, $summit);
        } catch (\RuntimeException $e) {
            $this->paymentError = "{$done}, אך הקבלה לא הופקה: {$e->getMessage()}";

            return;
        } finally {
            unset($this->payments);
        }

        $this->notifySuccess($summit->isActive() ? "{$done} והקבלה נשלחה ללקוחה." : "{$done} והקבלה נרשמה במערכת (SUMIT מושבת).");
    }

    /** The payments box's type choice — only for the payment being taken; the deal's planned method is untouched. */
    public function selectPaymentMethod(int $methodId): void
    {
        $this->paymentError = null;
        $this->payMethodId = (string) $this->activePaymentMethods->firstWhere('id', $methodId)?->id;
        $this->resetLinkForm();
        $this->resetErrorBag();
    }

    /**
     * Build-plan 12: charges via Summit first, then records the payment —
     * see Deal::chargeCardViaSummit()'s docblock for why this is the one
     * payment path where the external call happens before the local record.
     */
    public function chargeCard(ActivityLogger $activityLogger, ExternalOperationRunner $runner, SummitClient $summit, bool $overpaymentConfirmed = false): void
    {
        $this->paymentError = null;

        $data = $this->validate([
            'paymentAmount' => ['required', 'numeric', 'gt:0', \App\Support\Money::maxRule()],
        ], [], ['paymentAmount' => 'סכום לסליקה']);

        if ($this->askToConfirmOverpayment((float) $data['paymentAmount'], 'chargeCard', $overpaymentConfirmed)) {
            return;
        }

        try {
            $payment = $this->deal->chargeCardViaSummit($this->loadedVersion, (float) $data['paymentAmount'], $runner, $summit);
        } catch (\RuntimeException $e) {
            $this->paymentError = $e->getMessage();

            return;
        }

        $activityLogger->log('payment.recorded', "נסלק אשראי ונרשם תשלום בסך ₪{$data['paymentAmount']} עבור עסקה #{$this->deal->id}", [
            'deal_id' => $this->deal->id,
            'customer_id' => $this->deal->customer_id,
            'metadata' => ['amount' => $data['paymentAmount'], 'payment_id' => $payment->id],
        ]);

        $this->reset(['paymentAmount', 'paymentDate']);
        $this->deal->load('status');
        $this->syncFields();
        unset($this->payments);

        // The receipt follows the charge right away (SUMIT emails it to the
        // customer). If it fails the payment stays — it can be issued again
        // from the payments table.
        try {
            Receipt::issueFor($this->deal->refresh(), $payment, $runner, $summit);
        } catch (\RuntimeException $e) {
            $this->paymentError = "הסליקה הושלמה והתשלום נרשם (₪{$data['paymentAmount']}), אך הקבלה לא הופקה: {$e->getMessage()}";

            return;
        }

        $this->notifySuccess("הסליקה הושלמה, התשלום נרשם והקבלה נשלחה ללקוחה (₪{$data['paymentAmount']}).");
    }

    /**
     * Opens a SUMIT payment page (PaymentLink::createFor()) and emails it.
     * If only the email fails the link still exists — it's listed with a
     * copy button, so it can be sent by hand.
     */
    public function sendPaymentLink(ExternalOperationRunner $runner, SummitClient $summit, SmoveClient $smove, bool $overpaymentConfirmed = false): void
    {
        $this->paymentError = null;

        $this->cleanEmails('linkEmail');

        $data = $this->validate([
            'linkAmount' => ['required', 'numeric', 'gt:0', \App\Support\Money::maxRule()],
            'linkEmail' => ['required', 'email'],
        ], [], ['linkAmount' => 'סכום לתשלום', 'linkEmail' => 'דוא"ל הנמענת']);

        $purpose = $this->payType() === 'recurring' ? PaymentLink::PURPOSE_STANDING_ORDER : PaymentLink::PURPOSE_PAYMENT;

        // A standing-order link pays only its first month; the rest is the plan's, warned about on registration.
        if ($purpose === PaymentLink::PURPOSE_PAYMENT && $this->askToConfirmOverpayment((float) $data['linkAmount'], 'sendPaymentLink', $overpaymentConfirmed)) {
            return;
        }

        try {
            $link = PaymentLink::createFor($this->deal, (float) $data['linkAmount'], $runner, $summit, $purpose);
        } catch (\RuntimeException $e) {
            $this->paymentError = $e->getMessage();

            return;
        }

        unset($this->paymentLinks);
        $this->deal->refresh();

        try {
            $link->send($data['linkEmail'], $this->recipientName($data['linkEmail']), $runner, $smove);
        } catch (\RuntimeException $e) {
            $this->paymentError = 'דף התשלום נוצר, אך '.$e->getMessage();

            return;
        }

        $this->notifySuccess("הקישור לתשלום (₪{$data['linkAmount']}) נשלח אל {$data['linkEmail']}.");
    }

    /** The payment-link email exactly as it would go out — the link itself is only created on send. */
    public function previewPaymentLinkEmail(): void
    {
        $this->cleanEmails('linkEmail');

        $data = $this->validate([
            'linkAmount' => ['required', 'numeric', 'gt:0', \App\Support\Money::maxRule()],
            'linkEmail' => ['required', 'email'],
        ], [], ['linkAmount' => 'סכום לתשלום', 'linkEmail' => 'דוא"ל הנמענת']);

        $this->showEmailPreview(
            PaymentLink::emailMessage($this->deal, (float) $data['linkAmount'], $this->payType() === 'recurring', now()->addHours(PaymentLink::EXPIRATION_HOURS), $this->recipientName($data['linkEmail']), '#'),
            $data['linkEmail'],
            'בתצוגה ובמייל הבדיקה כפתור התשלום אינו פעיל — דף התשלום נוצר ב-SUMIT רק בשליחה עצמה.',
        );
    }

    public function resendPaymentLink(int $linkId, ExternalOperationRunner $runner, SmoveClient $smove): void
    {
        $this->paymentError = null;

        $link = $this->deal->paymentLinks()->findOrFail($linkId);

        if ($link->isPaid() || $link->isExpired() || $link->isCancelled()) {
            $this->paymentError = 'הקישור כבר '.($link->isPaid() ? 'שולם' : ($link->isCancelled() ? 'בוטל' : 'פג תוקפו')).' — אין לשלוח אותו שוב.';

            return;
        }

        $email = $link->sent_to_email ?: $this->linkEmail;

        try {
            $link->send($email, $this->recipientName($email), $runner, $smove);
        } catch (\RuntimeException $e) {
            $this->paymentError = $e->getMessage();

            return;
        }

        unset($this->paymentLinks);
        $this->notifySuccess("הקישור נשלח שוב אל {$email}.");
    }

    private function recipientName(string $email): string
    {
        return $this->linkRecipients->firstWhere('email', $email)?->name ?? ($this->deal->customer->school?->name ?? $email);
    }

    /** A standing order's months at the monthly amount typed in (the payments box's preview). */
    #[Computed]
    public function standingOrderPlan(): array
    {
        return $this->deal->standingOrderPlan(is_numeric($this->linkAmount) && (float) $this->linkAmount > 0 ? (float) $this->linkAmount : null);
    }

    #[Computed]
    public function activePaymentMethods()
    {
        return PaymentMethod::where('is_active', true)
            ->orderByRaw("CASE type WHEN 'card' THEN 1 WHEN 'recurring' THEN 2 WHEN 'bank_transfer' THEN 3 WHEN 'check' THEN 4 ELSE 5 END")
            ->orderBy('name')
            ->get();
    }

    /** Was subscribed and isn't now — highlighted as eligible for a discount. */
    #[Computed]
    public function isFormerSubscriber(): bool
    {
        return $this->deal->customer->isFormerSubscriber();
    }

    /** The deal's contacts with an email — who a payment link can go to. */
    #[Computed]
    public function linkRecipients()
    {
        return $this->deal->customer->contacts()->forDeal($this->deal)->whereNotNull('email')->where('email', '!=', '')->orderByDesc('is_accounting_contact')->orderByDesc('is_primary')->get();
    }

    #[Computed]
    public function paymentLinks()
    {
        return $this->deal->paymentLinks()->get();
    }

    /** Build-plan 12 — Deal::registerStandingOrderWithSummit(). */
    public function registerStandingOrder(ExternalOperationRunner $runner, SummitClient $summit): void
    {
        $this->paymentError = null;

        try {
            $firstPayment = $this->deal->registerStandingOrderWithSummit($runner, $summit, is_numeric($this->linkAmount) ? (float) $this->linkAmount : null);
        } catch (\RuntimeException $e) {
            $this->paymentError = $e->getMessage();

            return;
        }

        $this->deal->refresh()->load('status');
        $this->syncFields();
        unset($this->payments);

        $this->notifySuccess($firstPayment
            ? "הוראת הקבע נרשמה ב-SUMIT, והתשלום הראשון (₪{$firstPayment->amount}) נגבה ונרשם. הקבלה נשלחה ללקוחה."
            : 'הוראת הקבע נרשמה ב-SUMIT.');
    }

    /** FR-4.28: a separate explicit action from "received" — never inferred. */
    public function markCheckCleared(int $paymentId, ActivityLogger $activityLogger, ExternalOperationRunner $runner, SummitClient $summit): void
    {
        $this->paymentError = null;

        $payment = $this->deal->payments()->findOrFail($paymentId);

        try {
            $payment->markCleared();
        } catch (\RuntimeException $e) {
            $this->paymentError = $e->getMessage();

            return;
        }

        $activityLogger->log('payment.check_cleared', "צ'ק בסך ₪{$payment->amount} נפרע עבור עסקה #{$this->deal->id}", [
            'deal_id' => $this->deal->id, 'customer_id' => $this->deal->customer_id, 'metadata' => ['payment_id' => $payment->id],
        ]);

        unset($this->payments);

        $this->notifyPaymentWithReceipt($payment->fresh(), "הצ'ק סומן כנפרע", $runner, $summit);
        $this->deal->refresh()->load('status');
        $this->syncFields();
    }

    /**
     * FR-4.5/FR-4.23-FR-4.29: $paymentId null issues "קבלה לפני תשלום"
     * (FR-4.24/FR-4.25) — Receipt::issueFor() is the only place a receipt is
     * ever created and re-checks every gate server-side.
     */
    public function issueReceipt(?int $paymentId, ActivityLogger $activityLogger, ExternalOperationRunner $runner, SummitClient $summit): void
    {
        $this->paymentError = null;

        if ($this->askReceiptEntity($paymentId, $summit)) {
            return;
        }

        $this->issueReceiptFrom($paymentId, null, $activityLogger, $runner, $summit);
    }

    /** The entity window's button — issues the waiting receipt from the chosen (or only fitting) entity. */
    public function confirmReceiptEntity(ActivityLogger $activityLogger, ExternalOperationRunner $runner, SummitClient $summit): void
    {
        $this->paymentError = null;

        if (! $this->receiptEntityPending) {
            return;
        }

        $paymentId = $this->receiptEntityPaymentId;
        $entityId = (int) $this->receiptEntityId ?: null;
        $this->reset(['receiptEntityPaymentId', 'receiptEntityPending', 'receiptEntityId']);
        $this->dispatch('close-modals');

        $this->issueReceiptFrom($paymentId, $entityId, $activityLogger, $runner, $summit);
    }

    /**
     * Receipt::entityChoicesFor() asks: opens the entity window for this
     * receipt (preselected when only one entity fits) and returns true. No
     * fitting entity at all → false, and issueFor() reports why.
     */
    private function askReceiptEntity(?int $paymentId, SummitClient $summit): bool
    {
        $choices = Receipt::entityChoicesFor($this->deal->refresh(), $summit);

        if (! $choices?->count()) {
            return false;
        }

        $this->receiptEntityPaymentId = $paymentId;
        $this->receiptEntityPending = true;
        $this->receiptEntityId = $choices->count() === 1 ? (string) $choices->first()->id : '';
        $this->dispatch('open-modal', name: 'receipt-entity');

        return true;
    }

    #[Computed]
    public function receiptEntityChoices()
    {
        return Receipt::entityChoicesFor($this->deal, app(SummitClient::class)) ?? collect();
    }

    private function issueReceiptFrom(?int $paymentId, ?int $entityId, ActivityLogger $activityLogger, ExternalOperationRunner $runner, SummitClient $summit): void
    {
        $payment = $paymentId ? $this->deal->payments()->findOrFail($paymentId) : null;

        try {
            $receipt = Receipt::issueFor($this->deal->refresh(), $payment, $runner, $summit, $entityId);
        } catch (\RuntimeException $e) {
            $this->paymentError = $e->getMessage();
            unset($this->payments);

            return;
        }

        $activityLogger->log('receipt.issued', $receipt->issued_before_payment
            ? "הופקה קבלה לפני תשלום עבור עסקה #{$this->deal->id}"
            : "הופקה קבלה עבור תשלום בעסקה #{$this->deal->id}", [
            'deal_id' => $this->deal->id, 'customer_id' => $this->deal->customer_id, 'metadata' => ['receipt_id' => $receipt->id, 'payment_id' => $payment?->id],
        ]);

        unset($this->payments, $this->beforePaymentReceipt);
        $this->deal->refresh()->load('status');
        $this->syncFields();

        if (! $summit->isActive()) {
            $this->notifyInfo('הקבלה נרשמה במערכת בלבד — החיבור ל-SUMIT מושבת.');

            return;
        }

        $this->notifySuccess('הקבלה הופקה בהצלחה.');
    }

    #[Computed]
    public function payments()
    {
        return $this->deal->payments()->with(['paymentMethod', 'status', 'receipt'])->orderByDesc('id')->get();
    }

    /** FR-4.25: the deal's receipt before payment, if one was issued — it covers the whole invoice. */
    #[Computed]
    public function beforePaymentReceipt(): ?Receipt
    {
        return Receipt::whereHas('document', fn ($q) => $q->where('deal_id', $this->deal->id))
            ->where('issued_before_payment', true)
            ->first();
    }

    /** A returning customer's quote whose order form + contract wait for approval of the customer card's data. */
    #[Computed]
    public function quoteAwaitingDataApproval(): ?Document
    {
        return Document::awaitingDataApprovalFor($this->deal);
    }

    public function approveCustomerDataAndSend(ActivityLogger $activityLogger): void
    {
        $quote = $this->quoteAwaitingDataApproval;

        if (! $quote) {
            return;
        }

        $quote->approveDataAndSendFollowUp($activityLogger);
        unset($this->quoteAwaitingDataApproval, $this->documents);

        $error = $quote->fresh()->lead_offer['follow_up_error'] ?? null;
        if ($error) {
            $this->documentError = 'טופס ההזמנה והחוזה לא נשלחו: '.$error;
        } else {
            $this->notifySuccess('טופס ההזמנה והחוזה נשלחו במייל אחד.');
        }
    }

    #[Computed]
    public function totalPaid(): float
    {
        return $this->deal->totalPaid();
    }

    #[Computed]
    public function outstandingBalance(): float
    {
        return $this->deal->outstandingBalance();
    }
};
?>

<div>
    <div class="topbar">
        <div>
            <span class="badge {{ \App\Models\Deal::badgeClassForStatusName($deal->status?->name) }}" style="margin-bottom:8px; display:inline-flex">{{ $deal->status?->name }}</span>
            <h1>{{ $deal->itemsLabel() }}</h1>
            <p style="color:var(--color-text-secondary); margin:0">
                לקוחה: {{ $deal->customer->school?->name ?? '—' }}
                @if ($deal->customer->hasActiveSubscription())
                    <span class="badge badge-primary" style="margin-inline-start:4px">מנויה פעילה</span>
                @endif
                ·
                נפתחה <span class="ltr-num">{{ $deal->purchased_at->format('d/m/Y') }}</span>
            </p>
        </div>
        <div style="display:flex; gap:var(--sp-sm)">
            <a href="{{ route('customer-detail', $deal->customer) }}" class="btn btn-ghost">חזרה לכרטיס הלקוחה</a>
        </div>
    </div>

    @if ($heldQuote = $this->quoteAwaitingDataApproval)
        <div class="card check-reminder" role="status" style="margin-bottom:var(--sp-lg)">
            <h3>טופס ההזמנה והחוזה ממתינים לאישור</h3>
            <p style="margin:0 0 var(--sp-sm)">הצעת המחיר אושרה, והליד הוסיף לכרטיס הלקוחה נתונים שלא היו בו:</p>
            <ul style="margin:0 0 var(--sp-md); padding-inline-start:20px">
                @foreach ($heldQuote->lead_offer['new_customer_data'] ?? [] as $line)
                    <li>{{ $line }}</li>
                @endforeach
            </ul>
            <div style="display:flex; gap:6px; flex-wrap:wrap">
                <button type="button" class="btn btn-primary btn-sm" wire:click="approveCustomerDataAndSend" wire:loading.attr="disabled" wire:confirm="לשלוח את טופס ההזמנה והחוזה לפי הנתונים שבכרטיס הלקוחה?">אישור הנתונים ושליחת טופס הזמנה וחוזה</button>
                <a href="{{ route('customer-detail', $deal->customer) }}" class="btn btn-ghost btn-sm">בדיקה בכרטיס הלקוחה</a>
            </div>
        </div>
    @endif


    {{-- A cancelled subscription deal: what was decided in the cancellation window (⚡customer-detail.blade.php). --}}
    @if ($deal->status?->name === Deal::CANCELLED_STATUS_NAME && ($cancelled = $deal->subscription)?->cancelled_at)
        <div class="card" style="margin-bottom:var(--sp-lg); border-color:var(--color-error)">
            <h3>פרטי ביטול המנוי</h3>
            <div class="info-grid">
                <div class="item"><div class="k">תאריך ביטול</div><div class="v ltr-num">{{ $cancelled->cancelled_at->format('d/m/Y') }}</div></div>
                @if ($cancelled->cancelled_from_month)
                    <div class="item"><div class="k">בוטל החל מחודש</div><div class="v">חודש {{ $cancelled->cancelled_from_month }} · {{ $cancelled->monthLabel($cancelled->cancelled_from_month) }}</div></div>
                @endif
                <div class="item danger"><div class="k">סכום הזיכוי</div><div class="v ltr-num">₪{{ number_format((float) $cancelled->cancellation_credit, 0) }}</div></div>
                <div class="item wide"><div class="k">סיבת הביטול</div><div class="v">{{ $cancelled->cancellation_reason ?: 'לא נרשמה סיבה' }}</div></div>
            </div>
        </div>
    @endif

    <div class="cols2">
        <div>
            {{-- ===== התוכניות והמארזים בעסקה (DEAL_ITEM snapshots, 2026-11-24) ===== --}}
            <div class="card" style="margin-bottom:var(--sp-lg)">
                <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:var(--sp-sm)">
                    <h3 style="margin:0">תוכניות ומארזים בעסקה</h3>
                    @unless ($editingItems)
                        <button type="button" class="btn btn-ghost btn-sm" wire:click="editItems" @if ($lock = $deal->itemsLockReason()) disabled title="{{ $lock }}" @endif>עריכה</button>
                    @endunless
                </div>
                @if ($itemsError)
                    <div style="background: var(--color-error-bg); color: var(--color-error); border-radius: var(--radius-control); padding: var(--sp-sm) var(--sp-md); font-size: var(--fs-small); margin-bottom: var(--sp-sm)">{{ $itemsError }}</div>
                @endif
                @if ($editingItems)
                    <form wire:submit="saveItems" class="form-grid">
                        @include('components.deal-lines.editor', [
                            'lines' => $itemLines, 'prop' => 'itemLines', 'picker' => 'itemPicker', 'remove' => 'removeItemLine',
                            'programs' => $this->catalogPrograms, 'bundles' => $this->catalogBundles, 'tier' => $deal->class_tier,
                        ])
                        @if ($this->itemsAlreadyPurchased)
                            <div class="full" style="background: var(--color-warning-bg); color: var(--color-warning); border-radius: var(--radius-control); padding: var(--sp-sm) var(--sp-md); font-size: var(--fs-small); font-weight:600;">
                                הלקוחה כבר רכשה בעבר: {{ implode(', ', $this->itemsAlreadyPurchased) }}
                            </div>
                        @endif
                        <div class="full" style="display:flex; gap:var(--sp-sm); align-items:center">
                            <button type="submit" class="btn btn-primary btn-sm" @if ($this->itemsAlreadyPurchased) wire:confirm="הלקוחה כבר רכשה בעבר: {{ implode(', ', $this->itemsAlreadyPurchased) }}. לשמור בכל זאת?" @endif>שמירה</button>
                            <button type="button" class="btn btn-ghost btn-sm" wire:click="cancelItemsEdit">ביטול</button>
                        </div>
                    </form>
                @else
                    <div class="table-scroll">
                        <table class="deal-items-table">
                            <thead><tr><th>פריט</th><th>מחיר מחירון</th><th>סכום בעסקה</th></tr></thead>
                            <tbody>
                                @foreach ($deal->items as $item)
                                    <tr>
                                        <td>@if ($item->bundle_id)<span class="text-text-secondary">מארז:</span> @endif{{ $item->name_snapshot }}</td>
                                        <td class="ltr-num">{{ $item->list_price !== null ? '₪'.number_format((float) $item->list_price, 0) : '—' }}</td>
                                        <td class="ltr-num">₪{{ number_format((float) $item->amount, 0) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            @if ($deal->items->count() > 1 || $deal->hasDiscount())
                                <tfoot>
                                    @if ($deal->hasDiscount())
                                        <tr><td>הנחה {{ $deal->discountLabel() }}</td><td></td><td class="ltr-num">-₪{{ number_format($deal->discountAmount(), 0) }}</td></tr>
                                    @endif
                                    <tr><td>סה״כ</td><td></td><td class="ltr-num">₪{{ number_format((float) $deal->agreed_amount, 0) }}</td></tr>
                                </tfoot>
                            @endif
                        </table>
                    </div>
                    @if ($deal->class_tier)
                    @endif
                @endif
            </div>

            {{-- ===== פרטי עסקה: סכום, אמצעי תשלום, מספר תלמידות, מטרת ההזמנה, הערות ===== --}}
            <div class="card">
                <h3>פרטי עסקה</h3>
                <form wire:submit="saveDetails" class="form-grid">
                    <div>
                        <label for="agreedAmount">סכום מוסכם</label>
                        @php $amountLockReason = $deal->amountLockReason(); @endphp
                        @php $amountLockReason ??= $deal->items->count() > 1 ? 'סכום השורות — משנים אותו בעריכת התוכניות בעסקה.' : null; @endphp
                        <input type="text" id="agreedAmount" wire:model="agreedAmount" class="ltr-num" dir="ltr" @disabled($amountLockReason || $pricedPerStudent) @if ($amountLockReason) title="{{ $amountLockReason }}" @endif>
                        @if ($amountLockReason) <div style="color: var(--color-text-secondary); font-size: var(--fs-caption); margin-top: 4px;">{{ $amountLockReason }}</div> @endif
                        @error('agreedAmount') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label for="discountPercent">אחוז הנחה</label>
                        <input type="text" id="discountPercent" wire:model.live.debounce.400ms="discountPercent" class="ltr-num" dir="ltr" inputmode="decimal" placeholder="0" @disabled($deal->amountLockReason())>
                        @error('discountPercent') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                        @if (is_numeric($discountPercent) && (float) $discountPercent > 0 && (float) $discountPercent < 100 && is_numeric($agreedAmount))
                            <div style="font-size: var(--fs-caption); margin-top: 4px;">אחרי הנחה: <strong class="ltr-num">₪{{ number_format(\App\Models\Deal::afterDiscount($agreedAmount, $discountPercent), 2) }}</strong></div>
                        @endif
                    </div>
                    @if ($this->isFormerSubscriber)
                        <div class="full"><span class="badge badge-warning" style="font-size: var(--fs-small); padding: 4px 10px;">מנויה לשעבר — זכאית לאחוז הנחה</span></div>
                    @endif
                    <div>
                        <label for="paymentMethodId">אמצעי תשלום מתוכנן</label>
                        <select id="paymentMethodId" wire:model="paymentMethodId">
                            <option value="">— ללא —</option>
                            @foreach ($this->paymentMethods as $option)
                                <option value="{{ $option->id }}">{{ $option->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="expectedPaymentDate">תאריך צפי תשלום</label>
                        <input type="date" id="expectedPaymentDate" wire:model="expectedPaymentDate">
                        @error('expectedPaymentDate') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label for="studentsCount">מספר תלמידות</label>
                        <input type="text" id="studentsCount" wire:model.live.debounce.400ms="studentsCount" class="ltr-num" dir="ltr" inputmode="numeric">
                        @error('studentsCount') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                    </div>
                    <div class="beside-field">
                        <span class="checkbox-row"><input type="checkbox" id="includesVat" wire:model.live="includesVat" @disabled($deal->vatLockReason(! $deal->includesVat()))><label for="includesVat" style="margin:0">כולל מע"מ</label></span>
                        @error('includesVat') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                        @if ($includesVat && is_numeric($agreedAmount))
                            @php $vatRate = $deal->includesVat() ? $deal->vat_percent : \App\Models\Deal::VAT_PERCENT; @endphp
                            <div style="font-size: var(--fs-caption); margin-top: 4px;">סה"כ כולל מע"מ: <strong class="ltr-num">₪{{ number_format(\App\Models\Deal::finalAmount($agreedAmount, is_numeric($discountPercent) ? $discountPercent : 0, $vatRate), 2) }}</strong></div>
                        @endif
                    </div>
                    <div class="full">
                        <span class="checkbox-row"><input type="checkbox" id="pricedPerStudent" wire:model.live="pricedPerStudent" @disabled($amountLockReason && ! $pricedPerStudent)><label for="pricedPerStudent" style="margin:0">מחיר לפי מספר תלמידות</label></span>
                    </div>
                    @if ($pricedPerStudent)
                        <div>
                            <label for="pricePerStudent">מחיר לתלמידה</label>
                            <input type="text" id="pricePerStudent" wire:model.live.debounce.400ms="pricePerStudent" class="ltr-num" dir="ltr" inputmode="decimal" @disabled($amountLockReason)>
                            @error('pricePerStudent') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                        </div>
                    @endif
                    <div class="full">
                        <label for="orderPurpose">מטרת ההזמנה</label>
                        <textarea id="orderPurpose" wire:model="orderPurpose" rows="2" placeholder="לא חובה — למשל: קיטנת חנוכה"></textarea>
                        @error('orderPurpose') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                    </div>
                    <div class="full">
                        <label for="specialRequest">הערות</label>
                        <textarea id="specialRequest" wire:model="specialRequest" rows="3" placeholder="לא חובה — הערה חופשית"></textarea>
                    </div>
                    <div class="full">
                        <span class="checkbox-row"><input type="checkbox" id="isPastDeal" wire:model="isPastDeal"><label for="isPastDeal" style="margin:0">עסקת עבר — לא דורשת טיפול</label></span>
                    </div>
                    <div class="full"><button type="submit" class="btn btn-primary">שמירת פרטי עסקה</button></div>
                </form>
            </div>
        </div>

        <div>
            {{-- ===== סטטוס עסקי ===== --}}
            <div class="card">
                <h3>סטטוס עסקה</h3>
                <form wire:submit="updateStatus" class="form-grid">
                    <div class="full">
                        <label for="selectedStatusId">סטטוס</label>
                        <select id="selectedStatusId" wire:model.live="selectedStatusId">
                            @foreach ($this->selectableDealStatuses as $status)
                                <option value="{{ $status->id }}">{{ $status->name }}</option>
                            @endforeach
                        </select>
                        <div style="color: var(--color-text-secondary); font-size: var(--fs-caption); margin-top: 4px;">"נשלחה חשבונית" ו"שולמה" מתעדכנים אוטומטית לפי החשבונית והתשלומים.</div>
                        @error('selectedStatusId') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                    </div>
                    <div class="full">
                        <button
                            type="submit"
                            class="btn btn-primary"
                            @if ($this->isSelectedStatusCancellation()) wire:confirm="ביטול העסקה אינו הפיך — האם להמשיך?" @endif
                        >עדכון סטטוס</button>
                    </div>
                </form>
                @if ($deal->completed_at)
                    <div class="field" style="margin-top:var(--sp-md)"><div class="k">הושלמה בתאריך</div><div class="v ltr-num">{{ $deal->completed_at->format('d/m/Y H:i') }}</div></div>
                @endif
            </div>
        </div>
    </div>

    {{-- ===== מסמכים (DOCUMENT) — build-plan 07 ===== --}}
    <div class="card" style="margin-top:var(--sp-lg)">
        <h3>מסמכים</h3>


        <div class="doc-stepper">
            @foreach ($this->dealDocumentTypes() as $type => $label)
                @php $existing = $this->documents->where('document_type', $type); @endphp
                <span class="doc-step {{ $existing->isNotEmpty() ? 'done' : '' }}">{{ $label }} ({{ $existing->count() }})</span>
                @if (! $loop->last)<span class="doc-step-arrow">←</span>@endif
            @endforeach
        </div>

        <div style="display:flex; gap:var(--sp-sm); flex-wrap:wrap; margin-bottom:var(--sp-lg); align-items:flex-end">
            @foreach ($this->dealDocumentTypes() as $type => $label)
                {{-- The contract is generated only with its order form, below — never on its own (2026-10-27). --}}
                @continue($type === 'contract')
                @if ($type === 'credit_note')
                    {{-- A subscription's credit is issued from the customer card (months cancelled); any other deal's here. --}}
                    @unless ($deal->subscription)
                        @if ($this->canGenerateDocument('credit_note'))
                            <x-modal trigger-label="+ הפקת חשבונית זיכוי" trigger-class="btn btn-secondary" title="חשבונית זיכוי">
                                <form wire:submit="generateDealCreditNote" class="form-grid">
                                    <div class="full">
                                        <label for="creditDescription">פירוט</label>
                                        <input type="text" id="creditDescription" wire:model="creditDescription">
                                        @error('creditDescription') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                                    </div>
                                    <div>
                                        <label for="creditAmount">סכום הזיכוי</label>
                                        <input type="text" id="creditAmount" wire:model="creditAmount" class="ltr-num" dir="ltr" placeholder="₪{{ number_format((float) ($deal->issuedInvoice()?->totalAmount() ?? 0), 0) }}">
                                        @error('creditAmount') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                                    </div>
                                    <div class="full"><button type="submit" class="btn btn-primary" wire:confirm="הזיכוי יופק ב-SUMIT ויישלח ללקוחה במייל. זו פעולה חשבונאית בלתי הפיכה — להמשיך?">הפקת חשבונית זיכוי</button></div>
                                </form>
                            </x-modal>
                        @else
                            <button type="button" class="btn btn-secondary" disabled>+ הפקת חשבונית זיכוי</button>
                        @endif
                    @endunless
                @elseif ($type === 'invoice')
                    <div style="display:flex; gap:6px; align-items:flex-end">
                        <div>
                            <label for="invoiceBusinessEntityId" style="margin-bottom:4px">עוסק @if ($deal->business_entity_id)<span class="scope-pill" title="לעסקה כבר הופקו מסמכים ב-SUMIT מעוסק זה — כל מסמכי העסקה מופקים ממנו">נעול לעסקה</span>@endif</label>
                            <select id="invoiceBusinessEntityId" wire:model="invoiceBusinessEntityId" style="min-width:220px" @disabled($deal->business_entity_id)>
                                <option value="">בחרו עוסק</option>
                                @foreach ($this->activeBusinessEntities->filter(fn ($entity) => $deal->entityFitsVat($entity) || $entity->id === $deal->business_entity_id) as $entity)
                                    <option value="{{ $entity->id }}">{{ $entity->name }} — {{ $entity->classification }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button type="button" wire:click="generateDocument('invoice')" class="btn btn-primary" @disabled(! $this->canGenerateDocument('invoice'))>הפקת חשבונית</button>
                    </div>
                @elseif ($type === 'order_form')
                    {{-- Order form and contract go out together, in one email (2026-10-27). --}}
                    @php
                        $orderFormChoices = $this->activeTemplatesByType->get('order_form', collect());
                        $contractChoices = $this->activeTemplatesByType->get('contract', collect());
                    @endphp
                    @if (($orderFormChoices->count() > 1 || $contractChoices->count() > 1) && $this->canGenerateOrderFormAndContract())
                        <x-modal trigger-label="+ הפקת טופס הזמנה וחוזה" trigger-class="btn btn-secondary" title="טופס הזמנה וחוזה">
                            <form wire:submit="generateOrderFormAndContract" class="form-grid">
                                <div class="full">
                                    <label for="pairOrderFormTemplateId">תבנית טופס הזמנה</label>
                                    <select id="pairOrderFormTemplateId" wire:model="pairOrderFormTemplateId">
                                        @foreach ($orderFormChoices as $choice)
                                            <option value="{{ $loop->first ? '' : $choice->id }}">{{ $choice->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="full">
                                    <label for="pairContractTemplateId">תבנית חוזה</label>
                                    <select id="pairContractTemplateId" wire:model="pairContractTemplateId">
                                        @foreach ($contractChoices as $choice)
                                            <option value="{{ $choice->id }}">{{ $choice->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <p class="full text-text-secondary" style="font-size:var(--fs-caption); margin:0">שני המסמכים יישלחו ללקוחה במייל אחד, ממסך טופס ההזמנה.</p>
                                <div class="full"><button type="submit" class="btn btn-primary">הפקת טופס הזמנה וחוזה</button></div>
                            </form>
                        </x-modal>
                    @else
                        <button type="button" wire:click="generateOrderFormAndContract" class="btn btn-secondary" @disabled(! $this->canGenerateOrderFormAndContract()) title="שני המסמכים נשלחים ללקוחה במייל אחד">+ הפקת טופס הזמנה וחוזה</button>
                    @endif
                @elseif (($choices = $this->activeTemplatesByType->get($type, collect()))->count() > 1 && $this->canGenerateDocument($type))
                    {{-- Several active templates of this type — pick one. --}}
                    <x-modal :trigger-label="'+ הפקת '.$label" trigger-class="btn btn-secondary" :title="'באיזו תבנית להפיק '.$label.'?'">
                        <div style="display:flex; flex-direction:column; gap:var(--sp-sm)">
                            @foreach ($choices as $choice)
                                <button type="button" wire:click="generateDocument('{{ $type }}', {{ $choice->id }})" wire:loading.attr="disabled" class="template-choice">
                                    <span class="template-choice-name">{{ $choice->name }}</span>
                                    <span class="template-choice-excerpt">{{ \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</div>'], ' ', $choice->content))))), 140) }}</span>
                                    <span class="template-choice-meta">עודכנה ב-<span class="ltr-num">{{ $choice->updated_at?->format('d/m/Y') }}</span></span>
                                </button>
                            @endforeach
                        </div>
                    </x-modal>
                @else
                    <button type="button" wire:click="generateDocument('{{ $type }}')" class="btn btn-secondary" @disabled(! $this->canGenerateDocument($type))>+ הפקת {{ $label }}</button>
                @endif
            @endforeach
        </div>

        <div style="margin:-8px 0 var(--sp-lg)">
            <x-modal trigger-label="+ רישום מסמך שנעשה מחוץ למערכת" trigger-class="btn btn-ghost btn-sm" title="מסמך שנעשה מחוץ למערכת">
                <form wire:submit="recordExternalDocument" class="form-grid">
                    <div>
                        <label for="externalType">סוג המסמך</label>
                        <select id="externalType" wire:model.live="externalType">
                            @foreach (\App\Models\Document::EXTERNAL_TYPES as $type)
                                <option value="{{ $type }}">{{ \App\Models\Document::TYPE_LABELS[$type] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="externalState">מצב</label>
                        <select id="externalState" wire:model="externalState">
                            @foreach (\App\Models\Document::externalStates($externalType) as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('externalState') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label for="externalDate">תאריך</label>
                        <input type="date" id="externalDate" wire:model="externalDate" max="{{ now()->toDateString() }}">
                        @error('externalDate') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label for="externalNumber">מספר מסמך (לא חובה)</label>
                        <input type="text" id="externalNumber" wire:model="externalNumber" dir="ltr" class="ltr-num">
                        @error('externalNumber') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                    </div>
                    <div class="full"><button type="submit" class="btn btn-primary">רישום המסמך</button></div>
                </form>
            </x-modal>
        </div>

        @if ($this->documents->isEmpty())
            <div class="empty-state">טרם הופקו מסמכים לעסקה זו.</div>
        @else
            <div class="table-scroll">
            <table>
                <thead><tr><th>סוג</th><th>אופן שליחה</th><th>סטטוס</th><th>נשלח</th><th>התקבל</th><th>נחתם</th><th></th></tr></thead>
                <tbody>
                    @foreach ($this->documents as $document)
                        <tr>
                            <td>{{ \App\Models\Document::TYPE_LABELS[$document->document_type] ?? $document->document_type }}</td>
                            <td>
                                @if (! $document->sent_at && $document->summit_drafted_at)
                                    <span class="badge badge-warning">טיוטה ב-SUMIT</span>
                                @elseif (! $document->sent_at)
                                    <span class="text-text-secondary">—</span>
                                @else
                                    <span class="badge badge-neutral">{{ $document->sentFormatLabel() }}</span>
                                    @if ($document->external_number)<div class="ltr-num" style="font-size:var(--fs-caption)">מס' {{ $document->external_number }}</div>@endif
                                @endif
                            </td>
                            <td>
                                @if ($document->engagementStatusLabel())
                                    <span class="badge badge-neutral">{{ $document->engagementStatusLabel() }}</span>
                                @else
                                    <span class="text-text-secondary">—</span>
                                @endif
                            </td>
                            <td class="ltr-num">{{ $document->sent_at?->format('d/m/Y') ?? '—' }}</td>
                            <td class="ltr-num">{{ $document->received_at?->format('d/m/Y') ?? '—' }}</td>
                            <td class="ltr-num">{{ $document->signed_at?->format('d/m/Y') ?? '—' }}</td>
                            <td style="white-space:nowrap">
                                <a href="{{ route('document-view', $document) }}" class="btn btn-ghost btn-sm">צפייה</a>
                                @if ($document->isDeletableDraft())
                                    <button type="button" wire:click="deleteDocument({{ $document->id }})" wire:confirm="למחוק את הטיוטה?" class="btn btn-ghost btn-sm" style="color:var(--color-error)">מחיקה</button>
                                @endif
                                @if ($document->isDeletableExternal())
                                    <button type="button" wire:click="deleteExternalDocument({{ $document->id }})" wire:confirm="למחוק את רישום המסמך? (המסמך נרשם כמסמך שנעשה מחוץ למערכת — שום דבר לא נשלח או בוטל מול הלקוחה או SUMIT)" class="btn btn-ghost btn-sm" style="color:var(--color-error)">מחיקה</button>
                                @endif
                                @if ($document->canBeMarkedSignedByHand())
                                    <button type="button" wire:click="markDocumentSigned({{ $document->id }})" wire:confirm="לסמן את המסמך כנחתם? פעולה זו מדמה חתימה מקוונת של הלקוחה." class="btn btn-secondary btn-sm">סמן כנחתם</button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
        @endif
    </div>

    {{-- ===== תיקיית קבצים — PDFs/images uploaded to the deal (2026-11-24) ===== --}}
    <div class="card" style="margin-top:var(--sp-lg)">
        <div style="display:flex; align-items:center; justify-content:space-between; gap:var(--sp-md); flex-wrap:wrap">
            <h3 style="margin:0">תיקיית קבצים <span class="text-text-secondary" style="font-size:var(--fs-caption); font-weight:normal">({{ $this->dealFiles->count() }})</span></h3>
            <label class="btn btn-secondary btn-sm" style="cursor:pointer">
                + העלאת קבצים
                <input type="file" wire:model="dealUploads" multiple accept="application/pdf,image/*" style="display:none">
            </label>
        </div>
        <div wire:loading wire:target="dealUploads" style="font-size:var(--fs-caption); color:var(--color-text-secondary); margin-top:var(--sp-sm)">מעלה...</div>
        @error('dealUploads') <div style="color:var(--color-error); font-size:var(--fs-caption); margin-top:4px">{{ $message }}</div> @enderror
        @foreach ($errors->get('dealUploads.*') as $messages)
            <div style="color:var(--color-error); font-size:var(--fs-caption); margin-top:4px">{{ $messages[0] }}</div>
        @endforeach

        @if ($this->dealFiles->isEmpty())
            <p class="text-text-secondary" style="margin:var(--sp-md) 0 0">אין עדיין קבצים בתיקייה.</p>
        @else
            <div class="table-scroll" style="margin-top:var(--sp-md)">
            <table>
                <thead>
                    <tr><th>קובץ</th><th>גודל</th><th>הועלה</th><th></th></tr>
                </thead>
                <tbody>
                    @foreach ($this->dealFiles as $file)
                        <tr wire:key="deal-file-{{ $file->id }}">
                            <td>
                                <a href="{{ route('deals.files.show', [$deal, $file]) }}" target="_blank" style="display:inline-flex; align-items:center; gap:6px">
                                    <span aria-hidden="true">{{ $file->isImage() ? '🖼️' : '📄' }}</span>
                                    <span style="word-break:break-all">{{ $file->original_name }}</span>
                                </a>
                            </td>
                            <td class="ltr-num" style="white-space:nowrap">{{ $file->sizeLabel() }}</td>
                            <td style="white-space:nowrap; font-size:var(--fs-caption)">
                                <span class="ltr-num">{{ $file->created_at->format('d/m/Y H:i') }}</span>
                                @if ($file->uploader) · {{ $file->uploader->name }} @endif
                            </td>
                            <td style="white-space:nowrap">
                                <a href="{{ route('deals.files.show', [$deal, $file]) }}" target="_blank" class="btn btn-ghost btn-sm">צפייה</a>
                                <a href="{{ route('deals.files.show', [$deal, $file, 'download' => 1]) }}" class="btn btn-ghost btn-sm">הורדה</a>
                                <button type="button" wire:click="deleteDealFile({{ $file->id }})" wire:confirm="למחוק את הקובץ &quot;{{ $file->original_name }}&quot;?" class="btn btn-ghost btn-sm" style="color:var(--color-error)">מחיקה</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
        @endif
    </div>

    {{-- ===== תשלומים וקבלות (PAYMENT/RECEIPT) =====
         Summary → 1. payment type (the deal's payment method, locked once a
         payment exists — FR-4.30/FR-4.31) → 2. amount and the action that
         type takes: a SUMIT payment link (card), a link that sets up a
         standing order (recurring), or recording it here with its receipt. --}}
    @php
        $method = $this->activePaymentMethods->firstWhere('id', (int) $payMethodId);
        $type = $method?->type;
        $hasInvoice = $deal->issuedInvoice() !== null;
        $credited = $deal->totalCredited();
        $standingOrderRegistered = $deal->standingOrderItemIds() !== [];
        $typeHints = ['card' => 'קישור לתשלום ללקוחה', 'recurring' => 'חיוב חודשי אוטומטי', 'bank_transfer' => 'רישום ידני + קבלה', 'check' => 'קבלה בעת פירעון'];
    @endphp
    <div class="card" style="margin-top:var(--sp-lg)">
        <h3>תשלומים</h3>


        <div class="pay-summary">
            <div class="cell"><div class="k">סכום עסקה{{ $deal->hasDiscount() ? ' (אחרי '.$deal->discountLabel().' הנחה)' : '' }}{{ $deal->includesVat() ? ' כולל מע"מ' : '' }}</div><div class="v ltr-num">₪{{ number_format((float) $deal->agreed_amount, 0) }}</div></div>
            @if ($credited > 0)
                @php $issuedCredit = $deal->issuedCreditTotal(); @endphp
                <div class="cell"><div class="k">זוכה{{ $issuedCredit <= 0 ? ' (חשבונית הזיכוי טרם הופקה)' : ($issuedCredit < $credited - 0.005 ? ' (חשבונית זיכוי הופקה על ₪'.number_format($issuedCredit, 0).')' : '') }}</div><div class="v ltr-num">₪{{ number_format($credited, 0) }}</div></div>
            @endif
            <div class="cell"><div class="k">שולם</div><div class="v ltr-num">₪{{ number_format($this->totalPaid, 0) }}</div></div>
            @php $pendingChecks = $this->deal->pendingChecks(); @endphp
            @if ($pendingChecks->isNotEmpty())
                <div class="cell"><div class="k">צ'קים שטרם נפרעו ({{ $pendingChecks->count() }}) — לא כלולים בשולם</div><div class="v ltr-num">₪{{ number_format($pendingChecks->sum('amount'), 0) }}</div></div>
            @endif
            @php $coveredByChecks = $this->outstandingBalance > 0 && $this->deal->uncoveredBalance() <= 0; @endphp
            <div class="cell {{ $this->outstandingBalance > 0 && ! $coveredByChecks ? 'due' : 'settled' }}"><div class="k">יתרה לתשלום{{ $coveredByChecks ? " — מכוסה בצ'קים שטרם נפרעו" : '' }}</div><div class="v ltr-num">₪{{ number_format($this->outstandingBalance, 0) }}</div></div>
        </div>

        @if ($risk = $this->paymentRisk)
            <div class="card" style="border-color:var(--color-warning); background:var(--color-warning-bg); margin-bottom:var(--sp-lg)">
                <strong>חשש לתשלום כפול או ביתר</strong>
                <p style="margin:var(--sp-xs) 0 var(--sp-sm)">
                    סכום העסקה ₪{{ number_format($risk['due'], 0) }}, אבל שולם ועוד צפוי להתקבל ₪{{ number_format($risk['committed'], 0) }}.
                    @if ($risk['checks']->isEmpty() && $risk['links']->isEmpty() && $risk['standingOrder'] === null)
                        נרשמו תשלומים מעבר לסכום העסקה — יש לבדוק בטבלת התשלומים, ולהחזיר ללקוחה או להפיק זיכוי במידת הצורך.
                    @else
                        בטלו את מה שמיותר:
                    @endif
                </p>
                <div style="display:flex; flex-direction:column; gap:var(--sp-xs)">
                    @if ($risk['paid'] > 0)
                        <div>שולם: <span class="ltr-num">₪{{ number_format($risk['paid'], 0) }}</span></div>
                    @endif
                    @foreach ($risk['checks'] as $check)
                        <div style="display:flex; gap:var(--sp-sm); align-items:center; flex-wrap:wrap" wire:key="risk-check-{{ $check->id }}">
                            <span>צ'ק {{ $check->check_number ? '#'.$check->check_number : '' }} שטרם נפרע: <span class="ltr-num">₪{{ number_format((float) $check->amount, 0) }}</span></span>
                            @if ($check->isEditable())
                                <button type="button" class="btn btn-secondary btn-sm" wire:click="cancelCheck({{ $check->id }})" wire:confirm="לבטל את הצ'ק הזה?">ביטול הצ'ק</button>
                            @endif
                        </div>
                    @endforeach
                    @foreach ($risk['links'] as $link)
                        <div style="display:flex; gap:var(--sp-sm); align-items:center; flex-wrap:wrap" wire:key="risk-link-{{ $link->id }}">
                            <span>קישור לתשלום שטרם שולם: <span class="ltr-num">₪{{ number_format((float) $link->amount, 0) }}</span></span>
                            <button type="button" class="btn btn-secondary btn-sm" wire:click="cancelPaymentLink({{ $link->id }})" wire:confirm="לבטל את הקישור לתשלום?">ביטול הקישור לתשלום</button>
                        </div>
                    @endforeach
                    @if ($risk['standingOrder'] !== null)
                        <div style="display:flex; gap:var(--sp-sm); align-items:center; flex-wrap:wrap">
                            <span>הוראת קבע פעילה ב-SUMIT, צפויה לגבות עוד: <span class="ltr-num">₪{{ number_format($risk['standingOrder'], 0) }}</span></span>
                            <button type="button" class="btn btn-secondary btn-sm" wire:click="markStandingOrderStopped" wire:confirm="אין אפשרות לעצור הוראת קבע מכאן — יש לעצור אותה קודם ב-SUMIT. האם היא כבר נעצרה שם?">הוראת הקבע נעצרה ב-SUMIT</button>
                        </div>
                    @endif
                </div>
            </div>
        @endif

        @if ($this->outstandingBalance > 0)
            {{-- 1. סוג תשלום --}}
            <p class="pay-step"><span class="n">1</span> איך משלמים הפעם?</p>
            <div class="pay-types" role="radiogroup" aria-label="אמצעי תשלום">
                @foreach ($this->activePaymentMethods as $option)
                    <button type="button" role="radio" aria-checked="{{ $option->id === $method?->id ? 'true' : 'false' }}"
                        class="pay-type {{ $option->id === $method?->id ? 'selected' : '' }}"
                        wire:click="selectPaymentMethod({{ $option->id }})">
                        <span class="label">{{ $option->name }}</span>
                        <span class="hint">{{ $typeHints[$option->type] ?? 'רישום ידני + קבלה' }}</span>
                    </button>
                @endforeach
            </div>

            {{-- 2. סכום ופעולה --}}
            @if ($method)
                <p class="pay-step"><span class="n">2</span>
                    {{ match ($type) { 'card' => 'סכום ושליחת קישור לתשלום', 'recurring' => 'הקמת הוראת קבע', 'check' => "רישום צ'ק", default => 'רישום התשלום והפקת קבלה' } }}
                </p>
                <div class="pay-panel">
                    @if ($type === 'recurring' && $standingOrderRegistered)
                        <div class="actions">
                            <span class="badge badge-success">הוראת קבע רשומה ב-SUMIT</span>
                            <p class="note">כל חיוב חודשי נרשם כאן אוטומטית, והקבלה נשלחת ללקוחה מ-SUMIT.</p>
                        </div>
                    @elseif ($type === 'recurring' && $deal->subscription && ! $deal->subscription->isActive())
                        <p class="note">המנוי של העסקה בוטל — לא מקימים עבורו הוראת קבע. ניתן לבחור אמצעי תשלום אחר לגביית היתרה.</p>
                    @elseif (in_array($type, ['card', 'recurring'], true))
                        <form wire:submit="sendPaymentLink" class="form-grid">
                            <div>
                                <label for="linkAmount">{{ $type === 'recurring' ? 'סכום חודשי' : 'סכום לתשלום' }}</label>
                                <input type="text" id="linkAmount" wire:model.live.debounce.400ms="linkAmount" class="ltr-num" dir="ltr" placeholder="₪">
                                @error('linkAmount') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                            </div>
                            <div>
                                <label for="linkEmail">שליחה אל (דוא"ל)</label>
                                <input type="email" id="linkEmail" wire:model="linkEmail" list="linkEmailContacts" class="ltr-num" dir="ltr" placeholder="name@example.com" autocomplete="off">
                                <datalist id="linkEmailContacts">
                                    @foreach ($this->linkRecipients as $contact)
                                        <option value="{{ $contact->email }}">{{ $contact->name !== '' ? $contact->name : $contact->email }}</option>
                                    @endforeach
                                </datalist>
                                @error('linkEmail') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                            </div>
                            @if ($type === 'recurring')
                                @php $plan = $this->standingOrderPlan; @endphp
                                <p class="full note">
                                    ₪{{ number_format($plan['monthly'], 0) }} × {{ $plan['months'] }} חודשים.
                                    הלקוחה משלמת בקישור את החודש הראשון (הכרטיס נשמר ב-SUMIT), ומהחודש הבא החיוב אוטומטי מאותו כרטיס. על כל תשלום נשלחת קבלה.
                                </p>
                            @else
                                <p class="full note">הלקוחה משלמת בכרטיס אשראי בדף המאובטח של SUMIT. התשלום נרשם כאן והקבלה נשלחת אליה אוטומטית.</p>
                            @endif
                            <div class="full actions">
                                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="sendPaymentLink" @disabled(! $hasInvoice)>
                                    {{ $type === 'recurring' ? 'שליחת קישור להקמת הוראת קבע' : 'שליחת קישור לתשלום' }}
                                </button>
                                <button type="button" class="btn btn-secondary" wire:click="previewPaymentLinkEmail" wire:loading.attr="disabled" wire:target="previewPaymentLinkEmail">תצוגה מקדימה</button>
                                @unless ($hasInvoice)
                                    <span class="note">יש להפיק חשבונית לעסקה תחילה.</span>
                                @endunless
                            </div>
                        </form>

                        {{-- Without a link: the card is already saved on the customer's SUMIT card. --}}
                        <details class="pay-secondary">
                            <summary class="note" style="cursor:pointer">{{ $type === 'recurring' ? 'הכרטיס כבר שמור ב-SUMIT? רישום הוראת הקבע ישירות' : 'הכרטיס כבר שמור ב-SUMIT? חיוב ישיר' }}</summary>
                            @if ($type === 'recurring')
                                @php $plan = $this->standingOrderPlan; @endphp
                                <div class="actions" style="margin-top:var(--sp-sm)">
                                    <button type="button" wire:click="registerStandingOrder"
                                        wire:confirm="הוראת קבע מהכרטיס השמור של הלקוחה ב-SUMIT: ₪{{ number_format($plan['monthly'], 2) }} × {{ $plan['months'] }} חודשים, {{ $plan['startDate'] ? 'החל מ-'.\Illuminate\Support\Carbon::parse($plan['startDate'])->format('d/m/Y') : 'החיוב הראשון מיד' }}. להמשיך?"
                                        wire:loading.attr="disabled" class="btn btn-secondary" @disabled($deal->subscription && ! $deal->subscription->isActive())>רישום הוראת קבע מהכרטיס השמור</button>
                                </div>
                            @else
                                <form wire:submit="chargeCard" class="actions" style="margin-top:var(--sp-sm)">
                                    <input type="text" wire:model="paymentAmount" class="ltr-num" dir="ltr" placeholder="₪ סכום" style="max-width:160px" aria-label="סכום לחיוב">
                                    <button type="submit" class="btn btn-secondary" wire:confirm="לחייב עכשיו את הכרטיס השמור של הלקוחה?">חיוב הכרטיס השמור</button>
                                    @error('paymentAmount') <div style="color: var(--color-error); font-size: var(--fs-caption)">{{ $message }}</div> @enderror
                                </form>
                            @endif
                        </details>
                    @elseif ($type === 'check')
                        {{-- One row per check received; each becomes a check payment of its own. --}}
                        <form wire:submit="recordChecks">
                            @foreach ($checkRows as $i => $row)
                                <div class="check-row" wire:key="check-row-{{ $i }}">
                                    <span class="check-row-n">{{ $i + 1 }}</span>
                                    <div>
                                        <label for="check-{{ $i }}-number">מס' צ'ק</label>
                                        <input type="text" id="check-{{ $i }}-number" wire:model="checkRows.{{ $i }}.number" class="ltr-num" dir="ltr" inputmode="numeric">
                                        @error("checkRows.$i.number") <div class="field-error">{{ $message }}</div> @enderror
                                    </div>
                                    <div>
                                        <label for="check-{{ $i }}-due">תאריך פירעון</label>
                                        <input type="date" id="check-{{ $i }}-due" wire:model="checkRows.{{ $i }}.due_date">
                                        @error("checkRows.$i.due_date") <div class="field-error">{{ $message }}</div> @enderror
                                    </div>
                                    <div>
                                        <label for="check-{{ $i }}-amount">סכום</label>
                                        <input type="text" id="check-{{ $i }}-amount" wire:model="checkRows.{{ $i }}.amount" class="ltr-num" dir="ltr" placeholder="₪">
                                        @error("checkRows.$i.amount") <div class="field-error">{{ $message }}</div> @enderror
                                    </div>
                                    <div>
                                        <label for="check-{{ $i }}-bank">בנק</label>
                                        <select id="check-{{ $i }}-bank" wire:model="checkRows.{{ $i }}.bank">
                                            <option value="">—</option>
                                            @foreach (\App\Models\Payment::BANKS as $code => $bankName)
                                                <option value="{{ $code }}">{{ $bankName }} ({{ str_pad($code, 2, '0', STR_PAD_LEFT) }})</option>
                                            @endforeach
                                        </select>
                                        @error("checkRows.$i.bank") <div class="field-error">{{ $message }}</div> @enderror
                                    </div>
                                    <div>
                                        <label for="check-{{ $i }}-branch">סניף</label>
                                        <input type="text" id="check-{{ $i }}-branch" wire:model="checkRows.{{ $i }}.branch" class="ltr-num" dir="ltr" inputmode="numeric">
                                        @error("checkRows.$i.branch") <div class="field-error">{{ $message }}</div> @enderror
                                    </div>
                                    <div>
                                        <label for="check-{{ $i }}-account">מס' חשבון</label>
                                        <input type="text" id="check-{{ $i }}-account" wire:model="checkRows.{{ $i }}.account" class="ltr-num" dir="ltr" inputmode="numeric">
                                        @error("checkRows.$i.account") <div class="field-error">{{ $message }}</div> @enderror
                                    </div>
                                    <div class="check-row-remove">
                                        @if (count($checkRows) > 1)
                                            <button type="button" wire:click="removeCheckRow({{ $i }})" class="btn btn-ghost btn-sm" aria-label="הסרת צ'ק {{ $i + 1 }}">×</button>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                            <div class="actions" style="margin-top:var(--sp-sm)">
                                <button type="button" wire:click="addCheckRow" class="btn btn-ghost btn-sm">+ צ'ק נוסף</button>
                                <span class="note">השורה החדשה ממשיכה את הקודמת: המספר הבא, חודש אחרי, אותו סכום ואותו חשבון. בנק, סניף וחשבון — לא חובה.</span>
                            </div>
                            <p class="note" style="margin-top:var(--sp-sm)">כל צ'ק נרשם כ"טרם נפרע". ביום הפירעון שלו תופיע במסך הראשי תזכורת עם כפתור להפקת הקבלה.</p>
                            <div class="actions" style="margin-top:var(--sp-md)">
                                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="recordChecks">
                                    רישום {{ count($checkRows) > 1 ? count($checkRows)." הצ'קים" : "הצ'ק" }}
                                </button>
                            </div>
                        </form>
                    @else
                        <form wire:submit="recordPayment" class="form-grid">
                            <div>
                                <label for="paymentAmount">סכום שהתקבל</label>
                                <input type="text" id="paymentAmount" wire:model="paymentAmount" class="ltr-num" dir="ltr" placeholder="₪ {{ number_format($this->outstandingBalance, 0) }}">
                                @error('paymentAmount') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                            </div>
                            <div>
                                <label for="paymentDate">תאריך קבלה</label>
                                <input type="date" id="paymentDate" wire:model="paymentDate">
                            </div>
                            <p class="full note">
                                @if ($hasInvoice)
                                    הקבלה תופק ותישלח ללקוחה מיד עם הרישום.
                                @else
                                    לעסקה טרם הופקה חשבונית — התשלום יירשם, והקבלה תופק אחרי הפקת החשבונית.
                                @endif
                            </p>
                            <div class="full actions">
                                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="recordPayment">
                                    {{ $hasInvoice ? 'רישום תשלום והפקת קבלה' : 'רישום תשלום' }}
                                </button>
                            </div>
                        </form>
                    @endif
                </div>
            @else
                <p class="pay-note" style="margin-bottom:var(--sp-lg)">בחרו אמצעי תשלום כדי להמשיך.</p>
            @endif
        @endif

        @if ($this->paymentLinks->isNotEmpty())
            <h4 style="margin:0 0 var(--sp-sm)">קישורים שנשלחו</h4>
            <div class="table-scroll" style="margin-bottom:var(--sp-lg)">
            <table>
                <thead><tr><th>נוצר</th><th>סוג</th><th>סכום</th><th>נשלח אל</th><th>סטטוס</th><th>בתוקף עד</th><th></th></tr></thead>
                <tbody>
                    @foreach ($this->paymentLinks as $link)
                        <tr wire:key="paylink-{{ $link->id }}">
                            <td class="ltr-num">{{ $link->created_at->format('d/m/Y H:i') }}</td>
                            <td>{{ $link->isStandingOrder() ? 'הקמת הוראת קבע' : 'תשלום' }}</td>
                            <td class="ltr-num">₪{{ number_format((float) $link->amount, 0) }}</td>
                            <td class="ltr-num">{{ $link->sent_to_email ?? '—' }}</td>
                            <td><span class="badge {{ $link->isPaid() ? 'badge-success' : ($link->isExpired() || $link->isCancelled() ? 'badge-neutral' : 'badge-warning') }}">{{ $link->statusLabel() }}</span></td>
                            <td class="ltr-num">{{ $link->expires_at?->format('d/m/Y') }}</td>
                            <td style="white-space:nowrap">
                                @unless ($link->isPaid() || $link->isExpired() || $link->isCancelled())
                                    <button type="button" class="btn btn-ghost btn-sm" x-data x-on:click="navigator.clipboard.writeText(@js($link->url)); $el.textContent = 'הועתק'">העתקת קישור</button>
                                    <button type="button" class="btn btn-ghost btn-sm" wire:click="resendPaymentLink({{ $link->id }})">שליחה חוזרת</button>
                                @endunless
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
        @endif

        <h4 style="margin:0 0 var(--sp-sm)">תשלומים שהתקבלו</h4>
        @if ($this->payments->isEmpty())
            <div class="empty-state">טרם נרשמו תשלומים לעסקה זו.</div>
        @else
            <div class="table-scroll">
            <table>
                <thead><tr><th>תאריך</th><th>סכום</th><th>אמצעי תשלום</th><th>סטטוס</th><th>קבלה</th><th></th></tr></thead>
                <tbody>
                    @foreach ($this->payments as $payment)
                        @if ($editingPaymentId === $payment->id)
                            <tr wire:key="payment-edit-{{ $payment->id }}">
                                <td colspan="6">
                                    <form wire:submit="updatePayment" class="form-grid">
                                        <div><label>תאריך</label><input type="date" wire:model="editPaymentDate">@error('editPaymentDate') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror</div>
                                        <div><label>סכום</label><input type="text" wire:model="editPaymentAmount" class="ltr-num" dir="ltr">@error('editPaymentAmount') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror</div>
                                        @if ($payment->isCheck())
                                            <div><label>מספר צ'ק</label><input type="text" wire:model="editCheckNumber" class="ltr-num" dir="ltr"></div>
                                            <div><label>תאריך פירעון</label><input type="date" wire:model="editCheckDueDate">@error('editCheckDueDate') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror</div>
                                            <div>
                                                <label>בנק</label>
                                                <select wire:model="editCheckBank">
                                                    <option value="">—</option>
                                                    @foreach (\App\Models\Payment::BANKS as $code => $bankName)
                                                        <option value="{{ $code }}">{{ $bankName }} ({{ $code }})</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div><label>סניף</label><input type="text" wire:model="editCheckBranch" class="ltr-num" dir="ltr"></div>
                                            <div><label>חשבון</label><input type="text" wire:model="editCheckAccount" class="ltr-num" dir="ltr"></div>
                                        @endif
                                        <div class="full" style="display:flex; gap:var(--sp-sm)">
                                            <button type="submit" class="btn btn-primary btn-sm">שמירה</button>
                                            <button type="button" class="btn btn-ghost btn-sm" wire:click="cancelPaymentEdit">ביטול</button>
                                        </div>
                                    </form>
                                </td>
                            </tr>
                            @continue
                        @endif
                        <tr wire:key="payment-{{ $payment->id }}">
                            <td class="ltr-num">{{ $payment->date_unknown ? 'לא ידוע' : $payment->payment_date?->format('d/m/Y') }}</td>
                            <td class="ltr-num">₪{{ number_format((float) $payment->amount, 0) }}</td>
                            {{-- A check's number sits under its method; bank details are in the edit form (and the tooltip). --}}
                            <td @if ($payment->checkBankLabel()) title="{{ $payment->checkBankLabel() }}" @endif>
                                {{ $payment->paymentMethod?->name }}
                                @if ($payment->check_number)
                                    <div style="font-size:var(--fs-caption); color:var(--color-text-secondary)">מס' <span class="ltr-num">{{ $payment->check_number }}</span></div>
                                @endif
                            </td>
                            <td style="white-space:nowrap">
                                @if (! $payment->check_status)
                                    —
                                @elseif ($payment->cleared_date)
                                    <span class="badge badge-success">נפרע <span class="ltr-num">{{ $payment->cleared_date->format('d/m/Y') }}</span></span>
                                @else
                                    <span class="badge {{ $payment->isCheckDue() ? 'badge-error' : 'badge-warning' }}">
                                        {{ $payment->isCheckDue() ? 'הגיע מועד הפירעון' : 'לפירעון' }}
                                        @if ($payment->check_due_date)<span class="ltr-num">{{ $payment->check_due_date->format('d/m/Y') }}</span>@endif
                                    </span>
                                    <button type="button" wire:click="markCheckCleared({{ $payment->id }})" wire:confirm="לסמן את הצ'ק כנפרע ולהפיק קבלה?" class="btn btn-ghost btn-sm">סימון כנפרע</button>
                                @endif
                            </td>
                            <td>
                                @if ($payment->receipt?->is_external)
                                    <span class="badge badge-info">קבלה מחוץ למערכת</span>
                                    <div style="font-size:var(--fs-caption); color:var(--color-text-secondary)">@if ($payment->date_unknown) תאריך לא ידוע @else<span class="ltr-num">{{ $payment->receipt->issued_at?->format('d/m/Y') }}</span>@endif · מס' @if ($payment->receipt->external_number)<span class="ltr-num">{{ $payment->receipt->external_number }}</span>@else לא ידוע @endif</div>
                                @elseif ($payment->receipt || $payment->sumit_document_id)
                                    <span class="badge badge-info">הופקה קבלה</span>
                                @elseif ($this->beforePaymentReceipt)
                                    <span class="text-text-secondary" style="font-size:var(--fs-caption)">בקבלה לפני תשלום</span>
                                @elseif ($payment->check_status && ! $payment->cleared_date)
                                    <span class="text-text-secondary" style="font-size:var(--fs-caption)">אחרי פירעון</span>
                                @else
                                    <button type="button" wire:click="issueReceipt({{ $payment->id }})" class="btn btn-ghost btn-sm" @disabled(! $hasInvoice)>הפקת קבלה</button>
                                @endif
                                @if (! $payment->receipt && ! $payment->sumit_document_id && ! $this->beforePaymentReceipt && $hasInvoice)
                                    <x-modal trigger-label="קבלה מחוץ למערכת" trigger-class="btn btn-ghost btn-sm" title="קבלה שהופקה מחוץ למערכת">
                                        <form wire:submit="recordExternalReceiptFor({{ $payment->id }})" class="form-grid">
                                            <div>
                                                <label>תאריך הקבלה</label>
                                                <input type="date" wire:model="extReceiptDate" max="{{ now()->toDateString() }}">
                                                @error('extReceiptDate') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                                            </div>
                                            <div>
                                                <label>מספר קבלה (לא חובה)</label>
                                                <input type="text" wire:model="extReceiptNumber" dir="ltr" class="ltr-num">
                                                @error('extReceiptNumber') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                                            </div>
                                            <div class="full"><button type="submit" class="btn btn-primary">רישום הקבלה</button></div>
                                        </form>
                                    </x-modal>
                                @endif
                            </td>
                            <td style="white-space:nowrap">
                                @if ($payment->receipt?->is_external)
                                    <button type="button" wire:click="deleteExternalReceipt({{ $payment->receipt->id }})" wire:confirm="{{ $payment->sumit_payment_id || $payment->sumit_document_id ? 'למחוק את רישום הקבלה? (שום דבר לא נשלח או בוטל מול הלקוחה או SUMIT)' : 'למחוק את רישום התשלום והקבלה? (שום דבר לא נשלח או בוטל מול הלקוחה או SUMIT)' }}" class="btn btn-ghost btn-sm" style="color:var(--color-error)">מחיקה</button>
                                @endif
                                @if ($payment->isEditable())
                                    <button type="button" wire:click="editPayment({{ $payment->id }})" class="btn btn-ghost btn-sm">עריכה</button>
                                    <button type="button" wire:click="deletePayment({{ $payment->id }})" wire:confirm="למחוק את התשלום? (מחיקה לוגית)" class="btn btn-ghost btn-sm" style="color:var(--color-error)">מחיקה</button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
        @endif

        {{-- FR-4.24/FR-4.25 — the exception, kept out of the main flow. --}}
        <div class="pay-secondary">
            <x-modal trigger-label="+ רישום תשלום וקבלה שנעשו מחוץ למערכת" trigger-class="btn btn-ghost btn-sm" title="תשלום וקבלה שנעשו מחוץ למערכת">
                <form wire:submit="recordExternalPayment" class="form-grid">
                    <div>
                        <label for="extPayMethodId">אמצעי תשלום</label>
                        <select id="extPayMethodId" wire:model.live="extPayMethodId">
                            <option value="">—</option>
                            @foreach ($this->paymentMethods as $option)
                                <option value="{{ $option->id }}">{{ $option->name }}</option>
                            @endforeach
                        </select>
                        @error('extPayMethodId') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label for="extPayAmount">סכום</label>
                        <input type="text" id="extPayAmount" wire:model="extPayAmount" class="ltr-num" dir="ltr">
                        @error('extPayAmount') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label for="extPayDate">תאריך התשלום</label>
                        <input type="date" id="extPayDate" wire:model="extPayDate" max="{{ now()->toDateString() }}">
                        @error('extPayDate') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                    </div>
                    @if ($this->paymentMethods->firstWhere('id', (int) $extPayMethodId)?->type === 'check')
                        <div>
                            <label for="extCheckNumber">מספר צ'ק (לא חובה)</label>
                            <input type="text" id="extCheckNumber" wire:model="extCheckNumber" class="ltr-num" dir="ltr">
                            @error('extCheckNumber') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                        </div>
                    @endif
                    <div>
                        <label for="extReceiptDate">תאריך הקבלה (אם שונה)</label>
                        <input type="date" id="extReceiptDate" wire:model="extReceiptDate" max="{{ now()->toDateString() }}">
                        @error('extReceiptDate') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label for="extReceiptNumber">מספר קבלה (לא חובה)</label>
                        <input type="text" id="extReceiptNumber" wire:model="extReceiptNumber" class="ltr-num" dir="ltr">
                        @error('extReceiptNumber') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                    </div>
                    <div class="full"><button type="submit" class="btn btn-primary">רישום התשלום והקבלה</button></div>
                </form>
            </x-modal>
            @if ($this->beforePaymentReceipt)
                <span class="badge badge-info">הופקה קבלה לפני תשלום <span class="ltr-num">{{ $this->beforePaymentReceipt->issued_at?->format('d/m/Y') }}</span></span>
                <span class="badge {{ $this->outstandingBalance > 0 ? 'badge-warning' : 'badge-success' }}">{{ $this->outstandingBalance > 0 ? 'ממתינה לתשלום' : 'התשלום התקבל' }}</span>
            @else
                <button type="button" wire:click="issueReceipt(null)" wire:confirm="קבלה לפני תשלום מופקת על מלוא סכום החשבונית ומכסה את כל תשלומי העסקה — להמשיך?" class="btn btn-ghost btn-sm" @disabled(! $hasInvoice || $this->payments->contains(fn ($p) => $p->receipt))>הפקת קבלה לפני תשלום</button>
                <span class="text-text-secondary" style="font-size:var(--fs-caption)">למקרים חריגים בלבד — קבלה על מלוא החשבונית לפני שהכסף התקבל.</span>
            @endif
            <x-modal name="receipt-entity" title="מאיזה עוסק להפיק את הקבלה?">
                <form wire:submit="confirmReceiptEntity" class="form-grid">
                    @if ($this->receiptEntityChoices->count() === 1)
                        <p class="full" style="margin:0">החשבונית הופקה מחוץ למערכת. {{ \App\Models\Receipt::entityReason($deal, $this->receiptEntityChoices->first()) }}</p>
                    @else
                        <div class="full">
                            <label for="receiptEntityId">עוסק</label>
                            <select id="receiptEntityId" wire:model="receiptEntityId" required>
                                <option value="">בחירה...</option>
                                @foreach ($this->receiptEntityChoices as $entity)
                                    <option value="{{ $entity->id }}">{{ $entity->name }} — {{ $entity->classification }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <div class="full"><button type="submit" class="btn btn-primary">הפקת הקבלה</button></div>
                </form>
            </x-modal>
        </div>
    </div>
    <x-email-preview />
</div>
