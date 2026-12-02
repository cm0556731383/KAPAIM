<?php

namespace Tests\Feature;

use App\Models\Bundle;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Document;
use App\Models\Lead;
use App\Models\MaterialDelivery;
use App\Models\Program;
use App\Models\Role;
use App\Models\School;
use App\Models\StatusDefinition;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * 2026-12-02: each contact belongs to its customer's deals — every new deal
 * at once — and can be unticked from one on its edit form; that deal's mail
 * then no longer goes to it.
 */
class ContactDealsTest extends TestCase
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

    public function test_every_contact_belongs_to_a_new_deal_and_can_be_unticked_from_one(): void
    {
        [$customer, $rachel, $leah] = $this->customerWithTwoPrimaries();
        $first = Deal::createWithItems($customer, [['program' => $this->program('אלול')]]);
        $second = Deal::createWithItems($customer, [['program' => $this->program('תשרי')]]);

        $this->assertEqualsCanonicalizing([$rachel->id, $leah->id], $this->documentRecipients($first));

        $card = Livewire::actingAs($this->owner)->test('customer-detail', ['customer' => $customer])
            ->call('editContact', $leah->id);
        $this->assertEqualsCanonicalizing([(string) $first->id, (string) $second->id], $card->get('contactDealIds'));

        $card->set('contactDealIds', [(string) $second->id])->call('updateContact')->assertHasNoErrors()
            ->assertSee('1 מתוך 2 עסקאות');

        $this->assertFalse($leah->belongsToDeal($first));
        $this->assertTrue($leah->belongsToDeal($second));
        $this->assertSame([$rachel->id], $this->documentRecipients($first));
        $this->assertEqualsCanonicalizing([$rachel->id, $leah->id], $this->documentRecipients($second));

        // Editing again shows the unticked deal unticked; a deal opened later includes her.
        $this->assertSame([(string) $second->id], Livewire::actingAs($this->owner)->test('customer-detail', ['customer' => $customer])
            ->call('editContact', $leah->id)->get('contactDealIds'));
        $third = Deal::createWithItems($customer, [['program' => $this->program('חנוכה')]]);
        $this->assertTrue($leah->belongsToDeal($third));
    }

    public function test_an_unticked_accounting_contact_gets_no_invoice_or_payment_link_of_that_deal(): void
    {
        [$customer, $rachel, $leah] = $this->customerWithTwoPrimaries();
        $leah->update(['is_accounting_contact' => true]);
        $rachel->update(['is_accounting_contact' => true]);
        $deal = Deal::createWithItems($customer, [['program' => $this->program('אלול')]]);

        $leah->excludedDeals()->attach($deal->id);

        $this->assertSame([$rachel->id], $deal->billingContacts()->pluck('id')->all());
        $this->assertSame([$rachel->email], $deal->billingEmails());

        $links = Livewire::actingAs($this->owner)->test('deal-detail', ['deal' => $deal])->instance()->linkRecipients;
        $this->assertSame([$rachel->id], $links->pluck('id')->all());
    }

    public function test_materials_default_to_the_contacts_of_the_programs_deal(): void
    {
        [$customer, $rachel, $leah] = $this->customerWithTwoPrimaries();
        $elul = $this->program('אלול');
        $tishrei = $this->program('תשרי');
        $bundle = Bundle::create(['name' => 'מארז', 'price' => 900, 'is_active' => true]);
        $bundle->programs()->attach($tishrei->id);
        $first = Deal::createWithItems($customer, [['program' => $elul]]);
        $second = Deal::createWithItems($customer, [['bundle' => $bundle]]);

        $leah->excludedDeals()->attach($first->id);

        $this->assertSame($second->id, MaterialDelivery::dealFor($customer, $tishrei)?->id);

        $card = Livewire::actingAs($this->owner)->test('customer-detail', ['customer' => $customer])
            ->set('materialsRecipients', [['contact_id' => null, 'name' => 'נוסף', 'email' => 'extra@example.com']])
            ->set('materialsProgramId', (string) $elul->id);
        $this->assertEqualsCanonicalizing([$rachel->id, null], collect($card->get('materialsRecipients'))->pluck('contact_id')->all());

        $card->set('materialsProgramId', (string) $tishrei->id);
        $this->assertEqualsCanonicalizing([$rachel->id, $leah->id, null], collect($card->get('materialsRecipients'))->pluck('contact_id')->all());
    }

    private function documentRecipients(Deal $deal): array
    {
        $document = new Document(['document_type' => 'contract']);
        $document->forceFill(['deal_id' => $deal->id]);

        return $document->defaultRecipients()->pluck('id')->sort()->values()->all();
    }

    private function program(string $name): Program
    {
        return Program::create(['name' => $name, 'price' => 1000, 'is_active' => true]);
    }

    /** @return array{Customer, Contact, Contact} */
    private function customerWithTwoPrimaries(): array
    {
        $status = StatusDefinition::firstOrCreate(['scope' => 'lead', 'name' => Lead::NEW_STATUS_NAME], ['is_active' => true, 'sort_order' => 1]);
        $lead = Lead::create([
            'school_id' => School::create(['name' => 'אורות'])->id,
            'assigned_user_id' => $this->owner->id,
            'status_id' => $status->id,
            'email' => 'lead@example.com',
            'phone' => '050-1234567',
        ]);
        $customer = $lead->convertToCustomer(app(ActivityLogger::class));
        $rachel = $customer->contacts()->first();
        $rachel->update(['name' => 'רחל', 'email' => 'rachel@example.com', 'is_primary' => true]);
        $leah = Contact::create([
            'school_id' => $customer->school_id, 'customer_id' => $customer->id,
            'name' => 'לאה', 'email' => 'leah@example.com', 'is_primary' => true,
        ]);

        return [$customer->fresh(), $rachel->fresh(), $leah];
    }
}
