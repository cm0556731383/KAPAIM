<?php

namespace Tests\Feature;

use App\Models\BusinessEntity;
use App\Models\Deal;
use App\Models\Document;
use App\Models\ExternalIntegrationSetting;
use App\Models\Lead;
use App\Models\PaymentMethod;
use App\Models\Program;
use App\Models\Receipt;
use App\Models\Role;
use App\Models\School;
use App\Models\StatusDefinition;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Integrations\ExternalOperationRunner;
use App\Services\Integrations\SummitClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * 2026-12-16: an invoice recorded from outside the system has no business
 * entity — its receipt asks which one (Receipt::entityChoicesFor()), or says
 * which one when only one fits the deal's VAT.
 */
class ExternalInvoiceReceiptEntityTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Deal $deal;

    private PaymentMethod $transfer;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create(['name' => 'גישה מלאה', 'is_active' => true]);
        $role->permissions()->create(['resource' => '*', 'action' => '*', 'is_allowed' => true]);
        $this->owner = User::create(['name' => 'בעלת העסק', 'email' => 'owner@kapaim.test', 'password' => 'password', 'role_id' => $role->id, 'is_active' => true]);

        $school = School::create(['name' => 'אורות', 'classes_per_grade' => 2]);
        $status = StatusDefinition::firstOrCreate(['scope' => 'lead', 'name' => Lead::NEW_STATUS_NAME], ['is_active' => true, 'sort_order' => 1]);
        $lead = Lead::create(['school_id' => $school->id, 'status_id' => $status->id, 'assigned_user_id' => $this->owner->id, 'phone' => '0501234567', 'email' => 'a@orot.test']);
        $this->actingAs($this->owner);
        $customer = $lead->convertToCustomer(app(ActivityLogger::class));

        $this->deal = Deal::createForCustomer($customer, Program::create(['name' => 'מוגנות', 'price' => 1000, 'is_active' => true]), null);
        $this->transfer = PaymentMethod::create(['name' => 'העברה בנקאית לבדיקה', 'type' => 'bank_transfer', 'is_active' => true]);

        ExternalIntegrationSetting::create(['system' => 'summit', 'is_active' => true, 'settings' => ['test_mode' => false]]);
    }

    private function fakeSumit(): void
    {
        Http::fake(['api.sumit.co.il/*' => Http::response(['Status' => 0, 'Data' => ['DocumentID' => 777]], 200)]);
    }

    private function entity(string $name, string $classification): BusinessEntity
    {
        return BusinessEntity::create([
            'name' => $name, 'classification' => $classification, 'company_number' => (string) random_int(100000000, 999999999),
            'email' => 'b'.random_int(1, 999999).'@example.com', 'phone' => '03-0000000', 'is_active' => true,
            'sumit_company_id' => (string) random_int(1000000, 9999999), 'sumit_api_key' => 'x',
        ]);
    }

    private function externalInvoiceWithPayment(): \App\Models\Payment
    {
        Document::recordExternal($this->deal, 'invoice', 'sent', now()->subDays(20), 'INV-1', app(ActivityLogger::class));

        return $this->deal->refresh()->recordPayment($this->deal->version, 1000, now()->toDateTimeString(), $this->transfer->id);
    }

    public function test_one_exempt_and_one_licensed_dealer_the_card_says_which_one_and_why(): void
    {
        $this->fakeSumit();
        $exempt = $this->entity('חני פטור', 'עוסק פטור');
        $this->entity('כפיים מורשה', 'עוסק מורשה');
        $payment = $this->externalInvoiceWithPayment();

        Livewire::actingAs($this->owner)->test('deal-detail', ['deal' => $this->deal])
            ->call('issueReceipt', $payment->id)
            ->assertSet('receiptEntityPending', true)
            ->assertSet('receiptEntityId', (string) $exempt->id)
            ->assertSee('הקבלה תופק מהעוסק "חני פטור" (עוסק פטור), מכיון שהעסקה אינה כוללת מע"מ.')
            ->call('confirmReceiptEntity')
            ->assertSet('paymentError', null);

        $this->assertSame($payment->id, Receipt::sole()->payment_id);
        $this->assertSame($exempt->id, $this->deal->issuedInvoice()->business_entity_id);
        $this->assertSame($exempt->id, $this->deal->fresh()->business_entity_id);
        Http::assertSent(fn ($request) => $request['Credentials']['CompanyID'] == $exempt->sumit_company_id);
    }

    public function test_with_vat_the_licensed_dealer_is_the_one(): void
    {
        $this->entity('חני פטור', 'עוסק פטור');
        $licensed = $this->entity('כפיים מורשה', 'עוסק מורשה');
        $this->deal->update(['vat_percent' => 18, 'agreed_amount' => 1180]);
        $payment = $this->externalInvoiceWithPayment();

        Livewire::actingAs($this->owner)->test('deal-detail', ['deal' => $this->deal])
            ->call('issueReceipt', $payment->id)
            ->assertSet('receiptEntityId', (string) $licensed->id)
            ->assertSee('מכיון שהעסקה כוללת מע"מ');
    }

    public function test_two_fitting_entities_ask_and_the_choice_is_used_for_the_next_receipts_too(): void
    {
        $this->fakeSumit();
        $this->entity('פטור א', 'עוסק פטור');
        $second = $this->entity('פטור ב', 'עוסק פטור');
        $payment = $this->externalInvoiceWithPayment();

        $card = Livewire::actingAs($this->owner)->test('deal-detail', ['deal' => $this->deal])
            ->call('issueReceipt', $payment->id)
            ->assertSet('receiptEntityPending', true)
            ->assertSet('receiptEntityId', '')
            ->assertSee('פטור א — עוסק פטור')
            ->assertSee('פטור ב — עוסק פטור');

        $card->call('confirmReceiptEntity')->assertSet('paymentError', 'החשבונית הופקה מחוץ למערכת — יש לבחור מאיזה עוסק להפיק את הקבלה.');
        $this->assertSame(0, Receipt::count());

        $card->call('issueReceipt', $payment->id)->set('receiptEntityId', (string) $second->id)->call('confirmReceiptEntity')->assertSet('paymentError', null);
        $this->assertSame($second->id, $this->deal->fresh()->business_entity_id);

        // The deal is locked now: a later receipt doesn't ask again.
        $next = $this->deal->refresh()->recordPayment($this->deal->version, 100, now()->toDateTimeString(), $this->transfer->id);
        $this->assertNull(Receipt::entityChoicesFor($this->deal->refresh(), app(SummitClient::class)));
        $card->call('issueReceipt', $next->id)->assertSet('receiptEntityPending', false)->assertSet('paymentError', null);
        $this->assertSame(2, Receipt::count());
    }

    public function test_recording_a_payment_opens_the_question_instead_of_failing(): void
    {
        $this->entity('חני פטור', 'עוסק פטור');
        Document::recordExternal($this->deal, 'invoice', 'sent', now()->subDays(20), 'INV-1', app(ActivityLogger::class));

        Livewire::actingAs($this->owner)->test('deal-detail', ['deal' => $this->deal->refresh()])
            ->set('payMethodId', (string) $this->transfer->id)
            ->set('paymentAmount', '1000')
            ->call('recordPayment')
            ->assertSet('paymentError', null)
            ->assertSet('receiptEntityPending', true);

        $this->assertSame(0, Receipt::count());
    }

    public function test_no_fitting_entity_explains_what_is_missing(): void
    {
        $this->entity('כפיים מורשה', 'עוסק מורשה');
        $payment = $this->externalInvoiceWithPayment();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('עוסק פטור');
        Receipt::issueFor($this->deal->refresh(), $payment, app(ExternalOperationRunner::class), app(SummitClient::class));
    }

    public function test_a_failed_sumit_receipt_leaves_the_choice_open(): void
    {
        $exempt = $this->entity('חני פטור', 'עוסק פטור');
        $payment = $this->externalInvoiceWithPayment();
        Http::fake(['api.sumit.co.il/*' => Http::response(['Status' => 1, 'UserErrorMessage' => 'שגיאה'], 200)]);

        try {
            Receipt::issueFor($this->deal->refresh(), $payment, app(ExternalOperationRunner::class), app(SummitClient::class), $exempt->id);
            $this->fail('expected a SUMIT failure');
        } catch (RuntimeException) {
        }

        $this->assertNull($this->deal->issuedInvoice()->business_entity_id);
        $this->assertSame(0, Receipt::count());
    }

    public function test_an_invoice_issued_in_the_system_never_asks(): void
    {
        $exempt = $this->entity('חני פטור', 'עוסק פטור');
        Document::recordExternal($this->deal, 'contract', 'signed', now()->subDays(30), null, app(ActivityLogger::class));
        $invoice = Document::generateFor($this->deal, 'invoice', 'digital', $exempt->id);
        $invoice->update(['sent_at' => now()]);

        $this->assertNull(Receipt::entityChoicesFor($this->deal->refresh(), app(SummitClient::class)));
    }
}
