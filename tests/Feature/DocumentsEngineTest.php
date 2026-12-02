<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\BusinessEntity;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Document;
use App\Models\DocumentTemplate;
use App\Models\EmailTemplate;
use App\Models\Lead;
use App\Models\Program;
use App\Models\Role;
use App\Models\School;
use App\Models\StatusDefinition;
use App\Models\User;
use App\Services\DocumentLinkedFields;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class DocumentsEngineTest extends TestCase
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

    // ----- auth / permissions -----

    public function test_document_view_requires_auth(): void
    {
        $document = $this->generateQuote($this->createDeal());

        $this->get("/documents/{$document->id}")->assertRedirect('/login');
    }

    public function test_the_document_page_has_the_path_back_to_its_deal_customer_and_customers_list(): void
    {
        $deal = $this->createDeal();
        $quote = $this->generateQuote($deal);

        $html = $this->actingAs($this->owner)->get("/documents/{$quote->id}")->assertOk()->getContent();
        $nav = substr($html, strpos($html, 'class="breadcrumbs"'), 3000);

        $this->assertStringContainsString('href="'.route('customers').'"', $nav);
        $this->assertStringContainsString('href="'.route('customer-detail', $deal->customer).'"', $nav);
        $this->assertStringContainsString(e($deal->customer->school->name), $nav);
        $this->assertStringContainsString('href="'.route('deal-detail', $deal).'"', $nav);
        $this->assertStringContainsString("עסקה #{$deal->id}", $nav);
        $this->assertMatchesRegularExpression('/aria-current="page"[^>]*>הצעת מחיר</', $nav);
    }

    public function test_a_path_step_the_user_cannot_open_is_text_not_a_link(): void
    {
        $lead = $this->createDeal()->customer->lead;
        $role = Role::create(['name' => 'לידים בלבד', 'is_active' => true]);
        $role->permissions()->create(['resource' => 'leads', 'action' => '*', 'is_allowed' => true]);
        $user = User::create(['name' => 'דנה', 'email' => 'dana@kapaim.test', 'password' => 'password', 'role_id' => $role->id, 'is_active' => true]);

        $html = $this->actingAs($user)->get("/leads/{$lead->id}")->assertOk()->getContent();
        $nav = substr($html, strpos($html, 'class="breadcrumbs"'), 3000);

        $this->assertStringContainsString('href="'.route('leads').'"', $nav);
        $this->assertStringNotContainsString('href="'.url('/').'"', $nav); // no dashboard permission
        $this->assertMatchesRegularExpression('/aria-current="page"[^>]*>'.preg_quote(e($lead->school->name), '/').'</', $nav);
    }

    public function test_document_view_is_blocked_without_the_documents_permission(): void
    {
        $document = $this->generateQuote($this->createDeal());

        $limited = Role::create(['name' => 'עובדת מכירות', 'is_active' => true]);
        $limitedUser = User::create([
            'name' => 'שרית לוי', 'email' => 'sarit@kapaim.test', 'password' => 'password',
            'role_id' => $limited->id, 'is_active' => true,
        ]);

        $this->actingAs($limitedUser)->get("/documents/{$document->id}")->assertStatus(403);
    }

    public function test_document_templates_page_requires_auth(): void
    {
        $this->get('/document-templates')->assertRedirect('/login');
    }

    public function test_document_templates_page_is_blocked_without_permission(): void
    {
        $limited = Role::create(['name' => 'עובדת מכירות', 'is_active' => true]);
        $limitedUser = User::create([
            'name' => 'שרית לוי', 'email' => 'sarit2@kapaim.test', 'password' => 'password',
            'role_id' => $limited->id, 'is_active' => true,
        ]);

        $this->actingAs($limitedUser)->get('/document-templates')->assertStatus(403);
    }

    // ----- generation chain / business gate -----

    public function test_quote_can_be_generated_with_no_prerequisite(): void
    {
        $deal = $this->createDeal();
        $template = $this->createTemplate('quote');

        $document = Document::generateFor($deal, $template);

        $this->assertSame('quote', $document->document_type);
        $this->assertNull($document->preceding_document_id);
        $this->assertNotNull($document->rendered_content);
    }

    /**
     * FR-4.3/FR-8.7 — the most critical gate test: a contract can never be
     * generated before an order form for the same deal has been received.
     */
    public function test_contract_generation_is_blocked_without_a_received_order_form(): void
    {
        $deal = $this->createDeal();
        $contractTemplate = $this->createTemplate('contract');

        $this->assertFalse(Document::canGenerate($deal, 'contract'));

        $this->expectException(RuntimeException::class);
        Document::generateFor($deal, $contractTemplate);
    }

    public function test_contract_generation_is_still_blocked_when_order_form_exists_but_not_received(): void
    {
        $deal = $this->createDeal();
        $orderFormTemplate = $this->createTemplate('order_form');
        $contractTemplate = $this->createTemplate('contract');

        Document::generateFor($deal, $orderFormTemplate); // sent, but not marked received

        $this->assertFalse(Document::canGenerate($deal, 'contract'));
        $this->expectException(RuntimeException::class);
        Document::generateFor($deal, $contractTemplate);
    }

    public function test_contract_generation_succeeds_once_order_form_is_received(): void
    {
        $deal = $this->createDeal();
        $orderFormTemplate = $this->createTemplate('order_form');
        $contractTemplate = $this->createTemplate('contract');

        $orderForm = Document::generateFor($deal, $orderFormTemplate);
        $orderForm->markReceived();

        $this->assertTrue(Document::canGenerate($deal, 'contract'));

        $contract = Document::generateFor($deal, $contractTemplate);

        $this->assertSame('contract', $contract->document_type);
        $this->assertSame($orderForm->id, $contract->preceding_document_id);
    }

    /**
     * FR-4.4/FR-8.8 — the other critical gate test: an invoice can never be
     * generated before a contract for the same deal has been generated.
     */
    public function test_invoice_generation_is_blocked_without_a_contract(): void
    {
        $deal = $this->createDeal();
        $invoiceTemplate = $this->createTemplate('invoice');
        $businessEntity = $this->createBusinessEntity();

        $this->assertFalse(Document::canGenerate($deal, 'invoice'));

        $this->expectException(RuntimeException::class);
        Document::generateFor($deal, $invoiceTemplate, 'digital', $businessEntity->id);
    }

    /** FR-4.4 (2026-10-23): the contract only has to exist — an invoice can go out before it's signed. */
    public function test_invoice_generation_is_allowed_when_contract_exists_but_not_signed(): void
    {
        $deal = $this->createDeal();
        $invoiceTemplate = $this->createTemplate('invoice');
        $businessEntity = $this->createBusinessEntity();

        $orderForm = Document::generateFor($deal, $this->createTemplate('order_form'));
        $orderForm->markReceived();
        $contract = Document::generateFor($deal, $this->createTemplate('contract')); // generated, but not marked signed

        $this->assertTrue(Document::canGenerate($deal, 'invoice'));

        $invoice = Document::generateFor($deal, $invoiceTemplate, 'digital', $businessEntity->id);

        $this->assertSame('invoice', $invoice->document_type);
        $this->assertNull($contract->fresh()->signed_at);
        $this->assertSame($contract->id, $invoice->preceding_document_id);
    }

    public function test_invoice_generation_succeeds_once_contract_is_signed_and_business_entity_chosen(): void
    {
        $deal = $this->createDeal();
        $contractTemplate = $this->createTemplate('contract');
        $invoiceTemplate = $this->createTemplate('invoice');
        $businessEntity = $this->createBusinessEntity();

        $orderForm = Document::generateFor($deal, $this->createTemplate('order_form'));
        $orderForm->markReceived();

        $contract = Document::generateFor($deal, $contractTemplate);
        $contract->markSigned();

        $this->assertTrue(Document::canGenerate($deal, 'invoice'));

        $invoice = Document::generateFor($deal, $invoiceTemplate, 'digital', $businessEntity->id);

        $this->assertSame('invoice', $invoice->document_type);
        $this->assertSame($businessEntity->id, $invoice->business_entity_id);
        $this->assertSame($contract->id, $invoice->preceding_document_id);
    }

    /**
     * FR-4.15/FR-4.16/FR-8.9 — an invoice always requires an active business
     * entity chosen at generation time, never a fixed customer default.
     */
    /** Invoices are laid out by SUMIT from their lines — no template involved (DocumentTemplate::SYSTEM_TYPES). */
    public function test_an_invoice_is_generated_from_the_deal_screen_with_no_template(): void
    {
        $deal = $this->signedContractDeal();
        DocumentTemplate::where('document_type', 'invoice')->delete();
        $entity = $this->createBusinessEntity();

        Livewire::actingAs($this->owner)->test('deal-detail', ['deal' => $deal])
            ->set('invoiceBusinessEntityId', (string) $entity->id)
            ->call('generateDocument', 'invoice')
            ->assertSet('documentError', null);

        $invoice = $deal->documents()->where('document_type', 'invoice')->sole();
        $this->assertNull($invoice->document_template_id);
        $this->assertSame(1, $invoice->lines()->count());
        $this->get(route('document-view', $invoice))->assertOk();
    }

    public function test_with_several_active_templates_the_deal_page_asks_which_one_to_use(): void
    {
        $deal = $this->createDeal();
        $standard = $this->createTemplate('quote');
        $summer = $this->createTemplate('quote');
        $summer->update(['name' => 'הצעת מחיר — קיץ', 'content' => 'נוסח הקיץ']);
        $retired = $this->createTemplate('quote');
        $retired->update(['is_active' => false]);

        $page = Livewire::actingAs($this->owner)->test('deal-detail', ['deal' => $deal])
            ->assertSee('באיזו תבנית להפיק הצעת מחיר?')
            ->assertSee('הצעת מחיר — קיץ')
            ->assertSee($standard->name)
            ->assertDontSee($retired->name);

        // No silent pick of the oldest one.
        $page->call('generateDocument', 'quote')
            ->assertSet('documentError', 'יש כמה תבניות פעילות לסוג מסמך זה — יש לבחור באיזו תבנית להשתמש.');
        $this->assertSame(0, $deal->documents()->count());

        // An inactive (or another type's) template can't be chosen.
        $page->call('generateDocument', 'quote', $retired->id)
            ->assertSet('documentError', 'התבנית שנבחרה כבר אינה פעילה — יש לבחור תבנית אחרת.');

        $page->call('generateDocument', 'quote', $summer->id)->assertSet('documentError', null);
        $quote = $deal->documents()->where('document_type', 'quote')->sole();
        $this->assertSame($summer->id, $quote->document_template_id);
        $this->assertStringContainsString('נוסח הקיץ', $quote->rendered_content);
    }

    public function test_with_one_active_template_the_document_is_created_straight_away(): void
    {
        $deal = $this->createDeal();
        $only = $this->createTemplate('quote');

        Livewire::actingAs($this->owner)->test('deal-detail', ['deal' => $deal])
            ->assertDontSee('באיזו תבנית להפיק')
            ->call('generateDocument', 'quote')
            ->assertSet('documentError', null);

        $this->assertSame($only->id, $deal->documents()->where('document_type', 'quote')->sole()->document_template_id);
    }

    public function test_the_templates_page_offers_only_the_types_the_app_lays_out_itself(): void
    {
        $types = Livewire::actingAs($this->owner)->test('document-templates')->instance()->documentTypes();

        $this->assertSame(['quote', 'order_form', 'contract'], array_keys($types));
    }

    public function test_invoice_generation_requires_a_business_entity(): void
    {
        $deal = $this->signedContractDeal();
        $invoiceTemplate = $this->createTemplate('invoice');

        $this->expectException(RuntimeException::class);
        Document::generateFor($deal, $invoiceTemplate, 'digital', null);
    }

    public function test_invoice_generation_requires_an_active_business_entity(): void
    {
        $deal = $this->signedContractDeal();
        $invoiceTemplate = $this->createTemplate('invoice');
        $inactiveEntity = $this->createBusinessEntity(isActive: false);

        $this->expectException(RuntimeException::class);
        Document::generateFor($deal, $invoiceTemplate, 'digital', $inactiveEntity->id);
    }

    /**
     * FR-4.21/FR-4.22 — one invoice per deal, no more.
     */
    public function test_only_one_invoice_per_deal(): void
    {
        $deal = $this->signedContractDeal();
        $invoiceTemplate = $this->createTemplate('invoice');
        $businessEntity = $this->createBusinessEntity();

        Document::generateFor($deal, $invoiceTemplate, 'digital', $businessEntity->id);

        $this->assertFalse(Document::canGenerate($deal, 'invoice'));

        $this->expectException(RuntimeException::class);
        Document::generateFor($deal, $invoiceTemplate, 'digital', $businessEntity->id);
    }

    // ----- invoice lines / total -----

    /**
     * FR-4.18/FR-4.19/FR-8.10/FR-8.11 — the invoice total is always the sum
     * of its lines, and a line without both a description and an amount is
     * rejected.
     */
    public function test_invoice_total_always_equals_sum_of_lines(): void
    {
        $invoice = $this->generateInvoice($this->signedContractDeal());
        $invoice->lines()->delete();

        $this->assertEquals(0, $invoice->totalAmount());

        $invoice->addLine('שורה א', 100);
        $invoice->addLine('שורה ב', 250, quantity: 2, unitPrice: 125);

        $this->assertEquals(350, $invoice->totalAmount());

        $line = $invoice->lines()->first();
        $invoice->removeLine($line->id);

        $this->assertEquals(250, $invoice->totalAmount());
    }

    public function test_a_new_invoice_gets_a_line_for_the_deal_made_out_to_the_invoice_name(): void
    {
        $deal = $this->signedContractDeal();
        $deal->customer->school->update(['invoice_name' => 'עמותת בית הספר בע"מ']);

        $invoice = $this->generateInvoice($deal->fresh());

        $line = $invoice->lines()->sole();
        $this->assertSame("{$deal->program_name_snapshot} — עמותת בית הספר בע\"מ", $line->description);
        $this->assertEquals($deal->agreed_amount, $line->amount);
        $this->assertEquals($deal->agreed_amount, $invoice->totalAmount());

        // Still editable before sending.
        $invoice->removeLine($line->id);
        $this->assertEquals(0, $invoice->totalAmount());
    }

    public function test_without_an_invoice_name_the_school_name_is_used(): void
    {
        $deal = $this->signedContractDeal();
        $schoolName = $deal->customer->school->name;

        $this->assertSame($schoolName, DocumentLinkedFields::resolve('customer.school_invoice_name', $deal));
        $this->assertSame("{$deal->program_name_snapshot} — {$schoolName}", $this->generateInvoice($deal)->lines()->sole()->description);
    }

    public function test_invoice_line_without_description_is_rejected(): void
    {
        $invoice = $this->generateInvoice($this->signedContractDeal());

        $this->expectException(RuntimeException::class);
        $invoice->addLine('', 100);
    }

    public function test_invoice_line_without_a_positive_amount_is_rejected(): void
    {
        $invoice = $this->generateInvoice($this->signedContractDeal());

        $this->expectException(RuntimeException::class);
        $invoice->addLine('שורה', 0);
    }

    public function test_lines_cannot_be_added_to_a_non_invoice_document(): void
    {
        $quote = $this->generateQuote($this->createDeal());

        $this->expectException(RuntimeException::class);
        $quote->addLine('שורה', 100);
    }

    // ----- FR-4.14: template changes never retroactively alter a document -----

    public function test_template_change_does_not_retroactively_alter_generated_documents(): void
    {
        $deal = $this->createDeal();
        $template = $this->createTemplate('quote', [
            ['name' => 'שם בית הספר', 'field_type' => 'linked', 'linked_field' => 'customer.school_name', 'is_required' => true],
        ]);

        $document = Document::generateFor($deal, $template);
        $originalContent = $document->rendered_content;

        $this->assertStringContainsString($deal->customer->school->name, $originalContent);

        // Edit the template's content AND deactivate it.
        $template->update(['content' => 'תוכן חדש לגמרי — {{שם_בית_הספר}}', 'is_active' => false]);

        $document->refresh();

        $this->assertSame($originalContent, $document->rendered_content, 'Editing the template must not retroactively change an already-generated document (FR-4.14).');
        $this->assertNotEquals($template->fresh()->renderContent(), $document->rendered_content);
    }

    // ----- recipients (FR-2.11-FR-2.13/FR-4.8/FR-4.9) -----

    public function test_recipients_default_to_primary_contacts(): void
    {
        $deal = $this->createDeal();
        $primary = Contact::create(['customer_id' => $deal->customer_id, 'name' => 'איש קשר ראשי', 'email' => 'primary@example.com', 'is_primary' => true]);
        Contact::create(['customer_id' => $deal->customer_id, 'name' => 'איש קשר משני', 'email' => 'secondary@example.com', 'is_primary' => false]);

        $document = $this->generateQuote($deal);

        $defaults = $document->defaultRecipients();

        $this->assertCount(1, $defaults);
        $this->assertSame($primary->id, $defaults->first()->id);
    }

    /**
     * FR-2.13/FR-4.9 — adding an ad-hoc recipient for one send never touches
     * contacts.is_primary.
     */
    public function test_editing_recipients_for_a_send_does_not_mutate_primary_contact_flag(): void
    {
        $deal = $this->createDeal();
        $primary = Contact::create(['customer_id' => $deal->customer_id, 'name' => 'איש קשר ראשי', 'email' => 'primary@example.com', 'is_primary' => true]);

        $document = $this->generateQuote($deal);

        $document->sendTo([
            ['contact_id' => $primary->id, 'name' => $primary->name, 'email' => $primary->email],
            ['contact_id' => null, 'name' => 'נמען נקודתי', 'email' => 'ad-hoc@example.com'],
        ], 'digital', app(\App\Services\ActivityLogger::class), app(\App\Services\Integrations\ExternalOperationRunner::class), app(\App\Services\Integrations\SummitClient::class), app(\App\Services\Integrations\SmoveClient::class));

        $this->assertCount(2, $document->recipients);
        $primary->refresh();
        $this->assertTrue($primary->is_primary);
        $this->assertDatabaseMissing('contacts', ['name' => 'נמען נקודתי']); // never became a real contact row
    }

    /**
     * FR-2.12 — changing primary contacts afterward must not alter a
     * document's already-recorded recipients.
     */
    public function test_changing_primary_contacts_later_does_not_alter_a_past_documents_recipients(): void
    {
        $deal = $this->createDeal();
        $original = Contact::create(['customer_id' => $deal->customer_id, 'name' => 'איש קשר מקורי', 'email' => 'original@example.com', 'is_primary' => true]);

        $document = $this->generateQuote($deal);
        $document->sendTo(
            [['contact_id' => $original->id, 'name' => $original->name, 'email' => $original->email]],
            'digital',
            app(\App\Services\ActivityLogger::class),
            app(\App\Services\Integrations\ExternalOperationRunner::class),
            app(\App\Services\Integrations\SummitClient::class),
            app(\App\Services\Integrations\SmoveClient::class),
        );

        // Primary contact changes after the send.
        $original->update(['is_primary' => false]);
        Contact::create(['customer_id' => $deal->customer_id, 'name' => 'איש קשר חדש', 'email' => 'new@example.com', 'is_primary' => true]);

        $document->refresh()->load('recipients');
        $this->assertCount(1, $document->recipients);
        $this->assertSame('איש קשר מקורי', $document->recipients->first()->recipient_name);
    }

    public function test_sending_with_no_recipients_is_blocked(): void
    {
        $document = $this->generateQuote($this->createDeal());

        $this->expectException(RuntimeException::class);
        $document->sendTo([], 'digital', app(\App\Services\ActivityLogger::class), app(\App\Services\Integrations\ExternalOperationRunner::class), app(\App\Services\Integrations\SummitClient::class), app(\App\Services\Integrations\SmoveClient::class));
    }

    // ----- FR-4.7: sending is always logged -----

    public function test_sending_a_document_logs_to_activity_log(): void
    {
        $deal = $this->createDeal();
        Contact::create(['customer_id' => $deal->customer_id, 'name' => 'איש קשר', 'email' => 'contact@example.com', 'is_primary' => true]);
        $document = $this->generateQuote($deal);

        $document->sendTo($document->defaultRecipients()->map(fn ($c) => ['contact_id' => $c->id, 'name' => $c->name, 'email' => $c->email])->all(), 'pdf', app(\App\Services\ActivityLogger::class), app(\App\Services\Integrations\ExternalOperationRunner::class), app(\App\Services\Integrations\SummitClient::class), app(\App\Services\Integrations\SmoveClient::class));

        $this->assertDatabaseHas('activity_logs', [
            'activity_type' => 'document.sent', 'document_id' => $document->id, 'deal_id' => $deal->id,
        ]);
        $this->assertNotNull($document->fresh()->sent_at);
        $this->assertSame('pdf', $document->fresh()->format);
    }

    // ----- FR-4.12/FR-4.13: linked fields -----

    public function test_submitting_a_linked_field_value_updates_the_underlying_school_record(): void
    {
        $deal = $this->createDeal();
        $template = $this->createTemplate('order_form', [
            ['name' => 'כתובת בית הספר', 'field_type' => 'linked', 'linked_field' => 'customer.school_address', 'is_required' => false],
        ]);

        $document = Document::generateFor($deal, $template);
        $field = $document->documentTemplate->fields->first();

        $document->submitFieldValues([$field->id => 'רחוב הדוגמה 5, תל אביב']);

        $this->assertSame('רחוב הדוגמה 5, תל אביב', $deal->customer->school->fresh()->address);
    }

    public function test_submitting_city_phone_and_email_linked_fields_updates_the_school_record(): void
    {
        $deal = $this->createDeal();
        $template = $this->createTemplate('order_form', [
            ['name' => 'עיר', 'field_type' => 'linked', 'linked_field' => 'customer.school_city', 'is_required' => false],
            ['name' => 'טלפון', 'field_type' => 'linked', 'linked_field' => 'customer.school_phone', 'is_required' => false],
            ['name' => 'דוא"ל', 'field_type' => 'linked', 'linked_field' => 'customer.school_email', 'is_required' => false],
        ]);

        $document = Document::generateFor($deal, $template);
        [$cityField, $phoneField, $emailField] = $document->documentTemplate->fields->all();

        $document->submitFieldValues([
            $cityField->id => 'חיפה',
            $phoneField->id => '04-1234567',
            $emailField->id => 'office@example.com',
        ]);

        $school = $deal->customer->school->fresh();
        $this->assertSame('חיפה', $school->city);
        $this->assertSame('04-1234567', $school->phone);
        $this->assertSame('office@example.com', $school->email);
    }

    public function test_contact_linked_fields_resolve_from_the_primary_and_accounting_contacts(): void
    {
        $deal = $this->createDeal();
        $deal->customer->school->update(['syllable' => 'א-ו', 'classes_per_grade' => 3]);
        Contact::create(['customer_id' => $deal->customer_id, 'name' => 'רינה כהן', 'role' => 'מנהלת', 'phone' => '050-1111111', 'email' => 'rina@example.com', 'is_primary' => true]);
        Contact::create(['customer_id' => $deal->customer_id, 'name' => 'יוסי לוי', 'phone_secondary' => '03-2222222', 'email_secondary' => 'acc@example.com', 'is_accounting_contact' => true]);

        $this->assertSame('רינה כהן', DocumentLinkedFields::resolve('contact_primary.name', $deal));
        $this->assertSame('מנהלת', DocumentLinkedFields::resolve('contact_primary.role', $deal));
        $this->assertSame('050-1111111', DocumentLinkedFields::resolve('contact_primary.phone', $deal));
        $this->assertSame('rina@example.com', DocumentLinkedFields::resolve('contact_primary.email', $deal));
        $this->assertSame('יוסי לוי', DocumentLinkedFields::resolve('contact_accounting.name', $deal));
        $this->assertSame('03-2222222', DocumentLinkedFields::resolve('contact_accounting.phone_secondary', $deal));
        $this->assertSame('acc@example.com', DocumentLinkedFields::resolve('contact_accounting.email_secondary', $deal));
        $this->assertSame('א-ו', DocumentLinkedFields::resolve('customer.school_syllable', $deal));
        $this->assertSame('3', DocumentLinkedFields::resolve('customer.school_classes_per_grade', $deal));

        $deal->customer->school->update(['invoice_name' => 'עמותה בע"מ', 'business_number' => '580123456']);
        $deal->refresh();
        $this->assertSame('עמותה בע"מ', DocumentLinkedFields::resolve('customer.school_invoice_name', $deal));
        $this->assertSame('580123456', DocumentLinkedFields::resolve('customer.school_business_number', $deal));
    }

    public function test_customer_deal_subscription_and_general_fields_resolve(): void
    {
        $deal = $this->createDeal();
        $deal->update(['agreed_amount' => 350, 'special_request' => 'הגעה בבוקר']);
        Contact::create(['customer_id' => $deal->customer_id, 'name' => 'רינה', 'is_primary' => true]);
        Contact::create(['customer_id' => $deal->customer_id, 'name' => 'יוסי']);
        $deal->refresh();

        $this->assertSame('400', DocumentLinkedFields::resolve('deal.list_price', $deal));
        $this->assertSame('350', DocumentLinkedFields::resolve('deal.agreed_amount', $deal));
        $this->assertSame('50', DocumentLinkedFields::resolve('deal.discount', $deal));
        $this->assertSame('0', DocumentLinkedFields::resolve('deal.total_paid', $deal));
        $this->assertSame('350', DocumentLinkedFields::resolve('deal.outstanding_balance', $deal));
        $this->assertSame('הגעה בבוקר', DocumentLinkedFields::resolve('deal.special_request', $deal));
        $this->assertSame($deal->purchased_at->format('d/m/Y'), DocumentLinkedFields::resolve('deal.purchased_at', $deal));
        $this->assertSame($deal->status->name, DocumentLinkedFields::resolve('deal.status', $deal));
        $this->assertSame('רינה, יוסי', DocumentLinkedFields::resolve('customer_info.contacts_names', $deal));
        $this->assertSame($deal->customer->converted_at->format('d/m/Y'), DocumentLinkedFields::resolve('customer_info.since', $deal));
        $this->assertSame('350', DocumentLinkedFields::resolve('customer_info.outstanding_balance', $deal));
        $this->assertSame(now()->format('d/m/Y'), DocumentLinkedFields::resolve('general.today', $deal));
        $this->assertNull(DocumentLinkedFields::resolve('subscription.start_date', $deal));
    }

    public function test_students_count_resolves_and_is_written_back_from_the_form(): void
    {
        $deal = $this->createDeal();
        $template = $this->createTemplate('order_form', [
            ['name' => 'מספר תלמידות', 'field_type' => 'linked', 'linked_field' => 'deal.students_count', 'is_required' => false],
        ]);
        $document = Document::generateFor($deal, $template);
        $field = $document->documentTemplate->fields->first();

        $this->assertNull(DocumentLinkedFields::resolve('deal.students_count', $deal));
        $this->assertTrue(DocumentLinkedFields::isWritable('deal.students_count'));

        $document->submitFieldValues([$field->id => '30']);
        $this->assertSame(30, $deal->fresh()->students_count);
        $this->assertSame('30', DocumentLinkedFields::resolve('deal.students_count', $deal->fresh()));

        $document->submitFieldValues([$field->id => 'שלושים']);
        $this->assertSame(30, $deal->fresh()->students_count);
    }

    public function test_only_customer_card_details_are_writable(): void
    {
        $this->assertTrue(DocumentLinkedFields::isWritable('customer.school_business_number'));
        $this->assertTrue(DocumentLinkedFields::isWritable('contact_accounting.email'));
        $this->assertFalse(DocumentLinkedFields::isWritable('deal.agreed_amount'));
        $this->assertFalse(DocumentLinkedFields::isWritable('customer_info.outstanding_balance'));
        $this->assertFalse(DocumentLinkedFields::isWritable('general.today'));
    }

    public function test_primary_contact_falls_back_to_the_first_contact_and_accounting_has_no_fallback(): void
    {
        $deal = $this->createDeal();
        Contact::create(['customer_id' => $deal->customer_id, 'name' => 'ללא סימון']);

        $this->assertSame('ללא סימון', DocumentLinkedFields::resolve('contact_primary.name', $deal));
        $this->assertNull(DocumentLinkedFields::resolve('contact_accounting.name', $deal));
    }

    public function test_submitting_contact_linked_fields_updates_the_existing_contact(): void
    {
        $deal = $this->createDeal();
        $contact = Contact::create(['customer_id' => $deal->customer_id, 'name' => 'רינה כהן', 'is_primary' => true]);
        $template = $this->createTemplate('order_form', [
            ['name' => 'טלפון איש הקשר הראשי', 'field_type' => 'linked', 'linked_field' => 'contact_primary.phone', 'is_required' => false],
            ['name' => 'תפקיד', 'field_type' => 'linked', 'linked_field' => 'contact_primary.role', 'is_required' => false],
            ['name' => 'שם הגורם החשבונאי', 'field_type' => 'linked', 'linked_field' => 'contact_accounting.name', 'is_required' => false],
        ]);

        $document = Document::generateFor($deal, $template);
        [$phone, $role, $accountingName] = $document->documentTemplate->fields->all();

        $document->submitFieldValues([$phone->id => '052-7777777', $role->id => 'רכזת', $accountingName->id => 'לא קיים']);

        $contact->refresh();
        $this->assertSame('052-7777777', $contact->phone);
        $this->assertSame('רכזת', $contact->role);
        $this->assertSame(1, Contact::where('customer_id', $deal->customer_id)->count());
    }

    public function test_quick_insert_picker_offers_every_customer_card_and_deal_field(): void
    {
        $options = DocumentLinkedFields::pickerOptions();

        $this->assertSame([], array_diff_key(DocumentLinkedFields::OPTIONS, $options));
        $this->assertSame('אורך תוכנית 2', $options['program_2.duration']);
        $this->assertSame('התוכניות במארז 1', $options['bundle_1.programs']);
        $this->assertSame('general.today', array_key_last($options));
        $this->assertArrayHasKey('subscription.monthly_payment', $options);
        $this->assertArrayHasKey('customer_info.outstanding_balance', $options);

        $this->assertArrayHasKey('contact_primary.phone', $options);
        $this->assertArrayHasKey('contact_accounting.email', $options);
        $this->assertArrayHasKey('customer.school_syllable', $options);
        $this->assertArrayHasKey('customer.school_invoice_name', $options);
        $this->assertArrayHasKey('customer.school_business_number', $options);
        $this->assertArrayHasKey('deal.agreed_amount', $options);
    }

    /**
     * A field added to the customer card, the deal or the catalog must also be
     * offered in the document templates (2026-11-30: several were missing).
     * Columns here that aren't a template field are listed as exceptions.
     */
    public function test_every_card_deal_and_catalog_column_is_a_template_field(): void
    {
        $keys = array_keys(DocumentLinkedFields::pickerOptions());
        $covered = fn (string $prefix) => collect($keys)
            ->filter(fn ($key) => str_starts_with($key, $prefix))
            ->map(fn ($key) => substr($key, strlen($prefix)));

        $school = $covered('customer.school_');
        foreach (array_diff((new \App\Models\School)->getFillable(), ['logo_path']) as $column) {
            $this->assertTrue($school->contains($column),
                "schools.{$column} has no document template field");
        }

        $program = $covered('program_1.');
        foreach (array_diff((new \App\Models\Program)->getFillable(), ['price_3_4', 'price_5_6', 'is_active', 'contract_template_id']) as $column) {
            $this->assertTrue($program->contains($column), "programs.{$column} has no document template field");
        }

        $bundle = $covered('bundle_1.');
        foreach (array_diff((new \App\Models\Bundle)->getFillable(), ['price', 'price_3_4', 'price_5_6', 'is_active', 'is_subscription_type', 'contract_template_id']) as $column) {
            $this->assertTrue($bundle->contains($column), "bundles.{$column} has no document template field");
        }

        $deal = $covered('deal.');
        $dealColumns = array_diff(\Illuminate\Support\Facades\Schema::getColumnListing('deals'), [
            'id', 'customer_id', 'version', 'created_at', 'updated_at',
            // Internal: whether the deal still needs handling (2026-11-30) — nothing for a document.
            'is_past_deal',
            // The sold items and their prices — deal.items / deal.program_name / deal.list_price.
            'program_id', 'bundle_id', 'program_price_snapshot', 'bundle_price_snapshot', 'program_name_snapshot', 'bundle_name_snapshot',
        ]);
        foreach ($dealColumns as $column) {
            $this->assertTrue($deal->contains(preg_replace('/_id$/', '', $column)), "deals.{$column} has no document template field");
        }
    }

    /**
     * Template content is now rendered as raw HTML everywhere ({!! !!}) so
     * the rich-text editor's bold/italic/underline/font-size actually show
     * up — which makes DocumentTemplate::renderContent() the one place that
     * MUST escape a submitted field value: a free-text field on the public
     * sign form (⚡document-sign.blade.php, no auth) is filled in by the
     * customer, not staff, so a value like "<script>" must never reach the
     * page as live HTML (stored XSS shown back on both the customer's own
     * page and staff's ⚡document-view.blade.php).
     */
    public function test_rendering_content_escapes_a_submitted_field_value(): void
    {
        $deal = $this->createDeal();
        $template = $this->createTemplate('order_form', [
            ['name' => 'הערות', 'field_type' => 'free_text', 'is_required' => false],
        ]);
        $document = Document::generateFor($deal, $template);
        $field = $document->documentTemplate->fields->first();

        $document->submitFieldValues([$field->id => '<script>alert(1)</script>']);

        $this->assertStringNotContainsString('<script>', $document->rendered_content);
        $this->assertStringContainsString('&lt;script&gt;', $document->rendered_content);
    }

    /**
     * Template content itself (authored by staff via the rich-text editor)
     * is trusted and must render as real HTML, not escaped text.
     */
    public function test_rendering_content_preserves_staff_authored_html_formatting(): void
    {
        $template = DocumentTemplate::create([
            'document_type' => 'quote',
            'name' => 'תבנית מעוצבת '.random_int(1, 999999),
            'content' => 'שלום <b>יקרים</b>, <i>בברכה</i> <span style="font-size:18px">גדול</span>',
            'is_active' => true,
        ]);

        $this->assertSame(
            'שלום <b>יקרים</b>, <i>בברכה</i> <span style="font-size:18px">גדול</span>',
            $template->renderContent(),
        );
    }

    /**
     * documents.pdf (resources/views/documents/pdf.blade.php) has no
     * interactive input the way the online form does — an empty field gets
     * a blank line to fill by hand instead of the on-screen "[field name]"
     * bracket.
     */
    public function test_print_friendly_content_leaves_a_blank_line_for_an_empty_field(): void
    {
        $deal = $this->createDeal();
        $template = $this->createTemplate('order_form', [
            ['name' => 'כתובת למשלוח', 'field_type' => 'free_text', 'is_required' => false],
        ]);

        $document = Document::generateFor($deal, $template);

        $this->assertStringContainsString('תוכן בדיקה: '.str_repeat('_', 24), $document->printFriendlyContent());
        $this->assertStringNotContainsString('כתובת למשלוח', $document->printFriendlyContent());
        $this->assertStringNotContainsString('[כתובת למשלוח]', $document->printFriendlyContent());
    }

    public function test_print_friendly_content_fills_an_empty_linked_field_from_the_live_customer_card(): void
    {
        $deal = $this->createDeal();
        $template = $this->createTemplate('order_form', [
            ['name' => 'כתובת בית הספר', 'field_type' => 'linked', 'linked_field' => 'customer.school_address', 'is_required' => false],
        ]);
        $document = Document::generateFor($deal, $template);

        $deal->customer->school->update(['address' => 'רחוב חדש 7']);

        $this->assertStringContainsString('רחוב חדש 7', $document->fresh()->printFriendlyContent());
    }

    public function test_print_friendly_content_shows_a_filled_fields_actual_value(): void
    {
        $deal = $this->createDeal();
        $template = $this->createTemplate('order_form', [
            ['name' => 'כתובת למשלוח', 'field_type' => 'free_text', 'is_required' => false],
        ]);

        $document = Document::generateFor($deal, $template);
        $field = $document->documentTemplate->fields->first();
        $document->submitFieldValues([$field->id => 'רחוב הרצל 1, תל אביב']);

        $this->assertStringContainsString('רחוב הרצל 1, תל אביב', $document->printFriendlyContent());
        $this->assertStringNotContainsString(str_repeat('_', 24), $document->printFriendlyContent());
    }

    public function test_required_field_left_empty_is_rejected(): void
    {
        $deal = $this->createDeal();
        $template = $this->createTemplate('order_form', [
            ['name' => 'שם בית הספר', 'field_type' => 'linked', 'linked_field' => 'customer.school_name', 'is_required' => true],
        ]);

        $document = Document::generateFor($deal, $template);
        $field = $document->documentTemplate->fields->first();

        $this->expectException(RuntimeException::class);
        $document->submitFieldValues([$field->id => '']);
    }

    /**
     * FR-4.13 — a contract auto-fills from the immediately preceding order
     * form's captured field values, matched by the same linked_field key.
     */
    public function test_contract_autofills_from_preceding_order_forms_captured_values(): void
    {
        $deal = $this->createDeal();
        $orderFormTemplate = $this->createTemplate('order_form', [
            ['name' => 'כתובת בית הספר', 'field_type' => 'linked', 'linked_field' => 'customer.school_address', 'is_required' => false],
        ]);
        $contractTemplate = $this->createTemplate('contract', [
            ['name' => 'כתובת', 'field_type' => 'linked', 'linked_field' => 'customer.school_address', 'is_required' => false],
        ]);

        $orderForm = Document::generateFor($deal, $orderFormTemplate);
        $orderFormField = $orderForm->documentTemplate->fields->first();
        $orderForm->submitFieldValues([$orderFormField->id => 'כתובת שנמסרה בטופס ההזמנה']);
        $orderForm->markReceived();

        $contract = Document::generateFor($deal, $contractTemplate);
        $contractField = $contract->documentTemplate->fields->first();

        $this->assertSame('כתובת שנמסרה בטופס ההזמנה', $contract->field_values[$contractField->id]['value']);
        $this->assertStringContainsString('כתובת שנמסרה בטופס ההזמנה', $contract->rendered_content);
    }

    // ----- no delete route / no deletion convention -----

    public function test_there_is_no_delete_route_for_documents_or_templates(): void
    {
        foreach (app('router')->getRoutes() as $route) {
            $uri = strtolower($route->uri());
            if (str_contains($uri, 'document')) {
                $this->assertNotContains('DELETE', $route->methods(), "Unexpected DELETE route: {$uri}");
            }
        }
    }

    public function test_deactivating_a_template_never_deletes_it(): void
    {
        $template = $this->createTemplate('quote');

        Livewire::actingAs($this->owner)->test('document-templates')
            ->call('toggleTemplate', $template->id);

        $this->assertDatabaseHas('document_templates', ['id' => $template->id, 'is_active' => false]);
    }

    public function test_ensuring_a_linked_field_creates_it_and_returns_its_token(): void
    {
        $template = $this->createTemplate('order_form');

        $component = Livewire::actingAs($this->owner)->test('document-templates')
            ->call('editTemplate', $template->id);

        $token = $component->instance()->ensureLinkedField('customer.school_name', app(\App\Services\ActivityLogger::class));

        $this->assertSame('{{שם_בית_הספר}}', $token);

        $field = $template->fields()->where('linked_field', 'customer.school_name')->first();
        $this->assertNotNull($field);
        $this->assertSame('linked', $field->field_type);
        $this->assertSame('שם בית הספר', $field->name);
    }

    public function test_ensuring_the_same_linked_field_twice_reuses_the_existing_field(): void
    {
        $template = $this->createTemplate('order_form');

        $component = Livewire::actingAs($this->owner)->test('document-templates')
            ->call('editTemplate', $template->id);

        $component->instance()->ensureLinkedField('customer.school_name', app(\App\Services\ActivityLogger::class));
        $component->instance()->ensureLinkedField('customer.school_name', app(\App\Services\ActivityLogger::class));

        $this->assertSame(1, $template->fields()->where('linked_field', 'customer.school_name')->count());
    }

    public function test_ensuring_a_linked_field_without_an_active_edit_does_nothing(): void
    {
        $template = $this->createTemplate('order_form');

        $component = Livewire::actingAs($this->owner)->test('document-templates');
        $token = $component->instance()->ensureLinkedField('customer.school_name', app(\App\Services\ActivityLogger::class));

        $this->assertNull($token);
        $this->assertSame(0, $template->fields()->count());
    }

    public function test_ensuring_a_deal_field_via_the_quick_picker_creates_it(): void
    {
        $template = $this->createTemplate('order_form');

        $component = Livewire::actingAs($this->owner)->test('document-templates')
            ->call('editTemplate', $template->id);

        $token = $component->instance()->ensureLinkedField('deal.agreed_amount', app(\App\Services\ActivityLogger::class));

        $this->assertNotNull($token);
        $this->assertDatabaseHas('document_template_fields', ['document_template_id' => $template->id, 'linked_field' => 'deal.agreed_amount']);
    }

    public function test_the_quick_picker_search_filters_to_matching_fields(): void
    {
        $component = Livewire::actingAs($this->owner)->test('document-templates')
            ->set('linkedFieldSearch', 'טלפון');

        $options = $component->instance()->linkedFieldPickerOptions();

        $this->assertArrayHasKey('customer.school_phone', $options);
        $this->assertArrayHasKey('contact_primary.phone', $options);
        $this->assertArrayNotHasKey('customer.school_name', $options);
        $this->assertArrayNotHasKey('deal.agreed_amount', $options);
    }

    // ----- Livewire screens render real data -----

    public function test_document_view_page_renders_real_document_data(): void
    {
        $document = $this->generateQuote($this->createDeal());

        $response = $this->actingAs($this->owner)->get("/documents/{$document->id}");

        $response->assertOk();
    }

    public function test_document_templates_page_renders_seeded_data(): void
    {
        $template = $this->createTemplate('quote');

        $this->actingAs($this->owner)->get('/document-templates')->assertRedirect(route('settings', ['tab' => 'document-templates']));

        $response = $this->actingAs($this->owner)->get('/settings?tab=document-templates');

        $response->assertOk();
        $response->assertSee($template->name);
    }

    public function test_deal_detail_page_shows_documents_section(): void
    {
        $deal = $this->createDeal();
        $this->generateQuote($deal);

        $response = $this->actingAs($this->owner)->get("/deals/{$deal->id}");

        $response->assertOk();
    }

    // ----- manually marking a PDF-sent document as signed (⚡deal-detail.blade.php) -----

    public function test_marking_a_pdf_sent_document_signed_confirms_it(): void
    {
        $deal = $this->createDeal();
        $document = Document::generateFor($deal, $this->createTemplate('order_form'));
        $document->update(['sent_at' => now(), 'format' => 'pdf']);

        Livewire::actingAs($this->owner)->test('deal-detail', ['deal' => $deal])
            ->call('markDocumentSigned', $document->id);

        $document->refresh();
        $this->assertNotNull($document->confirmed_at);
        $this->assertNotNull($document->received_at);
    }

    public function test_marking_a_digitally_sent_document_signed_is_not_offered(): void
    {
        $deal = $this->createDeal();
        $document = $this->generateQuote($deal);
        $document->update(['sent_at' => now(), 'format' => 'digital']);

        $response = $this->actingAs($this->owner)->get("/deals/{$deal->id}");

        $response->assertOk()->assertDontSee('סמן כנחתם');
    }

    public function test_marking_a_document_signed_requires_a_document_belonging_to_the_deal(): void
    {
        $deal = $this->createDeal();
        $otherDeal = $this->createDeal();
        $document = Document::generateFor($otherDeal, $this->createTemplate('quote'));
        $document->update(['sent_at' => now(), 'format' => 'pdf']);

        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

        Livewire::actingAs($this->owner)->test('deal-detail', ['deal' => $deal])
            ->call('markDocumentSigned', $document->id);
    }

    public function test_document_print_view_renders(): void
    {
        $document = $this->generateInvoice($this->signedContractDeal());
        $document->addLine('שורה לדוגמה', 100);

        $response = $this->actingAs($this->owner)->get("/documents/{$document->id}/print");

        $response->assertOk();
        $response->assertSee('שורה לדוגמה');
    }

    // ----- helpers -----

    public function test_the_document_email_preview_has_no_working_sign_link_and_the_pdf_attached(): void
    {
        $quote = $this->generateQuote($this->createDeal());
        $component = Livewire::actingAs($this->owner)->test('document-view', ['document' => $quote])
            ->set('workingRecipients', [['contact_id' => null, 'name' => 'רחל כהן', 'email' => 'rachel@example.com']]);

        $preview = $component->call('previewEmail')->assertDispatched('open-modal', name: 'email-preview')->get('emailPreview');
        $this->assertStringContainsString('שלום רחל כהן', $preview['html']);
        $this->assertStringContainsString('לצפייה במסמך, מילוי פרטים ואישור מקוון', $preview['html']);
        $this->assertStringNotContainsString('signature=', $preview['html']);
        $this->assertCount(1, $preview['attachments']);
        $this->assertNotNull(Document::verifySmoveAttachmentToken(basename($preview['attachments'][0]['url'])));
        $this->assertNull($quote->fresh()->sent_at);
    }

    public function test_the_document_email_is_its_settings_template(): void
    {
        EmailTemplate::where('template_type', EmailTemplate::DOCUMENT_SEND)->update([
            'subject' => '{{סוג_המסמך}} עבור {{שם_בית_הספר}}',
            'content' => "היי {{שם_הנמען}}\n{{כפתור_המסמך}}\nתודה רבה",
        ]);
        $quote = $this->generateQuote($this->createDeal());
        $message = $quote->emailMessage('רחל כהן');

        $this->assertSame('הצעת מחיר עבור '.$quote->partyName(), $message->subject);
        $this->assertStringContainsString('היי רחל כהן', $message->html);
        $this->assertLessThan(strpos($message->html, 'תודה רבה'), strpos($message->html, e($quote->signUrl())));
        $this->assertCount(1, $message->attachments);
    }

    /** 2026-10-27: one email — the online form button with the PDF attached, and no "request a PDF" button. */
    public function test_a_document_email_has_the_form_link_and_the_pdf_attached(): void
    {
        $quote = $this->generateQuote($this->createDeal());
        $message = $quote->emailMessage('רחל כהן');

        $this->assertStringContainsString('לצפייה במסמך, מילוי פרטים ואישור מקוון', $message->html);
        $this->assertStringContainsString(e($quote->signUrl()), $message->html);
        $this->assertStringNotContainsString('חסומה', $message->html);
        $this->assertStringNotContainsString('/email-pdf', $message->html);
        $this->assertCount(1, $message->attachments);
        $this->assertSame('הצעת מחיר.pdf', $message->attachments[0]['name']);
        $this->assertNotNull(Document::verifySmoveAttachmentToken(basename($message->attachments[0]['url'])));
    }

    public function test_sending_from_the_document_screen_sends_the_form_and_the_pdf(): void
    {
        $quote = $this->generateQuote($this->createDeal());

        Livewire::actingAs($this->owner)->test('document-view', ['document' => $quote])
            ->assertDontSee('שליחה כ-PDF')
            ->set('workingRecipients', [['contact_id' => null, 'name' => 'רחל כהן', 'email' => 'rachel@example.com']])
            ->call('send', Document::FORMAT_FORM_AND_PDF)
            ->assertSet('sendError', null);

        $this->assertNotNull($quote->fresh()->sent_at);
        $this->assertSame(Document::FORMAT_FORM_AND_PDF, $quote->fresh()->format);
    }

    /** It went out with a PDF too, so it may come back signed on paper. */
    public function test_a_document_sent_as_form_and_pdf_can_be_marked_signed(): void
    {
        $deal = $this->createDeal();
        $document = $this->generateQuote($deal);
        $document->update(['sent_at' => now(), 'format' => Document::FORMAT_FORM_AND_PDF]);

        $this->actingAs($this->owner)->get("/deals/{$deal->id}")
            ->assertOk()->assertSee('סמן כנחתם')->assertSee('טופס מקוון + PDF');
    }

    /** 2026-12-02: an empty note shows nothing — no "[name]", no blank line, nothing to fill in. */
    public function test_an_empty_notes_field_shows_nothing(): void
    {
        $deal = $this->createDeal();
        $template = $this->createTemplate('order_form', [
            ['name' => 'הערות', 'field_type' => 'linked', 'linked_field' => 'deal.special_request', 'is_required' => true],
            ['name' => 'הערות לקוחה', 'field_type' => 'linked', 'linked_field' => 'customer.school_notes'],
            ['name' => 'שם איש קשר', 'field_type' => 'manual'],
        ]);
        $template->update(['content' => 'א{{הערות}}ב ג{{הערות_לקוחה}}ד {{שם_איש_קשר}}']);
        $template->refresh();
        $document = Document::generateFor($deal, $template);
        $this->assertStringContainsString('אב גד', $document->rendered_content);
        $this->assertStringContainsString('[שם איש קשר]', $document->rendered_content);
        $this->assertStringContainsString('אב גד', $document->printFriendlyContent());

        $form = Livewire::test('document-sign', ['document' => $document])->instance()->formContent();
        $this->assertStringContainsString('אב גד', $form);
        $this->assertSame(1, substr_count($form, '<input'));

        // A required note left empty doesn't block confirming.
        $document->confirm([], app(\App\Services\ActivityLogger::class));
        $this->assertNotNull($document->fresh()->confirmed_at);

        // Filled in, it shows; the template manager's preview still shows the field's name.
        $deal->update(['special_request' => 'להביא מקרן']);
        $this->assertStringContainsString('אלהביא מקרןב', Document::generateFor($deal->fresh(), $template)->rendered_content);
        $this->assertStringContainsString('[הערות]', $template->renderContent());
    }

    private function createDeal(): Deal
    {
        $customer = $this->createCustomer();
        $program = Program::create([
            'name' => 'תוכנית בדיקת מסמכים '.random_int(1, 999999),
            'price' => 400, 'is_premium' => false, 'is_subscription_type' => false, 'is_active' => true,
        ]);

        return Deal::createForCustomer($customer, $program, null);
    }

    private function signedContractDeal(): Deal
    {
        $deal = $this->createDeal();

        $orderForm = Document::generateFor($deal, $this->createTemplate('order_form'));
        $orderForm->markReceived();

        $contract = Document::generateFor($deal, $this->createTemplate('contract'));
        $contract->markSigned();

        return $deal;
    }

    private function generateQuote(Deal $deal): Document
    {
        return Document::generateFor($deal, $this->createTemplate('quote'));
    }

    private function generateInvoice(Deal $deal): Document
    {
        return Document::generateFor($deal, $this->createTemplate('invoice'), 'digital', $this->createBusinessEntity()->id);
    }

    private function createCustomer(): Customer
    {
        $status = StatusDefinition::firstOrCreate(
            ['scope' => 'lead', 'name' => Lead::NEW_STATUS_NAME],
            ['is_active' => true, 'sort_order' => 1],
        );

        $school = School::create(['name' => 'בית ספר לבדיקת מסמכים '.random_int(1, 999999)]);

        $lead = Lead::create([
            'school_id' => $school->id,
            'assigned_user_id' => $this->owner->id,
            'status_id' => $status->id,
            'email' => 'lead'.random_int(1, 999999).'@example.com',
            'phone' => '050-'.random_int(1000000, 9999999),
        ]);

        $customer = $lead->convertToCustomer(app(\App\Services\ActivityLogger::class));
        // These fixtures add their own contacts — drop the primary one conversion opens from the lead's details.
        $customer->contacts()->forceDelete();

        return $customer;
    }

    private function createTemplate(string $documentType, array $fields = []): DocumentTemplate
    {
        $template = DocumentTemplate::create([
            'document_type' => $documentType,
            'name' => ucfirst($documentType).' תבנית בדיקה '.random_int(1, 999999),
            'content' => 'תוכן בדיקה עבור '.$documentType,
            'is_active' => true,
        ]);

        foreach ($fields as $index => $field) {
            $template->fields()->create(array_merge($field, ['sort_order' => $index + 1]));
        }

        if (! empty($fields)) {
            // Content must reference each field's placeholder token for
            // renderContent()/FR-4.14 tests to have something to substitute.
            $tokens = collect($template->fields)->map(fn ($f) => $f->placeholderToken())->implode(' ');
            $template->update(['content' => 'תוכן בדיקה: '.$tokens]);
        }

        return $template;
    }

    private function createBusinessEntity(bool $isActive = true): BusinessEntity
    {
        return BusinessEntity::create([
            'name' => 'עוסק לבדיקה '.random_int(1, 999999),
            'classification' => 'עוסק פטור',
            'company_number' => (string) random_int(100000000, 999999999),
            'email' => 'business'.random_int(1, 999999).'@example.com',
            'phone' => '03-0000000',
            'is_active' => $isActive,
        ]);
    }
}
