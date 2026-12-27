<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Customer;
use App\Models\ExternalIntegrationSetting;
use App\Models\ExternalOperation;
use App\Models\MailingList;
use App\Models\MailingMembership;
use App\Models\Role;
use App\Models\SmovePendingSync;
use App\Models\StatusDefinition;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\CustomerImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** Contacts added while Smove is down reach it once it's back (SmovePendingSync, smove:sync-pending). */
class SmovePendingSyncTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    /** 'up', 'timeout', or the [status, body] every request is answered with. */
    private string|array $smove = 'up';

    private array $list = [];

    private ?string $contactStatus = null;

    private int $requests = 0;

    /** @var list<array> */
    private array $posts = [];

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create(['name' => 'גישה מלאה', 'is_active' => true]);
        $role->permissions()->create(['resource' => '*', 'action' => '*', 'is_allowed' => true]);
        $this->owner = User::create(['name' => 'בעלת העסק', 'email' => 'owner@kapaim.test', 'password' => 'password', 'role_id' => $role->id, 'is_active' => true]);
        StatusDefinition::create(['scope' => 'customer', 'name' => 'פעילה', 'is_active' => true, 'sort_order' => 1]);
        ExternalIntegrationSetting::updateOrCreate(['system' => 'smove'], ['is_active' => true, 'settings' => ['api_key' => 'x', 'list_id' => 111]]);

        Http::fake(function ($request) {
            $this->requests++;

            if ($this->smove === 'timeout') {
                throw new ConnectionException('cURL error 28');
            }

            if (is_array($this->smove)) {
                return Http::response($this->smove[1], $this->smove[0]);
            }

            if (str_contains($request->url(), '/Lists/111/Contacts')) {
                return Http::response($this->list);
            }

            if (str_contains($request->url(), '/Contacts/status/')) {
                return $this->contactStatus ? Http::response(['status' => $this->contactStatus]) : Http::response('', 404);
            }

            if ($request->method() === 'GET') {
                return Http::response([]);
            }

            $this->posts[] = $request->data();

            return Http::response(['id' => 42]);
        });
    }

    private function customer(string $email = 'main@orot.test'): Customer
    {
        return app(CustomerImport::class)->createCustomer([
            'school' => ['name' => 'אורות'], 'status' => null, 'lead_source' => null, 'converted_at' => null,
            'contacts' => [['name' => 'ראשית', 'phone' => '0500000000', 'email' => $email, 'is_primary' => true, 'is_accounting_contact' => false]],
        ], $this->owner, app(ActivityLogger::class));
    }

    private function addContact(Customer $customer, string $email = 'New@orot.test')
    {
        return Livewire::actingAs($this->owner)->test('customer-detail', ['customer' => $customer->fresh()])
            ->set('contactName', 'יעל')->set('contactEmail', $email)->set('contactIsAccountingContact', false)
            ->call('addContact')->assertHasNoErrors();
    }

    private function sync(): void
    {
        $this->artisan('smove:sync-pending')->assertSuccessful();
    }

    public function test_a_contact_added_while_smove_is_down_is_saved_and_joins_once_it_is_back(): void
    {
        $customer = $this->customer();
        $this->posts = [];
        $this->smove = 'timeout';

        $this->addContact($customer)->assertSet('contactError', null)->assertSee('ממתין ל־Smove');
        $contact = $customer->contacts()->where('name', 'יעל')->sole();
        $this->assertTrue(SmovePendingSync::sole()->unchecked);

        $this->sync();
        $this->assertSame(1, SmovePendingSync::sole()->attempts);
        $this->assertSame([], $this->posts);

        $this->smove = 'up';
        $this->sync();

        $this->assertSame(['new@orot.test'], array_column($this->posts, 'email'));
        $this->assertSame(42, (int) $contact->fresh()->smove_contact_id);
        $this->assertSame(0, SmovePendingSync::count());
    }

    private function openLead(string $email, string $school): \App\Models\Lead
    {
        Livewire::actingAs($this->owner)->test('leads')
            ->set('newContactName', 'יפית')->set('newSchoolName', $school)
            ->set('newEmail', $email)->set('newPhone', '050-1234567')
            ->call('addLead')->assertHasNoErrors()->assertRedirect();

        return \App\Models\Lead::latest('id')->first();
    }

    public function test_a_new_leads_contact_shows_its_smove_state_on_the_lead_card(): void
    {
        $lead = $this->openLead('up@orot.test', 'אורות');
        $this->assertSame(42, (int) $lead->cardContacts()->sole()->smove_contact_id);
        Livewire::actingAs($this->owner)->test('lead-detail', ['lead' => $lead])->assertSee('נמצא ברשימת התפוצה ב־Smove');

        $this->smove = [401, 'Authentication failed'];
        $waiting = $this->openLead('Down@nitzanim.test', 'ניצנים');
        Livewire::actingAs($this->owner)->test('lead-detail', ['lead' => $waiting])->assertSee('ממתין ל־Smove');

        $this->smove = 'up';
        $this->sync();
        Livewire::actingAs($this->owner)->test('lead-detail', ['lead' => $waiting->fresh()])
            ->assertDontSee('ממתין ל־Smove')->assertSee('נמצא ברשימת התפוצה ב־Smove');
    }

    public function test_a_new_customer_is_saved_while_smove_is_down(): void
    {
        $this->smove = [403, '<!DOCTYPE html>'];

        Livewire::actingAs($this->owner)->test('customers')
            ->set('newSchoolName', 'נועם')
            ->set('newContacts', [['name' => 'רחל', 'role' => '', 'phone' => '0501234567', 'email' => 'rachel@noam.test', 'is_primary' => true, 'is_accounting_contact' => false]])
            ->call('createCustomer')->assertHasNoErrors()->assertSet('customerError', null);

        $this->assertSame(1, Customer::count());
        $this->assertSame('rachel@noam.test', SmovePendingSync::sole()->email);
    }

    public function test_a_push_that_fails_in_an_outage_is_kept_and_its_failure_notice_goes_once_sent(): void
    {
        foreach (['timeout', [500, ''], [403, 'blocked'], [429, ''], [400, 'ErrContactsQuotaExceeded']] as $i => $outage) {
            $this->smove = $outage;
            $this->travel(1)->hours();
            MailingMembership::removeEmailIfUnused("old{$i}@x.test");

            $this->assertSame('remove', SmovePendingSync::sole()->action);
            $this->assertNull(ExternalOperation::latest('id')->first()->dismissed_at);

            $this->smove = 'up';
            $this->sync();
            $this->assertSame(0, SmovePendingSync::count());
            $this->assertSame(0, ExternalOperation::where('status', 'failed')->whereNull('dismissed_at')->count());
        }
    }

    public function test_a_contact_smove_refuses_is_not_kept(): void
    {
        $this->smove = [400, 'ErrFailed'];
        MailingMembership::removeEmailIfUnused('bad@x.test');

        $this->assertSame(0, SmovePendingSync::count());
        $this->assertSame('failed', ExternalOperation::sole()->status);
    }

    public function test_one_already_on_the_list_is_linked_not_rejoined_and_an_unsubscribed_one_is_not_joined(): void
    {
        $customer = $this->customer();
        $this->posts = [];
        $this->smove = 'timeout';
        $this->addContact($customer, 'listed@orot.test');
        $this->addContact($customer, 'left@orot.test');

        $this->smove = 'up';
        $this->list = [['id' => 777, 'email' => 'listed@orot.test', 'canReceiveEmails' => true]];
        $this->contactStatus = 'Unsubscribed';
        $this->sync();

        $this->assertSame([], $this->posts);
        $this->assertSame(777, (int) Contact::where('email', 'listed@orot.test')->sole()->smove_contact_id);
        $this->assertNull(Contact::where('email', 'left@orot.test')->sole()->smove_contact_id);
        $this->assertSame(0, SmovePendingSync::count());
    }

    public function test_a_contact_deleted_while_waiting_is_not_sent(): void
    {
        $customer = $this->customer();
        $this->posts = [];
        $this->smove = 'timeout';
        $this->addContact($customer);
        Contact::where('name', 'יעל')->sole()->delete();

        $this->smove = 'up';
        $this->sync();

        $this->assertSame([], $this->posts);
        $this->assertSame(0, SmovePendingSync::count());
    }

    public function test_an_outage_costs_one_request_a_run_and_one_an_hour_when_long(): void
    {
        $customer = $this->customer();
        $this->smove = 'timeout';
        $contacts = collect(range(1, 4))->map(fn ($i) => Contact::create([
            'school_id' => $customer->school_id, 'customer_id' => $customer->id, 'name' => "ק{$i}", 'email' => "c{$i}@orot.test",
        ]));

        $this->requests = 0;
        $contacts->each(fn ($c) => MailingMembership::syncContact($customer, $c));
        $this->assertSame(4, SmovePendingSync::count());
        $this->assertSame(1, $this->requests);

        $this->sync();
        $this->assertSame(2, $this->requests);

        $this->travel(3)->hours();
        $this->sync();
        $this->travel(10)->minutes();
        $this->sync();
        $this->assertSame(3, $this->requests);

        $this->travel(1)->hours();
        $this->smove = 'up';
        $this->sync();
        $this->assertSame(0, SmovePendingSync::count());
    }

    public function test_nothing_waiting_makes_no_request(): void
    {
        $this->sync();
        $this->assertSame(0, $this->requests);
    }
}
