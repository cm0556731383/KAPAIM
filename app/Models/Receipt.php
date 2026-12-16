<?php

namespace App\Models;

use App\Services\ActivityLogger;
use App\Services\Integrations\ExternalOperationRunner;
use App\Services\Integrations\SummitClient;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Build-plan 08 — RECEIPT. issueFor() below is the only place a row here is
 * ever created — same "sole creation point" convention as
 * Document::generateFor()/Deal::createForCustomer() — and enforces every
 * receipt-related business rule (FR-4.5, FR-4.23-FR-4.29) in one place.
 *
 * Build-plan 12: issueFor() also pushes the receipt to Summit right here —
 * unlike an invoice/credit note (Document::sendTo(), pushed at "sent"),
 * generating a receipt IS the single explicit action for this document type
 * (there's no separate later send step), so this is its one wiring point.
 * While SUMIT is connected the receipt only stays if SUMIT issued it (a
 * failure deletes it and throws); with SUMIT disabled it's local-only.
 */
#[Fillable(['payment_id', 'document_id', 'status', 'issued_before_payment', 'is_external', 'external_number', 'issued_at'])]
class Receipt extends Model
{
    use HasFactory;

    public const STATUS_ISSUED = 'הופקה';

    protected function casts(): array
    {
        return [
            'issued_before_payment' => 'boolean',
            'is_external' => 'boolean',
            'issued_at' => 'datetime',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /**
     * The only place a Receipt row is ever created.
     *
     * $payment omitted (null) is FR-4.24/FR-4.25's explicit exceptional
     * path — "קבלה לפני תשלום" — which never touches the deal's paid status
     * (that only ever changes inside Deal::recordPayment()).
     *
     * @throws RuntimeException on a business-rule violation.
     */
    /**
     * 2026-12-16: an invoice recorded as issued outside the system has no
     * business entity, so it isn't known which SUMIT company its receipt
     * comes from. While SUMIT is connected and the deal isn't locked to an
     * entity yet, this returns the entities the receipt may come from —
     * active, with SUMIT credentials, and of the deal's VAT kind (a licensed
     * dealer for a deal with VAT, an exempt one without) — and the user
     * picks one (or is told which one, when only one fits). Null when
     * there's nothing to ask.
     */
    public static function entityChoicesFor(Deal $deal, SummitClient $summit): ?Collection
    {
        $invoice = $deal->issuedInvoice();

        if (! $summit->isActive() || ! $invoice?->is_external || $invoice->business_entity_id || $deal->business_entity_id) {
            return null;
        }

        return BusinessEntity::where('is_active', true)->orderBy('name')->get()
            ->filter(fn (BusinessEntity $entity) => $entity->hasSumitCredentials() && $deal->entityFitsVat($entity))
            ->values();
    }

    /** Why $entity is the one: "...מכיון שהעסקה כוללת מע"מ" — shown when it's the only fitting one. */
    public static function entityReason(Deal $deal, BusinessEntity $entity): string
    {
        return "הקבלה תופק מהעוסק \"{$entity->name}\" ({$entity->classification}), מכיון שהעסקה "
            .($deal->includesVat() ? 'כוללת מע"מ' : 'אינה כוללת מע"מ').'.';
    }

    /**
     * $businessEntityId: required when entityChoicesFor() asks — the chosen
     * entity is saved on the external invoice, so later receipts (and the
     * deal's lock, once SUMIT issues) follow it.
     */
    public static function issueFor(Deal $deal, ?Payment $payment, ExternalOperationRunner $runner, SummitClient $summit, ?int $businessEntityId = null): self
    {
        $invoice = $deal->issuedInvoice();

        if (! $invoice) {
            throw new RuntimeException('לא ניתן להפיק קבלה לעסקה שלא הופקה עבורה חשבונית (חשבונית שנשלחה בהצלחה ויש בה סכום).');
        }

        // A receipt before payment is issued for the whole invoice total, so it
        // covers every payment of the deal: it can't be issued twice, nor next
        // to receipts already issued per payment — either way SUMIT would hold
        // receipts for more than the deal's amount (FR-4.24/FR-4.25).
        $dealReceipts = self::whereHas('document', fn ($q) => $q->where('deal_id', $deal->id));

        if ((clone $dealReceipts)->where('issued_before_payment', true)->exists()) {
            throw new RuntimeException($payment
                ? 'לעסקה זו כבר הופקה קבלה לפני תשלום על מלוא סכום החשבונית — היא מכסה גם את התשלום הזה, ואין להפיק קבלה נוספת.'
                : 'לעסקה זו כבר הופקה קבלה לפני תשלום — לא ניתן להפיק אותה פעם נוספת.');
        }

        if (! $payment && $dealReceipts->exists()) {
            throw new RuntimeException('לעסקה זו כבר הופקו קבלות עבור תשלומים — קבלה לפני תשלום (על מלוא סכום החשבונית) תכפיל אותן.');
        }

        if ($payment) {
            if ($payment->deal_id !== $deal->id) {
                throw new RuntimeException('התשלום שנבחר אינו שייך לעסקה זו.');
            }

            if ($payment->isCheck() && ! $payment->cleared_date) {
                throw new RuntimeException('לא ניתן להפיק קבלה עבור צ\'ק שטרם נפרע — קבלה מופקת רק בעת פירעון בפועל.');
            }

            if ($payment->sumit_document_id || self::where('payment_id', $payment->id)->exists()) {
                throw new RuntimeException('כבר הופקה קבלה עבור תשלום זה — לא ניתן להפיק יותר מקבלה אחת לאותו תשלום.');
            }
        }

        $choices = self::entityChoicesFor($deal, $summit);

        if ($choices !== null) {
            if ($choices->isEmpty()) {
                throw new RuntimeException('החשבונית הופקה מחוץ למערכת, ואין עוסק פעיל עם חיבור SUMIT שמתאים לעסקה ('
                    .($deal->includesVat() ? 'עסקה הכוללת מע"מ — עוסק מורשה' : 'עסקה שאינה כוללת מע"מ — עוסק פטור').'). יש להגדיר עוסק כזה בהגדרות המערכת.');
            }

            $entity = $choices->firstWhere('id', $businessEntityId);

            if (! $entity) {
                throw new RuntimeException('החשבונית הופקה מחוץ למערכת — יש לבחור מאיזה עוסק להפיק את הקבלה.');
            }

            Document::whereKey($invoice->id)->update(['business_entity_id' => $entity->id]);
        }

        $receipt = self::create([
            'payment_id' => $payment?->id,
            'document_id' => $invoice->id,
            'status' => self::STATUS_ISSUED,
            'issued_before_payment' => $payment === null,
            'issued_at' => now(),
        ]);

        $operation = $runner->run(
            'summit',
            'issue_receipt',
            'app_action',
            fn () => $summit->issueReceipt($receipt),
            [
                'document_id' => $invoice->id,
                'payment_id' => $payment?->id,
                'deal_id' => $deal->id,
                'description' => "הפקת קבלה מול Summit עבור עסקה #{$deal->id}",
            ],
        );

        // With SUMIT connected, a receipt exists only if SUMIT issued it — a
        // failed one is removed (as a failed invoice is), so it neither shows
        // as issued nor blocks issuing it again for the same payment. With
        // SUMIT disabled the receipt is a local-only record, as before.
        if ($operation->status === ExternalOperation::STATUS_FAILED && $summit->isActive()) {
            $receipt->delete();

            // The entity chosen for the external invoice didn't issue anything — the choice stays open.
            if ($choices !== null) {
                Document::whereKey($invoice->id)->update(['business_entity_id' => null]);
            }

            throw new RuntimeException('ההפקה מול SUMIT נכשלה, ולכן הקבלה לא נרשמה: '.$operation->error_message);
        }

        // SUMIT emailed the receipt to the first billing address; the other
        // accounting contacts get it too (Deal::billingContacts()).
        if ($operation->status === ExternalOperation::STATUS_SUCCESS && $summit->isActive() && filled($operation->external_reference)) {
            $summit->emailCopies($deal, (string) $operation->external_reference, array_slice($deal->billingEmails(), 1), $runner);
        }

        // A cleared check counts as paid only once it has its receipt (Payment::isSettled()).
        $deal->refreshPaidStatus();

        return $receipt;
    }

    /**
     * A receipt SUMIT issued by itself together with the payment (a paid
     * payment page, a standing-order collection — Deal::recordSumitPayment()).
     * Recorded locally like one issued through issueFor(), including its
     * issue_receipt operation, so the deal screen and the activity log show
     * it the same way. Without an issued invoice there's nothing to attach
     * the local row to; the payment still carries sumit_document_id, which
     * is what stops a second receipt for it.
     */
    public static function linkIssuedBySumit(Deal $deal, Payment $payment, string $sumitDocumentId, ExternalOperationRunner $runner): ?self
    {
        $invoice = $deal->issuedInvoice();

        $receipt = $invoice ? self::create([
            'payment_id' => $payment->id,
            'document_id' => $invoice->id,
            'status' => self::STATUS_ISSUED,
            'issued_before_payment' => false,
            'issued_at' => now(),
        ]) : null;

        $runner->run('summit', 'issue_receipt', 'scheduled_job', fn () => $sumitDocumentId, [
            'document_id' => $invoice?->id,
            'payment_id' => $payment->id,
            'deal_id' => $deal->id,
            'user' => null,
            'description' => "קבלה שהפיקה SUMIT עם התשלום עבור עסקה #{$deal->id}",
        ]);

        return $receipt;
    }

    /**
     * A payment that came in, and its receipt, both done outside the system
     * (2026-11-25 — as Document::recordExternal() for documents): the
     * payment is recorded on $deal as usual (Deal::recordPayment()) and its
     * receipt is marked issued on $receiptDate with its number. Nothing
     * goes to SUMIT or to the customer. A check counts as cleared on the
     * receipt's date — a receipt for it was already issued.
     *
     * @throws RuntimeException on a business-rule violation; nothing is recorded then.
     */
    public static function recordExternalPayment(Deal $deal, int $expectedVersion, int $paymentMethodId, float $amount, \DateTimeInterface $paymentDate, \DateTimeInterface $receiptDate, ?string $receiptNumber, ?string $checkNumber, ActivityLogger $logger): self
    {
        self::assertExternalDates($paymentDate, $receiptDate);

        $receipt = DB::transaction(function () use ($deal, $expectedVersion, $paymentMethodId, $amount, $paymentDate, $receiptDate, $receiptNumber, $checkNumber) {
            $payment = $deal->recordPayment($expectedVersion, $amount, Carbon::parse($paymentDate)->setTime(12, 0)->toDateTimeString(), $paymentMethodId, $checkNumber);

            return self::attachExternal($deal, $payment, $receiptDate, $receiptNumber);
        });

        $payment = $receipt->payment;
        $logger->log('receipt.recorded_external', 'נרשם תשלום בסך ₪'.number_format((float) $payment->amount, 2)." וקבלה שהופקה מחוץ למערכת עבור עסקה #{$deal->id}"
            .' (קבלה מתאריך '.$receipt->issued_at->format('d/m/Y').($receipt->external_number ? ", מס' {$receipt->external_number}" : '').')', [
                'deal_id' => $deal->id, 'customer_id' => $deal->customer_id,
                'metadata' => ['receipt_id' => $receipt->id, 'payment_id' => $payment->id, 'amount' => (float) $payment->amount],
            ]);

        return $receipt;
    }

    /**
     * A payment already recorded here whose receipt was issued outside the
     * system — marks it receipted without going to SUMIT.
     *
     * @throws RuntimeException on a business-rule violation.
     */
    public static function recordExternalFor(Deal $deal, Payment $payment, \DateTimeInterface $receiptDate, ?string $receiptNumber, ActivityLogger $logger): self
    {
        if ($payment->deal_id !== $deal->id) {
            throw new RuntimeException('התשלום שנבחר אינו שייך לעסקה זו.');
        }

        self::assertExternalDates($payment->payment_date ?? $receiptDate, $receiptDate);

        $receipt = DB::transaction(fn () => self::attachExternal($deal, $payment, $receiptDate, $receiptNumber));

        $logger->log('receipt.recorded_external', 'נרשמה קבלה שהופקה מחוץ למערכת עבור תשלום בסך ₪'.number_format((float) $payment->amount, 2)." בעסקה #{$deal->id}"
            .' (מתאריך '.$receipt->issued_at->format('d/m/Y').($receipt->external_number ? ", מס' {$receipt->external_number}" : '').')', [
                'deal_id' => $deal->id, 'customer_id' => $deal->customer_id,
                'metadata' => ['receipt_id' => $receipt->id, 'payment_id' => $payment->id],
            ]);

        return $receipt;
    }

    private static function assertExternalDates(\DateTimeInterface $paymentDate, \DateTimeInterface $receiptDate): void
    {
        if (Carbon::parse($paymentDate)->isAfter(now()->endOfDay()) || Carbon::parse($receiptDate)->isAfter(now()->endOfDay())) {
            throw new RuntimeException('תאריך התשלום והקבלה לא יכול להיות עתידי.');
        }
    }

    /** The shared part: same gates as issueFor() (an invoice, one receipt per payment), minus SUMIT. */
    private static function attachExternal(Deal $deal, Payment $payment, \DateTimeInterface $receiptDate, ?string $receiptNumber): self
    {
        $invoice = $deal->issuedInvoice();

        if (! $invoice) {
            throw new RuntimeException('לעסקה עדיין אין חשבונית — קבלה נרשמת על חשבונית. אם גם החשבונית הופקה מחוץ למערכת, יש לרשום אותה קודם ("רישום מסמך שנעשה מחוץ למערכת").');
        }

        if (self::whereHas('document', fn ($q) => $q->where('deal_id', $deal->id))->where('issued_before_payment', true)->exists()) {
            throw new RuntimeException('לעסקה זו כבר הופקה קבלה לפני תשלום על מלוא סכום החשבונית — היא מכסה גם את התשלום הזה.');
        }

        if ($payment->sumit_document_id || self::where('payment_id', $payment->id)->exists()) {
            throw new RuntimeException('כבר הופקה קבלה עבור תשלום זה.');
        }

        $at = Carbon::parse($receiptDate)->setTime(12, 0);

        // Receipted outside → the check was cleared by then.
        if ($payment->isCheck() && ! $payment->cleared_date) {
            $payment->update(['check_status' => Payment::CHECK_CLEARED, 'cleared_date' => $at]);
        }

        $receipt = self::create([
            'payment_id' => $payment->id,
            'document_id' => $invoice->id,
            'status' => self::STATUS_ISSUED,
            'issued_before_payment' => false,
            'is_external' => true,
            'external_number' => filled($receiptNumber) ? trim($receiptNumber) : null,
            'issued_at' => $at,
        ]);

        $deal->refreshPaidStatus();

        return $receipt;
    }

    /**
     * An external receipt recorded by mistake is removed together with its
     * payment — unless the payment came through SUMIT, which then stays
     * (only the receipt goes).
     */
    public function deleteExternal(ActivityLogger $logger): void
    {
        if (! $this->is_external) {
            throw new RuntimeException('ניתן למחוק רק קבלה שנרשמה מחוץ למערכת.');
        }

        $payment = $this->payment;
        $deal = $payment?->deal;
        $withPayment = $payment && ! $payment->sumit_payment_id && ! $payment->sumit_document_id;

        DB::transaction(function () use ($payment, $deal, $withPayment) {
            $this->delete();

            if ($withPayment) {
                $payment->delete();
            }

            $deal?->increment('version');
            $deal?->refreshPaidStatus();
        });

        $logger->log('receipt.external_deleted', ($withPayment ? 'נמחקו תשלום וקבלה' : 'נמחקה קבלה').' שנרשמו מחוץ למערכת'.($deal ? " בעסקה #{$deal->id}" : ''), [
            'deal_id' => $deal?->id, 'customer_id' => $deal?->customer_id,
            'metadata' => ['payment_id' => $payment?->id, 'amount' => (float) $payment?->amount],
        ]);
    }
}
