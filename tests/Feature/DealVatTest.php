<?php

namespace Tests\Feature;

use App\Models\BusinessEntity;
use App\Models\Bundle;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Document;
use App\Models\DocumentTemplate;
use App\Models\ExternalIntegrationSetting;
use App\Models\Lead;
use App\Models\Program;
use App\Models\Role;
use App\Models\School;
use App\Models\StatusDefinition;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\DocumentLinkedFields;
use App\Services\Integrations\ExternalOperationRunner;
use App\Services\Integrations\SmoveClient;
use App\Services\Integrations\SummitClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * 2026-12-16: "כולל מע"מ" on a deal — the final price (and all collection)
 * includes VAT, the invoice comes from a licensed dealer with a VAT line,
 * and the price field in documents says "+ מע"מ".
 */
class DealVatTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $fullAccess = Role::create(['name' => 'גישה מלאה', 'is_active' => true]);
        $fullAccess->permissions()->create(['resource' => '*', 'action' => '*', 'is_allowed' => true]);

        $this->owner = User::create([
            'name' => 'בעלת העסק', 'email' => 'owner@kapaim.test', 'password' => 'password',
            'role_id' => $fullAccess->id, 'is_active' => true,
        ]);
    }

    public function test_ticking_vat_makes_the_final_price_include_it_and_collection_follows(): void
    {
        $deal = $this->signedDeal([['bundle' => $this->subscriptionBundle()]]);
        $this->assertEquals(4800, (float) $deal->agreed_amount);

        Livewire::actingAs($this->owner)->test('deal-detail', ['deal' => $deal])
            ->set('includesVat', true)
            ->assertSee('5,664.00')
            ->call('saveDetails')
            ->assertHasNoErrors();

        $deal->refresh();
        $this->assertTrue($deal->includesVat());
        $this->assertEquals(5664, (float) $deal->agreed_amount);
        $this->assertEquals(4800, $deal->amountBeforeVat());
        $this->assertEquals(864, $deal->vatAmount());
        $this->assertEquals(5664, $deal->outstandingBalance());
        $this->assertEquals(5664, (float) $deal->subscription->agreed_price);

        $this->assertSame('4,800 ש"ח + מע"מ', DocumentLinkedFields::resolve('deal.price', $deal));

        // Unticked again: back to 4,800.
        Livewire::actingAs($this->owner)->test('deal-detail', ['deal' => $deal])
            ->assertSet('includesVat', true)
            ->assertSet('agreedAmount', '4800')
            ->set('includesVat', false)
            ->call('saveDetails')
            ->assertHasNoErrors();
        $this->assertEquals(4800, (float) $deal->fresh()->agreed_amount);
        $this->assertSame('4,800 ש"ח', DocumentLinkedFields::resolve('deal.price', $deal->fresh()));
    }

    public function test_the_price_text_with_vat_per_student_and_with_a_discount(): void
    {
        $deal = Deal::createWithItems($this->createCustomer(), [['program' => $this->createProgram('אלול', 1000)]], discountPercent: 10, includesVat: true);

        $this->assertEquals(1062, (float) $deal->agreed_amount);
        $this->assertEquals(100, $deal->discountAmount());
        $this->assertSame('1,000 ש"ח + מע"מ, בניכוי 10% הנחה: 900 ש"ח + מע"מ', DocumentLinkedFields::resolve('deal.price', $deal));
        $this->assertSame('18%', DocumentLinkedFields::resolve('deal.vat_percent', $deal));
        $this->assertSame('162', DocumentLinkedFields::resolve('deal.vat_amount', $deal));
        $this->assertSame('900', DocumentLinkedFields::resolve('deal.amount_before_vat', $deal));

        $perStudent = Deal::createWithItems($this->createCustomer(), [['program' => $this->createProgram('תשרי', 2000)]], includesVat: true);
        $perStudent->update(['price_per_student' => 50, 'students_count' => 40]);

        $this->assertSame('50 ש"ח + מע"מ לתלמידה בהתאם למספר התלמידות, סה"כ 2,000 ש"ח + מע"מ', DocumentLinkedFields::resolve('deal.price', $perStudent));
    }

    public function test_a_vat_deal_is_invoiced_by_a_licensed_dealer_with_a_vat_line(): void
    {
        $exempt = $this->createBusinessEntity('עוסק פטור');
        $licensed = $this->createBusinessEntity('עוסק מורשה');
        $deal = $this->signedDeal([['program' => $this->createProgram('שבט', 1000)], ['program' => $this->createProgram('אדר', 600)]]);
        $deal->update(['vat_percent' => 18, 'agreed_amount' => 1888]);

        try {
            Document::generateFor($deal, 'invoice', 'digital', $exempt->id);
            $this->fail('An exempt dealer invoiced a deal with VAT.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('עוסק מורשה', $e->getMessage());
        }

        // The deal card offers (and picks) only the licensed dealer.
        Livewire::actingAs($this->owner)->test('deal-detail', ['deal' => $deal])
            ->assertSet('invoiceBusinessEntityId', (string) $licensed->id);

        $invoice = Document::generateFor($deal, 'invoice', 'digital', $licensed->id);
        $this->assertSame([1000.0, 600.0, 288.0], $invoice->lines->pluck('amount')->map(fn ($v) => (float) $v)->all());
        $this->assertSame('מע"מ 18%', $invoice->lines[2]->description);
        $this->assertTrue($invoice->lines[2]->is_vat);
        $this->assertEquals(1888, $invoice->totalAmount());

        // Lines edited by hand: the VAT line follows, and can't be removed itself.
        $invoice->removeLine($invoice->lines[1]->id);
        $invoice->addLine('תוספת', 100);
        $lines = $invoice->fresh()->lines;
        $this->assertSame([1000.0, 100.0, 198.0], $lines->pluck('amount')->map(fn ($v) => (float) $v)->all());
        $this->assertTrue($lines->last()->is_vat);

        $this->expectException(RuntimeException::class);
        $invoice->removeLine($lines->last()->id);
    }

    public function test_a_deal_without_vat_is_invoiced_by_an_exempt_dealer_only(): void
    {
        $exempt = $this->createBusinessEntity('עוסק פטור');
        $licensed = $this->createBusinessEntity('עוסק מורשה');
        $deal = $this->signedDeal([['program' => $this->createProgram('שבט', 1000)]]);

        Livewire::actingAs($this->owner)->test('deal-detail', ['deal' => $deal])
            ->assertSet('invoiceBusinessEntityId', (string) $exempt->id);

        $this->expectExceptionMessage('עוסק פטור');
        Document::generateFor($deal, 'invoice', 'digital', $licensed->id);
    }

    public function test_sumit_gets_the_lines_before_vat_and_adds_the_vat_itself(): void
    {
        ExternalIntegrationSetting::create(['system' => 'summit', 'is_active' => true, 'settings' => ['test_mode' => false]]);
        Http::fake(['api.sumit.co.il/*' => Http::response(['Status' => 0, 'Data' => ['DocumentID' => 555]], 200)]);

        $licensed = $this->createBusinessEntity('עוסק מורשה');
        $licensed->update(['sumit_company_id' => '12345678', 'sumit_api_key' => 'x']);
        $deal = $this->signedDeal([['program' => $this->createProgram('שבט', 4800)]]);
        $deal->update(['vat_percent' => 18, 'agreed_amount' => 5664]);
        $invoice = Document::generateFor($deal, 'invoice', 'digital', $licensed->id);

        $invoice->sendTo(
            [['contact_id' => null, 'name' => 'לקוחה', 'email' => 'billing@example.com']],
            'digital',
            app(ActivityLogger::class),
            app(ExternalOperationRunner::class),
            app(SummitClient::class),
            app(SmoveClient::class),
        );

        Http::assertSent(fn ($request) => $request->url() === 'https://api.sumit.co.il/accounting/documents/create/'
            && $request['Details']['Type'] === 0
            && count($request['Items']) === 1
            && $request['Items'][0]['TotalPrice'] == 4800
            && $request['VATIncluded'] === false
            && $request['VATRate'] == 18);
    }

    public function test_vat_cannot_change_once_the_deal_is_locked_to_an_exempt_dealer(): void
    {
        $deal = $this->signedDeal([['program' => $this->createProgram('שבט', 1000)]]);
        $deal->forceFill(['business_entity_id' => $this->createBusinessEntity('עוסק פטור')->id])->save();

        Livewire::actingAs($this->owner)->test('deal-detail', ['deal' => $deal->fresh()])
            ->set('includesVat', true)
            ->call('saveDetails')
            ->assertHasErrors('includesVat');
        $this->assertFalse($deal->fresh()->includesVat());
    }

    public function test_a_new_deal_can_include_vat(): void
    {
        $customer = $this->createCustomer();
        $program = $this->createProgram('סיון', 1000);

        Livewire::actingAs($this->owner)->test('customer-detail', ['customer' => $customer])
            ->set('activeTab', 'deals')
            ->set('dealItem', "program:{$program->id}")
            ->set('dealIncludesVat', true)
            ->call('createDeal')
            ->assertHasNoErrors();

        $deal = Deal::where('customer_id', $customer->id)->latest('id')->first();
        $this->assertEquals(18, (float) $deal->vat_percent);
        $this->assertEquals(1180, (float) $deal->agreed_amount);
        $this->assertEquals(1000, (float) $deal->items->first()->amount);
    }

    // ----- helpers -----

    private function signedDeal(array $items): Deal
    {
        $deal = Deal::createWithItems($this->createCustomer(), $items);
        Document::generateFor($deal, $this->createTemplate('order_form'))->markReceived();
        Document::generateFor($deal, $this->createTemplate('contract'))->markSigned();

        return $deal->fresh();
    }

    private function createProgram(string $name, float $price): Program
    {
        return Program::create(['name' => $name, 'price' => $price, 'is_active' => true]);
    }

    private function subscriptionBundle(): Bundle
    {
        return Bundle::create(['name' => 'מנוי שנתי', 'price' => 4800, 'is_subscription_type' => true, 'is_active' => true]);
    }

    private function createCustomer(): Customer
    {
        $status = StatusDefinition::firstOrCreate(['scope' => 'lead', 'name' => Lead::NEW_STATUS_NAME], ['is_active' => true, 'sort_order' => 1]);
        $lead = Lead::create([
            'school_id' => School::create(['name' => 'בית ספר '.random_int(1, 999999)])->id,
            'assigned_user_id' => $this->owner->id,
            'status_id' => $status->id,
            'email' => 'lead'.random_int(1, 999999).'@example.com',
            'phone' => '050-'.random_int(1000000, 9999999),
        ]);
        $customer = $lead->convertToCustomer(app(ActivityLogger::class));
        $customer->contacts()->update(['email' => 'contact'.random_int(1, 999999).'@example.com']);

        return $customer->fresh();
    }

    private function createTemplate(string $documentType): DocumentTemplate
    {
        return DocumentTemplate::create([
            'document_type' => $documentType,
            'name' => "תבנית {$documentType} ".random_int(1, 999999),
            'content' => 'תוכן בדיקה',
            'is_active' => true,
        ]);
    }

    private function createBusinessEntity(string $classification): BusinessEntity
    {
        return BusinessEntity::create([
            'name' => 'עוסק '.random_int(1, 999999), 'classification' => $classification,
            'company_number' => (string) random_int(100000000, 999999999),
            'email' => 'b'.random_int(1, 999999).'@example.com', 'phone' => '03-0000000', 'is_active' => true,
        ]);
    }
}
