<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Document;
use App\Models\ExternalIntegrationSetting;
use App\Models\ExternalOperation;
use App\Models\DocumentTemplate;
use App\Models\Lead;
use App\Models\LeadInteraction;
use App\Models\Program;
use App\Models\Role;
use App\Models\School;
use App\Models\StatusDefinition;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Integrations\ExternalOperationRunner;
use App\Services\Integrations\SmoveClient;
use App\Services\Integrations\SummitClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * A school that is already a customer asks about a new program — e.g. a camp
 * coordinator who isn't the regular one (business owner's call, 2026-11-30):
 * after the user confirms, a lead is opened again for tracking, and its data
 * joins the existing customer card only on the quote's confirmation or a
 * manual join. When it adds data the card didn't have, the order form and
 * contract wait for the user's approval.
 */
class ReturningCustomerLeadTest extends TestCase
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

    public function test_a_lead_for_an_existing_customer_asks_first_then_opens_a_returning_lead(): void
    {
        $customer = $this->createCustomer();

        $page = Livewire::actingAs($this->owner)->test('leads')
            ->set('newSchoolName', $customer->school->name)
            ->set('newEmail', 'camp@example.com')
            ->set('newPhone', '052-1234567')
            ->call('addLead')
            ->assertSet('returningCustomerId', $customer->id)
            ->assertSee('האם מדובר בתהליך רכישה של תוכנית חדשה ללקוחה קיימת?');

        $this->assertSame(1, Lead::count());

        $page->call('confirmReturningCustomer')->assertRedirect();

        $lead = Lead::where('returning_customer_id', $customer->id)->sole();
        $this->assertSame($customer->school_id, $lead->school_id);
        $this->assertNull($lead->converted_at);
        $this->assertSame('camp@example.com', $lead->email);
        $this->assertSame(1, Customer::count());
        $this->assertTrue($lead->isOpenReturningLead());

        // A second inquiry while it's open is logged on it, no new lead.
        Livewire::actingAs($this->owner)->test('leads')
            ->set('newSchoolName', $customer->school->name)
            ->set('newEmail', 'again@example.com')
            ->set('newPhone', '052-7654321')
            ->call('addLead')
            ->assertSet('returningCustomerId', null)
            ->assertSet('leadError', fn ($error) => str_contains((string) $error, 'קיים כבר ליד'));

        $this->assertSame(2, Lead::count());
    }

    public function test_declining_only_logs_a_repeat_inquiry(): void
    {
        $customer = $this->createCustomer();

        Livewire::actingAs($this->owner)->test('leads')
            ->set('newSchoolName', $customer->school->name)
            ->set('newEmail', 'camp@example.com')
            ->set('newPhone', '052-1234567')
            ->call('addLead')
            ->call('declineReturningCustomer');

        $this->assertSame(1, Lead::count());
        $this->assertTrue(ActivityLog::where('activity_type', 'lead.repeat_inquiry')->where('customer_id', $customer->id)->exists());
    }

    public function test_the_returning_lead_card_is_open_and_its_data_joins_the_customer_only_when_joined(): void
    {
        $customer = $this->createCustomer();
        $regular = $customer->contacts()->sole();
        $lead = $this->openReturningLead($customer);

        $card = Livewire::actingAs($this->owner)->test('lead-detail', ['lead' => $lead])
            ->assertSee('צירוף לכרטיס הלקוחה')
            ->set('contactName', 'שרה רכזת קייטנה')
            ->set('contactEmail', 'sara.camp@example.com')
            ->call('addContact')
            ->assertHasNoErrors()
            ->set('interactionType', 'שיחה')
            ->call('addInteraction')
            ->assertHasNoErrors();

        // The customer card's own contact can't be changed from the lead card.
        try {
            $card->call('editContact', $regular->id);
            $this->fail('editing the customer card contact should be refused');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
        }

        $camp = Contact::where('email', 'sara.camp@example.com')->sole();
        $this->assertNull($camp->customer_id);
        $this->assertSame([$regular->id], $customer->contacts()->pluck('id')->all());

        Livewire::actingAs($this->owner)->test('lead-detail', ['lead' => $lead->fresh()])
            ->call('convertToCustomer')
            ->assertRedirect(route('customer-detail', $customer));

        $this->assertSame(1, Customer::count());
        $this->assertNotNull($lead->fresh()->converted_at);
        $this->assertSame($customer->id, $camp->fresh()->customer_id);
        // The lead's own email/phone weren't on any contact: they join as a contact too.
        $this->assertTrue($customer->contacts()->where('email', $lead->email)->where('phone', $lead->phone)->exists());
        $this->assertTrue($regular->fresh()->is_primary);
        $this->assertSame($customer->id, $lead->fresh()->convertedCustomer()->id);

        // The customer card shows the returning lead's history.
        $customerCard = Livewire::actingAs($this->owner)->test('customer-detail', ['customer' => $customer]);
        $this->assertSame([LeadInteraction::where('lead_id', $lead->id)->value('id')], $customerCard->instance()->interactions->pluck('id')->all());
    }

    public function test_the_returning_lead_shows_only_its_own_contact_details(): void
    {
        $customer = $this->createCustomer();
        $customer->school->update(['phone' => '03-9999999', 'email' => 'school@example.com', 'city' => 'חיפה', 'address' => 'הרצל 1']);
        $lead = $this->openReturningLead($customer);

        $assertOwnDetailsOnly = fn (Lead $lead) => Livewire::actingAs($this->owner)->test('lead-detail', ['lead' => $lead])
            ->assertSee('camp@example.com')->assertSee('052-1234567')
            ->assertDontSee('רכזת קבועה')->assertDontSee('050-1111111')
            ->assertDontSee('school@example.com')->assertDontSee('03-9999999')->assertDontSee('הרצל 1');

        $assertOwnDetailsOnly($lead)
            ->set('contactName', 'שרה רכזת קייטנה')->call('addContact')->assertHasNoErrors()
            ->assertSee('שרה רכזת קייטנה');

        // The leads list too, and the customer's original lead doesn't pick up the new contact.
        Livewire::actingAs($this->owner)->test('leads')->assertSee('שרה רכזת קייטנה')->assertDontSee('רכזת קבועה');
        Livewire::actingAs($this->owner)->test('lead-detail', ['lead' => $customer->lead])
            ->assertSee('רכזת קבועה')->assertDontSee('שרה רכזת קייטנה');

        $lead->fresh()->convertToCustomer(app(ActivityLogger::class));

        // Joined: the customer has them all, the lead card still only its own.
        $this->assertEqualsCanonicalizing(['רכזת קבועה', 'שרה רכזת קייטנה', ''], $customer->contacts()->pluck('name')->all());
        $assertOwnDetailsOnly($lead->fresh())->assertSee('שרה רכזת קייטנה');
    }

    public function test_the_contact_named_in_the_new_lead_window_is_saved_on_the_lead_and_joins_the_customer(): void
    {
        $customer = $this->createCustomer();
        $lead = $this->openNamedLeadFromWindow($customer, 'שרה רכזת קייטנה', 'camp@example.com', '052-1234567');

        $contact = $lead->cardContacts()->sole();
        $this->assertSame(['שרה רכזת קייטנה', 'camp@example.com', '052-1234567', null, false],
            [$contact->name, $contact->email, $contact->phone, $contact->customer_id, $contact->is_primary]);

        $lead->convertToCustomer(app(ActivityLogger::class));

        $this->assertEqualsCanonicalizing(['רכזת קבועה', 'שרה רכזת קייטנה'], $customer->contacts()->pluck('name')->all());
        $this->assertSame('רכזת קבועה', $customer->contacts()->where('is_primary', true)->sole()->name);
    }

    public function test_a_contact_the_customer_already_has_is_not_added_twice(): void
    {
        $customer = $this->createCustomer();
        $lead = $this->openNamedLeadFromWindow($customer, 'רכזת קבועה', 'Regular@example.com', '0501111111');

        $this->assertSame([], $lead->newDataForCustomer());
        $lead->convertToCustomer(app(ActivityLogger::class));

        $this->assertSame(1, $customer->contacts()->count());
        $this->assertSame(1, $lead->fresh()->cardContacts()->count());
    }

    public function test_an_ordinary_new_lead_saves_its_contact_name_and_needs_a_school_for_it(): void
    {
        $page = Livewire::actingAs($this->owner)->test('leads')
            ->set('newContactName', 'רחל')->set('newEmail', 'rachel@example.com')->set('newPhone', '052-1234567')
            ->call('addLead')->assertHasErrors('newSchoolName');
        $this->assertSame(0, Lead::count());

        $page->set('newSchoolName', 'בית ספר חדש לגמרי')->call('addLead')->assertHasNoErrors()->assertSet('newContactName', '');

        $contact = Lead::sole()->cardContacts()->sole();
        $this->assertSame(['רחל', 'rachel@example.com', true, null], [$contact->name, $contact->email, $contact->is_primary, $contact->lead_id]);
    }

    private function openNamedLeadFromWindow(Customer $customer, string $name, string $email, string $phone): Lead
    {
        Livewire::actingAs($this->owner)->test('leads')
            ->set('newContactName', $name)->set('newSchoolName', $customer->school->name)
            ->set('newEmail', $email)->set('newPhone', $phone)
            ->call('addLead')->call('confirmReturningCustomer')->assertRedirect();

        return Lead::where('returning_customer_id', $customer->id)->sole();
    }

    public function test_the_customer_card_links_to_the_open_returning_lead(): void
    {
        $customer = $this->createCustomer();
        $lead = $this->openReturningLead($customer);

        Livewire::actingAs($this->owner)->test('customer-detail', ['customer' => $customer])
            ->assertSee('ליד פתוח — רכישה חדשה')
            ->assertSee(route('lead-detail', $lead));
    }

    public function test_with_new_data_the_confirmed_quote_holds_the_order_form_and_contract_until_approved(): void
    {
        $sent = $this->captureSmoveSends();
        $customer = $this->createCustomer();
        $lead = $this->openReturningLead($customer);
        Contact::create(['school_id' => $lead->school_id, 'lead_id' => $lead->id, 'name' => 'שרה רכזת קייטנה', 'email' => 'sara.camp@example.com']);
        $program = Program::create(['name' => 'תוכנית קייטנה', 'price' => 800, 'is_premium' => false, 'is_subscription_type' => false, 'is_active' => true]);
        $this->createTemplate('order_form');
        $this->createTemplate('contract');

        $quote = Document::generateForLead($lead, $this->createTemplate('quote'), $program, null);
        // The quote goes to whoever this inquiry came from, not to the regular coordinator.
        $this->assertSame(['sara.camp@example.com'], $quote->defaultRecipients()->pluck('email')->all());
        $this->send($quote);
        $sent->exchangeArray([]);

        Livewire::test('document-sign', ['document' => $quote])->call('confirm');

        $quote->refresh();
        $deal = $quote->deal;
        $this->assertSame($customer->id, $deal->customer_id);
        $this->assertSame(1, Customer::count());
        $this->assertTrue($quote->isAwaitingDataApproval());
        $this->assertCount(0, $sent);
        $this->assertFalse($deal->documents()->where('document_type', 'order_form')->exists());
        $this->assertSame($customer->id, Contact::where('email', 'sara.camp@example.com')->value('customer_id'));

        Livewire::actingAs($this->owner)->test('home')->assertSee('ממתינים לאישור בכרטיס העסקה');

        Livewire::actingAs($this->owner)->test('deal-detail', ['deal' => $deal])
            ->assertSee('טופס ההזמנה והחוזה ממתינים לאישור')
            ->assertSee('שרה רכזת קייטנה')
            ->call('approveCustomerDataAndSend')
            ->assertDontSee('טופס ההזמנה והחוזה ממתינים לאישור');

        $this->assertFalse($quote->fresh()->isAwaitingDataApproval());
        $this->assertTrue($quote->fresh()->lead_offer['follow_up_sent']);
        $this->assertNotNull($deal->documents()->where('document_type', 'order_form')->sole()->sent_at);
        $this->assertCount(1, $sent);
        $this->assertSame('sara.camp@example.com', $sent[0][0][0]['email']);
    }

    public function test_with_nothing_new_the_order_form_and_contract_go_out_at_once(): void
    {
        $sent = $this->captureSmoveSends();
        $customer = $this->createCustomer();
        $regular = $customer->contacts()->sole();
        $lead = $this->openReturningLead($customer, $regular->email, $regular->phone);
        $program = Program::create(['name' => 'תוכנית נוספת', 'price' => 800, 'is_premium' => false, 'is_subscription_type' => false, 'is_active' => true]);
        $this->createTemplate('order_form');
        $this->createTemplate('contract');
        $quote = Document::generateForLead($lead, $this->createTemplate('quote'), $program, null);
        $this->send($quote);
        $sent->exchangeArray([]);

        $quote->confirm([], app(ActivityLogger::class));

        $this->assertFalse($quote->fresh()->isAwaitingDataApproval());
        $this->assertTrue($quote->fresh()->lead_offer['follow_up_sent']);
        $this->assertCount(1, $sent);
        $this->assertSame(1, $customer->contacts()->count());
    }

    public function test_a_joined_returning_lead_gets_no_new_quote(): void
    {
        $customer = $this->createCustomer();
        $lead = $this->openReturningLead($customer);
        $lead->convertToCustomer(app(ActivityLogger::class));

        $this->expectException(\RuntimeException::class);
        Document::generateForLead($lead->fresh(), $this->createTemplate('quote'), Program::create(['name' => 'x', 'price' => 1, 'is_premium' => false, 'is_subscription_type' => false, 'is_active' => true]), null);
    }

    public function test_contacts_added_on_the_lead_join_smove_when_it_joins_the_customer(): void
    {
        $customer = $this->createCustomer();
        $lead = $this->openReturningLead($customer);
        $this->addLeadContact($lead, 'new@example.com');
        $this->addLeadContact($lead, 'known@example.com');
        $this->addLeadContact($lead, 'books@example.com', accounting: true);
        $this->fakeSmove(list: [['id' => 7, 'email' => 'known@example.com', 'canReceiveEmails' => true]]);

        $this->assertSame([], $this->smoveJoins());

        $lead->convertToCustomer(app(ActivityLogger::class));

        // The lead's own address (now a nameless contact) joins too; one already on the list is only linked.
        $this->assertEqualsCanonicalizing(['new@example.com', 'camp@example.com'], $this->smoveJoins());
        $this->assertSame(42, (int) Contact::where('email', 'new@example.com')->value('smove_contact_id'));
        $this->assertSame(7, (int) Contact::where('email', 'known@example.com')->value('smove_contact_id'));
        $this->assertNull(Contact::where('email', 'books@example.com')->value('smove_contact_id'));
    }

    public function test_an_unreachable_smove_never_stops_the_lead_from_joining_and_is_recorded(): void
    {
        $customer = $this->createCustomer();
        $lead = $this->openReturningLead($customer, 'regular@example.com', '050-1111111');
        $this->addLeadContact($lead, 'new@example.com');
        $this->fakeSmove(status: 500);
        $failed = fn () => ExternalOperation::where('operation_type', 'mailing_list_join')->where('status', ExternalOperation::STATUS_FAILED)->count();
        $before = $failed();

        $lead->convertToCustomer(app(ActivityLogger::class));

        $this->assertNotNull($lead->fresh()->converted_at);
        $this->assertSame($customer->id, Contact::where('email', 'new@example.com')->value('customer_id'));
        $this->assertSame([], $this->smoveJoins());
        $this->assertSame($before + 1, $failed());
    }

    // ----- helpers -----

    private function addLeadContact(Lead $lead, string $email, bool $accounting = false): Contact
    {
        return Contact::create([
            'school_id' => $lead->school_id, 'lead_id' => $lead->id, 'name' => "איש קשר {$email}",
            'email' => $email, 'is_accounting_contact' => $accounting,
        ]);
    }

    private function fakeSmove(array $list = [], int $status = 200): void
    {
        ExternalIntegrationSetting::updateOrCreate(['system' => 'smove'], ['is_active' => true, 'settings' => ['api_key' => 'x', 'list_id' => 111]]);

        Http::fake(function ($request) use ($list, $status) {
            if ($request->method() !== 'GET') {
                return Http::response(['id' => 42], $status);
            }

            $email = $request->data()['q.email.like'] ?? null;

            return Http::response(str_contains($request->url(), '/Lists/') ? $list : array_values(array_filter($list, fn ($c) => $c['email'] === $email)), $status);
        });
    }

    private function smoveJoins(): array
    {
        return Http::recorded(fn ($request) => $request->method() === 'POST' && str_contains($request->url(), '/Contacts'))
            ->map(fn ($pair) => mb_strtolower($pair[0]->data()['email']))->values()->all();
    }

    public function test_the_returning_lead_card_warns_about_a_program_the_customer_already_bought(): void
    {
        $customer = $this->createCustomer();
        $bought = Program::create(['name' => 'תוכנית שכבר נרכשה', 'price' => 400, 'is_active' => true]);
        $fresh = Program::create(['name' => 'תוכנית חדשה ללקוחה', 'price' => 400, 'is_active' => true]);
        Deal::createForCustomer($customer, $bought, null);
        $lead = $this->openReturningLead($customer);

        Livewire::actingAs($this->owner)->test('lead-detail', ['lead' => $lead])
            ->set('itemToAttach', "program:{$fresh->id}")
            ->call('attachItem')
            ->assertDontSee('הלקוחה כבר רכשה בעבר')
            ->set('itemToAttach', "program:{$bought->id}")
            ->call('attachItem')
            ->assertSee('הלקוחה כבר רכשה בעבר: תוכנית שכבר נרכשה');

        // A brand-new lead (not a customer yet) is never warned.
        $this->assertSame([], Livewire::actingAs($this->owner)->test('lead-detail', ['lead' => $customer->lead])->get('interestsAlreadyPurchased'));
    }

    private function createCustomer(): Customer
    {
        $status = StatusDefinition::firstOrCreate(['scope' => 'lead', 'name' => Lead::NEW_STATUS_NAME], ['is_active' => true, 'sort_order' => 1]);
        $school = School::create(['name' => 'בית ספר חוזר '.random_int(1, 999999)]);
        Contact::create(['school_id' => $school->id, 'name' => 'רכזת קבועה', 'email' => 'regular@example.com', 'phone' => '050-1111111', 'is_primary' => true]);
        $lead = Lead::create([
            'school_id' => $school->id, 'status_id' => $status->id, 'assigned_user_id' => $this->owner->id,
            'email' => 'regular@example.com', 'phone' => '050-1111111',
        ]);

        return $lead->convertToCustomer(app(ActivityLogger::class))->load('school');
    }

    private function openReturningLead(Customer $customer, string $email = 'camp@example.com', string $phone = '052-1234567'): Lead
    {
        return Lead::openForReturningCustomer($customer, [
            'assigned_user_id' => $this->owner->id, 'email' => $email, 'phone' => $phone,
        ], app(ActivityLogger::class))->load('school');
    }

    private function captureSmoveSends(): \ArrayObject
    {
        $sent = new \ArrayObject;
        $this->partialMock(SmoveClient::class, function ($mock) use ($sent) {
            $mock->shouldReceive('send')->andReturnUsing(function (array $to, $message) use ($sent) {
                $sent[] = [$to, $message];

                return 'ref';
            });
        });

        return $sent;
    }

    private function send(Document $document): void
    {
        $document->sendTo(
            $document->defaultRecipients()->map(fn ($c) => ['contact_id' => $c->id, 'name' => $c->name, 'email' => $c->email])->all(),
            Document::FORMAT_FORM_AND_PDF,
            app(ActivityLogger::class), app(ExternalOperationRunner::class), app(SummitClient::class), app(SmoveClient::class),
        );
    }

    private function createTemplate(string $documentType): DocumentTemplate
    {
        return DocumentTemplate::create([
            'document_type' => $documentType,
            'name' => "תבנית {$documentType} ".random_int(1, 999999),
            'content' => 'תוכן בדיקה עבור '.$documentType,
            'is_active' => true,
        ]);
    }
}
