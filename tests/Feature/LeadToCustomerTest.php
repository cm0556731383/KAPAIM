<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Role;
use App\Models\School;
use App\Models\StatusDefinition;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LeadToCustomerTest extends TestCase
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

    public function test_customers_list_requires_auth(): void
    {
        $this->get('/customers')->assertRedirect('/login');
    }

    public function test_customer_detail_requires_auth(): void
    {
        $customer = $this->convertLead($this->createLead(schoolName: 'בית ספר לבדיקה'));

        $this->get("/customers/{$customer->id}")->assertRedirect('/login');
    }

    public function test_customers_page_is_blocked_without_the_customers_permission(): void
    {
        $limited = Role::create(['name' => 'עובדת מכירות', 'is_active' => true]);
        $limitedUser = User::create([
            'name' => 'שרית לוי', 'email' => 'sarit@kapaim.test', 'password' => 'password',
            'role_id' => $limited->id, 'is_active' => true,
        ]);

        $this->actingAs($limitedUser)->get('/customers')->assertStatus(403);
    }

    public function test_converting_a_lead_creates_a_customer_backfills_contacts_and_logs_activity(): void
    {
        $lead = $this->createLead(schoolName: 'בית ספר יובלים לדוגמה');
        $contact = Contact::create(['school_id' => $lead->school_id, 'name' => 'מירב כהן', 'is_primary' => true]);

        Livewire::actingAs($this->owner)->test('lead-detail', ['lead' => $lead])
            ->call('convertToCustomer')
            ->assertRedirect();

        $this->assertDatabaseHas('customers', [
            'lead_id' => $lead->id, 'school_id' => $lead->school_id,
        ]);

        $customer = Customer::where('lead_id', $lead->id)->firstOrFail();
        $this->assertNotNull($customer->converted_at);
        $this->assertSame('פעילה', $customer->status->name);

        // Contacts move conceptually to the customer without losing school_id.
        $this->assertSame($customer->id, $contact->fresh()->customer_id);
        $this->assertSame($lead->school_id, $contact->fresh()->school_id);

        $this->assertDatabaseHas('activity_logs', [
            'activity_type' => 'customer.created', 'customer_id' => $customer->id, 'lead_id' => $lead->id,
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'activity_type' => 'lead.converted', 'customer_id' => $customer->id, 'lead_id' => $lead->id,
        ]);

        // The lead itself is not deleted or duplicated.
        $this->assertDatabaseHas('leads', ['id' => $lead->id]);
        $this->assertSame(1, Lead::count());
    }

    /**
     * FR-2.8: if none of the school's existing contacts happens to be
     * primary yet, conversion promotes the first one so the customer is
     * never left without a primary contact.
     */
    public function test_conversion_promotes_a_primary_contact_when_none_exists_yet(): void
    {
        $lead = $this->createLead(schoolName: 'בית ספר ללא ראשי');
        Contact::create(['school_id' => $lead->school_id, 'name' => 'איש קשר יחיד']);

        $customer = $lead->convertToCustomer(app(\App\Services\ActivityLogger::class));

        $this->assertSame(1, $customer->contacts()->where('is_primary', true)->count());
    }

    public function test_conversion_copies_the_leads_email_and_phone_to_the_school_and_a_new_primary_contact(): void
    {
        $lead = $this->createLead(schoolName: 'בית ספר מעתיקים פרטים');

        $customer = $this->convertLead($lead);

        $this->assertSame($lead->email, $customer->school->fresh()->email);
        $this->assertSame($lead->phone, $customer->school->fresh()->phone);
        $this->assertDatabaseHas('contacts', [
            'customer_id' => $customer->id, 'school_id' => $lead->school_id, 'name' => '',
            'email' => $lead->email, 'phone' => $lead->phone, 'is_primary' => true,
        ]);
    }

    public function test_conversion_fills_only_the_empty_details_of_an_existing_primary_contact(): void
    {
        $lead = $this->createLead(schoolName: 'בית ספר עם ראשי קיים');
        $lead->school->update(['email' => 'school@example.com']);
        $contact = Contact::create(['school_id' => $lead->school_id, 'name' => 'מירב כהן', 'email' => 'merav@example.com', 'is_primary' => true]);

        $customer = $this->convertLead($lead);

        $this->assertSame(1, $customer->contacts()->count());
        $this->assertSame('merav@example.com', $contact->fresh()->email);
        $this->assertSame($lead->phone, $contact->fresh()->phone);
        $this->assertSame('school@example.com', $customer->school->fresh()->email);
        $this->assertSame($lead->phone, $customer->school->fresh()->phone);
    }

    public function test_customer_card_asks_for_the_name_of_a_nameless_primary_contact_until_it_is_filled(): void
    {
        $customer = $this->convertLead($this->createLead(schoolName: 'בית ספר שם חסר'));
        $contact = $customer->contacts()->firstOrFail();

        $component = Livewire::actingAs($this->owner)->test('customer-detail', ['customer' => $customer])
            ->assertSet('contactNameWarning', 'יש להשלים את שם איש הקשר הראשי — הטלפון והמייל הועתקו מהליד.')
            ->assertSet('editingContactId', $contact->id)
            ->assertSet('contactEmail', $contact->email)
            ->assertDispatched('notify');

        $component->set('contactName', 'רחל לוי')->call('updateContact')
            ->assertSet('contactNameWarning', null);

        $this->assertSame('רחל לוי', $contact->fresh()->name);

        Livewire::actingAs($this->owner)->test('customer-detail', ['customer' => $customer])
            ->assertSet('contactNameWarning', null)
            ->assertSet('editingContactId', null);
    }

    public function test_a_lead_without_a_school_cannot_be_converted(): void
    {
        $lead = $this->createLead(); // no school

        Livewire::actingAs($this->owner)->test('lead-detail', ['lead' => $lead])
            ->call('convertToCustomer')
            ->assertSet('conversionError', fn ($message) => ! empty($message));

        $this->assertDatabaseCount('customers', 0);
    }

    /**
     * FR-1.15/FR-2.3/FR-8.2: a lead converts to a customer at most once.
     */
    public function test_a_lead_cannot_be_converted_twice(): void
    {
        $lead = $this->createLead(schoolName: 'בית ספר כפול');
        $customer = $this->convertLead($lead);

        // A second attempt (e.g. a double click) lands on the existing customer.
        Livewire::actingAs($this->owner)->test('lead-detail', ['lead' => $lead])
            ->call('convertToCustomer')
            ->assertRedirect(route('customer-detail', $customer));

        $this->assertSame(1, Customer::count());
        $this->assertSame($customer->id, Customer::first()->id);
    }

    public function test_the_customers_table_enforces_a_unique_lead_id_at_the_database_level(): void
    {
        $lead = $this->createLead(schoolName: 'בית ספר ייחודיות');
        $status = StatusDefinition::create(['scope' => 'customer', 'name' => 'פעילה', 'is_active' => true, 'sort_order' => 1]);

        Customer::create(['school_id' => $lead->school_id, 'lead_id' => $lead->id, 'status_id' => $status->id, 'converted_at' => now()]);

        $this->expectException(\Illuminate\Database\QueryException::class);

        Customer::create(['school_id' => $lead->school_id, 'lead_id' => $lead->id, 'status_id' => $status->id, 'converted_at' => now()]);
    }

    public function test_lead_detail_shows_a_link_to_the_customer_card_after_conversion(): void
    {
        $lead = $this->createLead(schoolName: 'בית ספר עם קישור');
        $customer = $this->convertLead($lead);

        $response = $this->actingAs($this->owner)->get("/leads/{$lead->id}");

        $response->assertOk();
        $response->assertSee('הומר ללקוחה');
        $response->assertSee(route('customer-detail', $customer), false);
    }

    public function test_there_is_no_manual_create_route_for_customers(): void
    {
        $routeUris = collect(app('router')->getRoutes())->map(fn ($route) => strtolower($route->uri()))->values();

        $this->assertFalse(
            $routeUris->contains(fn ($uri) => $uri === 'customers/create' || $uri === 'customers/new'),
            'Unexpected manual customer-creation route.'
        );
    }

    public function test_customer_never_gets_a_delete_route(): void
    {
        $routeUris = collect(app('router')->getRoutes())->map(fn ($route) => strtolower($route->uri()))->values();

        $this->assertFalse(
            $routeUris->contains(fn ($uri) => str_contains($uri, 'customers') && str_contains($uri, 'delete')),
            'Unexpected delete route matching customers.'
        );
    }

    public function test_owner_can_edit_customer_school_details(): void
    {
        $customer = $this->convertLead($this->createLead(schoolName: 'בית ספר לעריכה בכרטיס לקוחה'));

        Livewire::actingAs($this->owner)->test('customer-detail', ['customer' => $customer])
            ->set('editingSchool', true)
            ->set('schoolName', 'בית ספר לעריכה בכרטיס לקוחה')
            ->set('schoolCity', 'ירושלים')
            ->call('saveSchool');

        $this->assertDatabaseHas('schools', ['id' => $customer->school_id, 'city' => 'ירושלים']);
        $this->assertDatabaseHas('activity_logs', ['activity_type' => 'customer.school_updated', 'customer_id' => $customer->id]);
    }

    public function test_owner_can_set_ownership_name_gefen_budget_and_content_format(): void
    {
        $customer = $this->convertLead($this->createLead(schoolName: 'בית ספר לפרטים נוספים'));

        $component = Livewire::actingAs($this->owner)->test('customer-detail', ['customer' => $customer])
            ->assertSee('בעלות בית ספר')
            ->set('editingSchoolDetails', true)
            ->assertSeeHtml('<option value="בני יוסף">')
            ->set('schoolOwnershipName', 'בני יוסף')
            ->set('schoolGefenBudget', true)
            ->set('schoolContentFormat', 'slides')
            ->call('saveSchoolDetails')
            ->assertHasNoErrors()
            ->assertSee('בני יוסף')
            ->assertSee('שקופיות');

        $this->assertDatabaseHas('schools', [
            'id' => $customer->school_id, 'ownership_name' => 'בני יוסף', 'gefen_budget' => true, 'content_format' => 'slides',
        ]);

        $component->set('editingSchoolDetails', true)
            ->set('schoolGefenBudget', false)
            ->set('schoolContentFormat', '')
            ->call('saveSchoolDetails')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('schools', ['id' => $customer->school_id, 'gefen_budget' => false, 'content_format' => null]);

        $component->set('editingSchoolDetails', true)
            ->set('schoolContentFormat', 'audio')
            ->call('saveSchoolDetails')
            ->assertHasErrors('schoolContentFormat');

        // Ownership is one of the list only.
        $component->set('editingSchoolDetails', true)
            ->set('schoolContentFormat', '')
            ->set('schoolOwnershipName', 'רשת אחרת')
            ->call('saveSchoolDetails')
            ->assertHasErrors('schoolOwnershipName');
    }

    public function test_owner_can_edit_invoice_name_business_number_and_notes(): void
    {
        $customer = $this->convertLead($this->createLead(schoolName: 'בית ספר לפרטי חשבונית'));

        Livewire::actingAs($this->owner)->test('customer-detail', ['customer' => $customer])
            ->set('editingSchool', true)
            ->set('schoolInvoiceName', 'עמותת החינוך בע"מ')
            ->set('schoolBusinessNumber', '580123456')
            ->set('schoolNotes', 'לשלוח חשבונית לגזברית')
            ->call('saveSchool')
            ->assertHasNoErrors()
            ->assertSee('עמותת החינוך בע"מ')
            ->assertSee('580123456');

        $this->assertDatabaseHas('schools', [
            'id' => $customer->school_id,
            'invoice_name' => 'עמותת החינוך בע"מ',
            'business_number' => '580123456',
            'notes' => 'לשלוח חשבונית לגזברית',
        ]);
    }

    public function test_business_number_must_be_numeric(): void
    {
        $customer = $this->convertLead($this->createLead(schoolName: 'בית ספר עם ח.פ. שגוי'));

        Livewire::actingAs($this->owner)->test('customer-detail', ['customer' => $customer])
            ->set('editingSchool', true)
            ->set('schoolBusinessNumber', 'abc')
            ->call('saveSchool')
            ->assertHasErrors(['schoolBusinessNumber']);

        $this->assertDatabaseHas('schools', ['id' => $customer->school_id, 'business_number' => null]);
    }

    public function test_owner_can_add_a_contact_to_a_customer(): void
    {
        $customer = $this->convertLead($this->createLead(schoolName: 'בית ספר עם איש קשר חדש'));

        Livewire::actingAs($this->owner)->test('customer-detail', ['customer' => $customer])
            ->set('contactName', 'איש קשר חדש')
            ->set('contactPhone', '050-1112223')
            ->call('addContact');

        $this->assertDatabaseHas('contacts', [
            'customer_id' => $customer->id, 'school_id' => $customer->school_id, 'name' => 'איש קשר חדש',
        ]);
        $this->assertDatabaseHas('activity_logs', ['activity_type' => 'contact.created', 'customer_id' => $customer->id]);
    }

    /**
     * FR-2.8: the very first contact added to a customer is forced primary.
     */
    public function test_first_contact_added_to_a_customer_with_no_contacts_is_forced_primary(): void
    {
        $lead = $this->createLead(schoolName: 'בית ספר ללא אנשי קשר');
        $customer = $this->convertLead($lead);
        $customer->contacts()->forceDelete(); // drop the primary contact conversion opened from the lead's details
        $this->assertSame(0, $customer->contacts()->count());

        Livewire::actingAs($this->owner)->test('customer-detail', ['customer' => $customer])
            ->set('contactName', 'איש קשר ראשון')
            ->set('contactIsPrimary', false)
            ->call('addContact');

        $this->assertDatabaseHas('contacts', ['customer_id' => $customer->id, 'name' => 'איש קשר ראשון', 'is_primary' => true]);
    }

    /**
     * FR-2.9: cannot unmark the primary flag from the last remaining primary
     * contact of a customer.
     */
    public function test_cannot_unmark_the_last_primary_contact_of_a_customer(): void
    {
        $lead = $this->createLead(schoolName: 'בית ספר ראשי יחיד');
        $contact = Contact::create(['school_id' => $lead->school_id, 'name' => 'איש קשר ראשי יחיד', 'is_primary' => true]);
        $customer = $this->convertLead($lead);

        Livewire::actingAs($this->owner)->test('customer-detail', ['customer' => $customer])
            ->call('editContact', $contact->id)
            ->set('contactIsPrimary', false)
            ->call('updateContact')
            ->assertSet('contactError', fn ($message) => ! empty($message));

        $this->assertTrue($contact->fresh()->is_primary);
    }

    /**
     * FR-2.9: cannot remove/soft-delete the last remaining primary contact.
     */
    public function test_cannot_remove_the_last_primary_contact_of_a_customer(): void
    {
        $lead = $this->createLead(schoolName: 'בית ספר להסרה');
        $contact = Contact::create(['school_id' => $lead->school_id, 'name' => 'איש קשר יחיד', 'is_primary' => true]);
        $customer = $this->convertLead($lead);

        Livewire::actingAs($this->owner)->test('customer-detail', ['customer' => $customer])
            ->call('removeContact', $contact->id)
            ->assertSet('contactError', fn ($message) => ! empty($message));

        $this->assertNull($contact->fresh()->deleted_at);
    }

    /**
     * A second primary contact can absorb the "ראשי" flag before the first
     * one is unmarked/removed — the rule only blocks the *last* one.
     */
    public function test_can_unmark_a_primary_contact_when_another_primary_remains(): void
    {
        $lead = $this->createLead(schoolName: 'בית ספר עם שני ראשיים');
        $first = Contact::create(['school_id' => $lead->school_id, 'name' => 'ראשי א', 'is_primary' => true]);
        Contact::create(['school_id' => $lead->school_id, 'name' => 'ראשי ב', 'is_primary' => true]);
        $customer = $this->convertLead($lead);

        Livewire::actingAs($this->owner)->test('customer-detail', ['customer' => $customer])
            ->call('editContact', $first->id)
            ->set('contactIsPrimary', false)
            ->call('updateContact')
            ->assertSet('contactError', null);

        $this->assertFalse($first->fresh()->is_primary);
    }

    /**
     * FR-8.22: a contact removed from the customer card can be restored via
     * the "פריטים שהוסרו לאחרונה" panel, and reappears in the normal contact
     * list — logged to ACTIVITY_LOG.
     */
    public function test_a_removed_customer_contact_can_be_restored(): void
    {
        $lead = $this->createLead(schoolName: 'בית ספר לשחזור');
        $customer = $this->convertLead($lead);
        $contact = Contact::create(['school_id' => $customer->school_id, 'customer_id' => $customer->id, 'name' => 'איש קשר לשחזור']);

        $component = Livewire::actingAs($this->owner)->test('customer-detail', ['customer' => $customer]);
        $component->call('removeContact', $contact->id);

        $this->assertNotNull($contact->fresh()->deleted_at);
        $this->assertTrue($component->instance()->recentlyRemovedContacts->contains('id', $contact->id));

        $component->call('restoreContact', $contact->id);

        $this->assertNull($contact->fresh()->deleted_at);
        $this->assertTrue($component->instance()->contacts->contains('id', $contact->id));
        $this->assertDatabaseHas('activity_logs', ['activity_type' => 'contact.restored']);
    }

    /**
     * FR-8.22: restoring a primary contact correctly feeds back into
     * FR-2.9's "at least one primary contact" bookkeeping — before the
     * restore, the remaining primary is the customer's only one (unmarking
     * it is blocked); after restoring the second one, unmarking either is
     * allowed again since "another primary remains".
     */
    public function test_restoring_a_primary_contact_updates_the_last_primary_bookkeeping(): void
    {
        $lead = $this->createLead(schoolName: 'בית ספר עם שני ראשיים לשחזור');
        $first = Contact::create(['school_id' => $lead->school_id, 'name' => 'ראשי א', 'is_primary' => true]);
        $second = Contact::create(['school_id' => $lead->school_id, 'name' => 'ראשי ב', 'is_primary' => true]);
        $customer = $this->convertLead($lead);
        $second->delete();

        $component = Livewire::actingAs($this->owner)->test('customer-detail', ['customer' => $customer]);

        // Only one (non-trashed) primary left — unmarking it is blocked.
        $component->call('editContact', $first->id)->set('contactIsPrimary', false)->call('updateContact')
            ->assertSet('contactError', fn ($message) => ! empty($message));
        $this->assertTrue($first->fresh()->is_primary);

        $component->call('restoreContact', $second->id);

        // The restored contact now counts again — unmarking the first is allowed.
        $component->call('editContact', $first->id)->set('contactIsPrimary', false)->call('updateContact')
            ->assertSet('contactError', null);
        $this->assertFalse($first->fresh()->is_primary);
    }

    /**
     * FR-8.22: a personal task tied to this customer, cancelled within the
     * recovery window, can be restored via the same panel.
     */
    public function test_a_cancelled_customer_task_can_be_restored(): void
    {
        $lead = $this->createLead(schoolName: 'בית ספר עם משימה');
        $customer = $this->convertLead($lead);
        $task = Task::create([
            'user_id' => $this->owner->id, 'customer_id' => $customer->id,
            'task_type' => 'reminder', 'status' => 'open', 'title' => 'משימה לשחזור',
        ]);
        $task->delete();

        $component = Livewire::actingAs($this->owner)->test('customer-detail', ['customer' => $customer]);
        $this->assertTrue($component->instance()->recentlyRemovedTasks->contains('id', $task->id));

        $component->call('restoreTask', $task->id);

        $this->assertNull($task->fresh()->deleted_at);
        $this->assertDatabaseHas('activity_logs', ['activity_type' => 'task.restored', 'task_id' => $task->id]);
    }

    /** FR-8.22: a contact removed more than 30 days ago no longer appears in the recovery panel. */
    public function test_the_recovery_panel_excludes_contacts_removed_more_than_thirty_days_ago(): void
    {
        $lead = $this->createLead(schoolName: 'בית ספר עם הסרה ישנה');
        $customer = $this->convertLead($lead);
        $contact = Contact::create(['school_id' => $customer->school_id, 'customer_id' => $customer->id, 'name' => 'הסרה ישנה']);
        $contact->delete();
        $contact->forceFill(['deleted_at' => now()->subDays(45)])->saveQuietly();

        $component = Livewire::actingAs($this->owner)->test('customer-detail', ['customer' => $customer]);

        $this->assertFalse($component->instance()->recentlyRemovedContacts->contains('id', $contact->id));
    }

    public function test_customers_list_page_renders_real_seeded_data(): void
    {
        $this->convertLead($this->createLead(schoolName: 'בית ספר מוצג ברשימת לקוחות'));

        $response = $this->actingAs($this->owner)->get('/customers');

        $response->assertOk();
        $response->assertSee('בית ספר מוצג ברשימת לקוחות');
    }

    public function test_customer_detail_page_renders_school_and_history(): void
    {
        $lead = $this->createLead(schoolName: 'בית ספר מוצג בכרטיס לקוחה');
        $customer = $this->convertLead($lead);

        $response = $this->actingAs($this->owner)->get("/customers/{$customer->id}");

        $response->assertOk();
        $response->assertSee('בית ספר מוצג בכרטיס לקוחה');
    }

    private function convertLead(Lead $lead): Customer
    {
        return $lead->convertToCustomer(app(\App\Services\ActivityLogger::class));
    }

    private function createLead(?string $schoolName = null): Lead
    {
        $status = StatusDefinition::firstOrCreate(
            ['scope' => 'lead', 'name' => Lead::NEW_STATUS_NAME],
            ['is_active' => true, 'sort_order' => 1],
        );

        $school = $schoolName ? School::create(['name' => $schoolName]) : null;

        return Lead::create([
            'school_id' => $school?->id,
            'assigned_user_id' => $this->owner->id,
            'status_id' => $status->id,
            'email' => 'lead'.random_int(1, 999999).'@example.com',
            'phone' => '050-'.random_int(1000000, 9999999),
        ]);
    }
}
