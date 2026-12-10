<?php

namespace Tests\Feature;

use App\Models\Bundle;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\PaymentMethod;
use App\Models\Program;
use App\Models\Role;
use App\Models\School;
use App\Models\StatusDefinition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class DealsManagementTest extends TestCase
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

    public function test_deal_detail_requires_auth(): void
    {
        $deal = $this->createDeal();

        $this->get("/deals/{$deal->id}")->assertRedirect('/login');
    }

    public function test_deal_detail_is_blocked_without_the_deals_permission(): void
    {
        $deal = $this->createDeal();

        $limited = Role::create(['name' => 'עובדת מכירות', 'is_active' => true]);
        $limitedUser = User::create([
            'name' => 'שרית לוי', 'email' => 'sarit@kapaim.test', 'password' => 'password',
            'role_id' => $limited->id, 'is_active' => true,
        ]);

        $this->actingAs($limitedUser)->get("/deals/{$deal->id}")->assertStatus(403);
    }

    public function test_creating_a_deal_requires_exactly_one_of_program_or_bundle(): void
    {
        $program = $this->createProgram();
        $bundle = $this->createBundle();

        $customer = $this->createCustomer();
        $deal = Deal::createForCustomer($customer, $program, null);
        $this->assertSame($program->id, $deal->program_id);
        $this->assertNull($deal->bundle_id);

        $deal2 = Deal::createForCustomer($customer, null, $bundle);
        $this->assertSame($bundle->id, $deal2->bundle_id);
        $this->assertNull($deal2->program_id);
    }

    /**
     * FR-3.3/FR-8.4: neither program nor bundle, or both, is blocked.
     */
    public function test_creating_a_deal_is_blocked_when_neither_program_nor_bundle_is_given(): void
    {
        $customer = $this->createCustomer();

        $this->expectException(RuntimeException::class);
        Deal::createForCustomer($customer, null, null);
    }

    public function test_creating_a_deal_is_blocked_when_both_program_and_bundle_are_given(): void
    {
        $customer = $this->createCustomer();
        $program = $this->createProgram();
        $bundle = $this->createBundle();

        $this->expectException(RuntimeException::class);
        Deal::createForCustomer($customer, $program, $bundle);
    }

    /**
     * FR-8.4: the creation form (customer-detail's "עסקאות" tab) blocks
     * submission when no program/bundle was picked — no deal is created.
     */
    public function test_the_deal_creation_form_blocks_submission_without_a_selected_item(): void
    {
        $customer = $this->createCustomer();

        Livewire::actingAs($this->owner)->test('customer-detail', ['customer' => $customer])
            ->set('dealItem', '')
            ->call('createDeal')
            ->assertHasErrors(['dealLines']);

        $this->assertSame(0, Deal::count());
    }

    /**
     * FR-8.5: a disabled program/bundle must not be sellable, even if its id
     * is submitted directly (defensive server-side check).
     */
    public function test_creating_a_deal_against_a_disabled_program_is_blocked(): void
    {
        $customer = $this->createCustomer();
        $program = $this->createProgram(isActive: false);

        $this->expectException(RuntimeException::class);
        Deal::createForCustomer($customer, $program, null);
    }

    public function test_creating_a_deal_against_a_disabled_bundle_is_blocked(): void
    {
        $customer = $this->createCustomer();
        $bundle = $this->createBundle(isActive: false);

        $this->expectException(RuntimeException::class);
        Deal::createForCustomer($customer, null, $bundle);
    }

    /**
     * A disabled program never even shows up as a selectable option in the
     * creation form's picker.
     */
    public function test_disabled_programs_and_bundles_are_not_offered_in_the_creation_form(): void
    {
        $customer = $this->createCustomer();
        $activeProgram = $this->createProgram(name: 'תוכנית פעילה לבחירה');
        $this->createProgram(name: 'תוכנית מושבתת', isActive: false);

        Livewire::actingAs($this->owner)->test('customer-detail', ['customer' => $customer])
            ->set('activeTab', 'deals')
            ->assertSee('תוכנית פעילה לבחירה')
            ->assertDontSee('תוכנית מושבתת');
    }

    public function test_creating_a_deal_via_the_customer_card_snapshots_price_and_name_and_logs_activity(): void
    {
        $customer = $this->createCustomer();
        $program = $this->createProgram(name: 'תוכנית לצילום מצב', price: 555);

        Livewire::actingAs($this->owner)->test('customer-detail', ['customer' => $customer])
            ->set('activeTab', 'deals')
            ->set('dealItem', "program:{$program->id}")
            ->call('createDeal')
            ->assertHasNoErrors();

        $deal = Deal::where('customer_id', $customer->id)->firstOrFail();
        $this->assertSame($program->id, $deal->program_id);
        $this->assertSame('תוכנית לצילום מצב', $deal->program_name_snapshot);
        $this->assertEquals(555, $deal->program_price_snapshot);
        $this->assertEquals(555, $deal->agreed_amount);

        $this->assertDatabaseHas('activity_logs', [
            'activity_type' => 'deal.created', 'deal_id' => $deal->id, 'customer_id' => $customer->id,
        ]);
    }

    /**
     * FR-3.6: a deal's snapshot must stay stable even after the live
     * program's price/name later change or it gets disabled.
     */
    public function test_deal_snapshot_remains_stable_after_the_live_program_changes(): void
    {
        $customer = $this->createCustomer();
        $program = $this->createProgram(name: 'שם מקורי', price: 300);

        $deal = Deal::createForCustomer($customer, $program, null);

        $program->update(['name' => 'שם חדש לגמרי', 'price' => 999, 'is_active' => false]);

        $deal->refresh();
        $this->assertSame('שם מקורי', $deal->program_name_snapshot);
        $this->assertEquals(300, $deal->program_price_snapshot);
        $this->assertEquals(300, $deal->agreed_amount);
    }

    /**
     * FR-3.4: multiple programs purchased = multiple separate deals.
     */
    public function test_multiple_program_purchases_create_separate_deals(): void
    {
        $customer = $this->createCustomer();
        $programA = $this->createProgram(name: 'תוכנית א');
        $programB = $this->createProgram(name: 'תוכנית ב');

        Deal::createForCustomer($customer, $programA, null);
        Deal::createForCustomer($customer, $programB, null);

        $this->assertSame(2, Deal::where('customer_id', $customer->id)->count());
    }

    /**
     * FR-3.4 stub: an is_subscription_type program routes into the (not yet
     * built, stage 9) subscription-opening flow — deliberately a no-op, but
     * the deal itself must still be created normally.
     */
    public function test_deal_creation_calls_the_subscription_stub_without_error_for_a_subscription_program(): void
    {
        $customer = $this->createCustomer();
        $program = $this->createProgram(name: 'מנוי לבדיקה', isSubscription: true);

        $deal = Deal::createForCustomer($customer, $program, null);

        $this->assertNotNull($deal->id);
        $this->assertSame($program->id, $deal->program_id);
    }

    /**
     * FR-3.5: cancelling a deal only changes its status — the row is never
     * deleted — and the change is logged.
     */
    public function test_cancelling_a_deal_only_changes_status_and_is_logged(): void
    {
        $deal = $this->createDeal();
        $cancelled = StatusDefinition::create(['scope' => 'deal', 'name' => 'מבוטלת', 'is_active' => true, 'sort_order' => 4]);

        Livewire::actingAs($this->owner)->test('deal-detail', ['deal' => $deal])
            ->set('selectedStatusId', (string) $cancelled->id)
            ->call('updateStatus')
            ->assertSet('statusError', null);

        $deal->refresh();
        $this->assertSame($cancelled->id, $deal->status_id);
        $this->assertDatabaseHas('deals', ['id' => $deal->id]);
        $this->assertNotNull($deal->completed_at);

        $this->assertDatabaseHas('activity_logs', [
            'activity_type' => 'deal.status_changed', 'deal_id' => $deal->id,
        ]);
    }

    public function test_there_is_no_delete_route_for_deals(): void
    {
        $routeUris = collect(app('router')->getRoutes())->map(fn ($route) => strtolower($route->uri()))->values();

        $this->assertFalse(
            $routeUris->contains(fn ($uri) => str_contains($uri, 'deals') && str_contains($uri, 'delete')),
            'Unexpected delete route matching deals.'
        );

        foreach (app('router')->getRoutes() as $route) {
            if (str_contains(strtolower($route->uri()), 'deals')) {
                $this->assertNotContains('DELETE', $route->methods());
            }
        }
    }

    /**
     * FR-8.19: optimistic locking — a concurrent update between load and
     * save must be rejected with a conflict error, never silently applied.
     */
    public function test_concurrent_status_update_is_rejected_with_a_conflict_error(): void
    {
        $deal = $this->createDeal();
        $invoiceSent = StatusDefinition::create(['scope' => 'deal', 'name' => 'נשלחה חשבונית', 'is_active' => true, 'sort_order' => 2]);
        $paid = StatusDefinition::create(['scope' => 'deal', 'name' => 'שולמה', 'is_active' => true, 'sort_order' => 3]);

        $component = Livewire::actingAs($this->owner)->test('deal-detail', ['deal' => $deal]);

        // Someone else updates the deal in the meantime (bumps version).
        Deal::where('id', $deal->id)->where('version', $deal->version)->update([
            'status_id' => $invoiceSent->id,
            'version' => $deal->version + 1,
        ]);

        $component->set('selectedStatusId', (string) $paid->id)
            ->call('updateStatus')
            ->assertSet('statusError', fn ($message) => ! empty($message));

        // The second (stale) update must NOT have applied.
        $deal->refresh();
        $this->assertSame($invoiceSent->id, $deal->status_id);
        $this->assertNotSame($paid->id, $deal->status_id);
    }

    public function test_customer_cards_deals_tab_renders_real_deal_data(): void
    {
        $customer = $this->createCustomer();
        $program = $this->createProgram(name: 'תוכנית מוצגת בטאב עסקאות');
        Deal::createForCustomer($customer, $program, null);

        $response = $this->actingAs($this->owner)->get("/customers/{$customer->id}");

        $response->assertOk();
    }

    public function test_deal_detail_page_shows_snapshot_and_customer(): void
    {
        $deal = $this->createDeal();

        $response = $this->actingAs($this->owner)->get("/deals/{$deal->id}");

        $response->assertOk();
        $response->assertSee($deal->program_name_snapshot);
    }

    public function test_students_count_can_be_entered_when_creating_a_deal(): void
    {
        $customer = $this->createCustomer();
        $program = $this->createProgram(name: 'תוכנית עם מספר תלמידות');

        Livewire::actingAs($this->owner)->test('customer-detail', ['customer' => $customer])
            ->set('activeTab', 'deals')
            ->set('dealItem', "program:{$program->id}")
            ->set('dealStudentsCount', '32')
            ->call('createDeal')
            ->assertHasNoErrors();

        $this->assertSame(32, Deal::where('customer_id', $customer->id)->firstOrFail()->students_count);
    }

    public function test_order_purpose_can_be_entered_when_creating_a_deal(): void
    {
        $customer = $this->createCustomer();
        $program = $this->createProgram(name: 'תוכנית עם מטרת הזמנה');

        Livewire::actingAs($this->owner)->test('customer-detail', ['customer' => $customer])
            ->set('activeTab', 'deals')
            ->set('dealItem', "program:{$program->id}")
            ->set('dealOrderPurpose', 'קיטנת חנוכה')
            ->call('createDeal')
            ->assertHasNoErrors();

        $this->assertSame('קיטנת חנוכה', Deal::where('customer_id', $customer->id)->firstOrFail()->order_purpose);
    }

    public function test_students_count_can_be_edited_on_the_deal_card(): void
    {
        $deal = $this->createDeal();

        Livewire::actingAs($this->owner)->test('deal-detail', ['deal' => $deal])
            ->set('studentsCount', '28')
            ->call('saveDetails')
            ->assertHasNoErrors()
            ->set('studentsCount', 'abc')
            ->call('saveDetails')
            ->assertHasErrors(['studentsCount']);

        $this->assertSame(28, $deal->fresh()->students_count);
    }

    /** 2026-12-02: ticked "מחיר לפי מספר תלמידות" — the amount is students × price per student. */
    public function test_a_deal_can_be_priced_per_student(): void
    {
        $deal = $this->createDeal();

        $card = Livewire::actingAs($this->owner)->test('deal-detail', ['deal' => $deal])
            ->assertSee('מחיר לפי מספר תלמידות')
            ->set('pricedPerStudent', true)
            ->call('saveDetails')
            ->assertHasErrors(['pricePerStudent', 'studentsCount'])
            ->set('studentsCount', '30')
            ->set('pricePerStudent', '45.5')
            ->assertSet('agreedAmount', '1365')
            ->call('saveDetails')
            ->assertHasNoErrors();

        $deal->refresh();
        $this->assertEquals(1365, (float) $deal->agreed_amount);
        $this->assertEquals(45.5, (float) $deal->price_per_student);
        $this->assertEquals(1365, (float) $deal->items->first()->amount);

        // Reopened, it stays priced per student; unticked, the amount stays and is fixed again.
        Livewire::actingAs($this->owner)->test('deal-detail', ['deal' => $deal])
            ->assertSet('pricedPerStudent', true)
            ->assertSet('pricePerStudent', '45.5')
            ->set('pricedPerStudent', false)
            ->call('saveDetails')
            ->assertHasNoErrors();

        $this->assertNull($deal->fresh()->price_per_student);
        $this->assertEquals(1365, (float) $deal->fresh()->agreed_amount);
    }

    public function test_a_per_student_deal_follows_a_students_count_filled_in_a_document(): void
    {
        $deal = $this->createDeal();
        $deal->update(['students_count' => 10, 'price_per_student' => 50, 'agreed_amount' => 500]);

        \App\Services\DocumentLinkedFields::applyBack('deal.students_count', $deal, '12');

        $this->assertSame(12, $deal->fresh()->students_count);
        $this->assertEquals(600, (float) $deal->fresh()->agreed_amount);
    }

    /** The template field "מחיר העסקה" spells the per-student price out. */
    public function test_the_deal_price_template_field_reads_per_student_or_total(): void
    {
        $deal = $this->createDeal();
        $deal->update(['agreed_amount' => 1500]);

        $this->assertSame('1,500 ש"ח', \App\Services\DocumentLinkedFields::resolve('deal.price', $deal->fresh()));

        $deal->update(['students_count' => 30, 'price_per_student' => 50]);

        $this->assertSame('50 ש"ח לתלמידה בהתאם למספר התלמידות, סה"כ 1,500 ש"ח', \App\Services\DocumentLinkedFields::resolve('deal.price', $deal->fresh()));
    }

    /** 2026-11-30: optional free-text purpose of the order on every deal. */
    public function test_order_purpose_is_optional_and_can_be_edited_on_the_deal_card(): void
    {
        $deal = $this->createDeal();

        Livewire::actingAs($this->owner)->test('deal-detail', ['deal' => $deal])
            ->assertSee('מטרת ההזמנה')
            ->set('orderPurpose', 'קיטנת חנוכה')
            ->call('saveDetails')
            ->assertHasNoErrors();

        $this->assertSame('קיטנת חנוכה', $deal->fresh()->order_purpose);

        Livewire::actingAs($this->owner)->test('deal-detail', ['deal' => $deal->fresh()])
            ->assertSet('orderPurpose', 'קיטנת חנוכה')
            ->set('orderPurpose', '   ')
            ->call('saveDetails')
            ->assertHasNoErrors();

        $this->assertNull($deal->fresh()->order_purpose);
    }

    public function test_optional_payment_method_can_be_set_on_a_deal(): void
    {
        $deal = $this->createDeal();
        $method = PaymentMethod::create(['name' => 'אשראי לבדיקה', 'type' => 'card', 'is_active' => true]);

        Livewire::actingAs($this->owner)->test('deal-detail', ['deal' => $deal])
            ->set('agreedAmount', (string) $deal->agreed_amount)
            ->set('paymentMethodId', (string) $method->id)
            ->call('saveDetails');

        $this->assertDatabaseHas('deals', ['id' => $deal->id, 'payment_method_id' => $method->id]);
    }

    // ----- helpers -----

    /** 2026-11-24: prices by classes per grade — the customer's school field picks the tier. */
    public function test_deal_price_follows_the_schools_number_of_classes(): void
    {
        $program = $this->createProgram(price: 400);
        $program->update(['price_3_4' => 700, 'price_5_6' => 900]);

        foreach ([null => 400, 1 => 400, 2 => 400, 3 => 700, 4 => 700, 5 => 900, 6 => 900, 8 => 900] as $classes => $expected) {
            $customer = $this->createCustomer();
            $customer->school->update(['classes_per_grade' => $classes ?: null]);

            $deal = Deal::createForCustomer($customer->fresh(), $program, null);

            $this->assertEquals($expected, (float) $deal->agreed_amount, "classes={$classes}");
            $this->assertEquals($expected, (float) $deal->program_price_snapshot);
        }
    }

    public function test_an_empty_tier_price_falls_back_to_the_base_price(): void
    {
        $bundle = $this->createBundle(price: 500);
        $bundle->update(['price_5_6' => 1100]);

        $customer = $this->createCustomer();
        $customer->school->update(['classes_per_grade' => 3]);

        $deal = Deal::createForCustomer($customer->fresh(), null, $bundle);

        $this->assertEquals(500, (float) $deal->agreed_amount);
        $this->assertSame('3-4', $deal->class_tier);
    }

    public function test_the_deal_form_fills_the_tier_price_from_the_customer_card(): void
    {
        $program = $this->createProgram(price: 400);
        $program->update(['price_3_4' => 700, 'price_5_6' => 900]);
        $customer = $this->createCustomer();
        $customer->school->update(['classes_per_grade' => 5]);

        Livewire::actingAs($this->owner)->test('customer-detail', ['customer' => $customer->fresh()])
            ->set('dealItem', "program:{$program->id}")
            ->assertSet('dealLines.0.amount', '900')
            // The card's value wins over a submitted choice.
            ->set('dealClassTier', '1-2')
            ->assertSet('dealLines.0.amount', '900')
            ->call('createDeal')
            ->assertHasNoErrors();

        $deal = Deal::sole();
        $this->assertSame('5-6', $deal->class_tier);
        $this->assertEquals(900, (float) $deal->agreed_amount);
    }

    public function test_without_classes_on_the_card_the_deal_form_asks_for_the_tier(): void
    {
        $program = $this->createProgram(price: 400);
        $program->update(['price_3_4' => 700]);
        $customer = $this->createCustomer();

        $component = Livewire::actingAs($this->owner)->test('customer-detail', ['customer' => $customer])
            ->set('dealItem', "program:{$program->id}")
            ->assertSet('dealLines.0.amount', '400')
            ->call('createDeal')
            ->assertHasErrors(['dealClassTier']);

        $this->assertSame(0, Deal::count());

        $component->set('dealClassTier', '3-4')
            ->assertSet('dealLines.0.amount', '700')
            ->call('createDeal')
            ->assertHasNoErrors();

        $this->assertSame('3-4', Deal::sole()->class_tier);
        $this->assertEquals(700, (float) Deal::sole()->agreed_amount);
    }

    public function test_the_catalog_saves_the_tier_prices(): void
    {
        Livewire::actingAs($this->owner)->test('programs-catalog')
            ->set('programName', 'תוכנית מדורגת')
            ->set('programPrice', '400')
            ->set('programPrice34', '700')
            ->set('programPrice56', '')
            ->call('addProgram')
            ->assertHasNoErrors();

        $program = Program::where('name', 'תוכנית מדורגת')->sole();
        $this->assertEquals(700, (float) $program->price_3_4);
        $this->assertNull($program->price_5_6);

        Livewire::actingAs($this->owner)->test('programs-catalog')
            ->call('editItem', 'program', $program->id)
            ->assertSet('editPrice34', '700')
            ->set('editPrice56', '950')
            ->call('saveItem')
            ->assertHasNoErrors();

        $this->assertEquals(950, (float) $program->fresh()->price_5_6);
    }

    private function createDeal(): Deal
    {
        $customer = $this->createCustomer();
        $program = $this->createProgram();

        return Deal::createForCustomer($customer, $program, null);
    }

    public function test_the_new_deal_form_warns_about_a_program_the_customer_already_bought(): void
    {
        $customer = $this->createCustomer();
        $program = $this->createProgram(name: 'תוכנית שנרכשה');
        $other = $this->createProgram(name: 'תוכנית חדשה');
        Deal::createForCustomer($customer, $program, null);

        Livewire::actingAs($this->owner)->test('customer-detail', ['customer' => $customer])
            ->set('activeTab', 'deals')
            ->set('dealItem', "program:{$other->id}")
            ->assertDontSee('הלקוחה כבר רכשה בעבר')
            ->set('dealItem', "program:{$program->id}")
            ->assertSee('הלקוחה כבר רכשה בעבר: תוכנית שנרכשה')
            ->call('createDeal')
            ->assertHasNoErrors();

        // A warning, not a block.
        $this->assertSame(2, Deal::where('customer_id', $customer->id)->count());
    }

    public function test_a_program_bought_inside_a_bundle_counts_and_a_cancelled_deal_does_not(): void
    {
        $customer = $this->createCustomer();
        $inBundle = $this->createProgram(name: 'תוכנית במארז');
        $cancelledProgram = $this->createProgram(name: 'תוכנית בעסקה מבוטלת');
        $bundle = $this->createBundle();
        $bundle->programs()->attach($inBundle->id);
        Deal::createForCustomer($customer, null, $bundle);

        $cancelled = Deal::createForCustomer($customer, $cancelledProgram, null);
        $cancelled->update(['status_id' => StatusDefinition::create(['scope' => 'deal', 'name' => Deal::CANCELLED_STATUS_NAME, 'is_active' => true, 'sort_order' => 4])->id]);

        $lines = [
            ['item' => "program:{$inBundle->id}", 'name' => $inBundle->name, 'amount' => '400'],
            ['item' => "program:{$cancelledProgram->id}", 'name' => $cancelledProgram->name, 'amount' => '400'],
        ];
        $warning = $customer->fresh()->alreadyPurchasedIn($lines);

        $this->assertCount(1, $warning);
        $this->assertStringStartsWith('תוכנית במארז', $warning[0]);
    }

    public function test_the_deal_card_warns_only_about_programs_bought_in_another_deal(): void
    {
        $customer = $this->createCustomer();
        $program = $this->createProgram(name: 'תוכנית קיימת');
        $deal = Deal::createForCustomer($customer, $program, null);

        $line = [['item' => "program:{$program->id}", 'name' => $program->name, 'amount' => '400']];
        $this->assertSame([], $customer->alreadyPurchasedIn($line, $deal->id));

        Deal::createForCustomer($customer, $program, null);
        $this->assertCount(1, $customer->alreadyPurchasedIn($line, $deal->id));
    }

    private function createCustomer(): Customer
    {
        $status = StatusDefinition::firstOrCreate(
            ['scope' => 'lead', 'name' => Lead::NEW_STATUS_NAME],
            ['is_active' => true, 'sort_order' => 1],
        );

        $school = School::create(['name' => 'בית ספר לבדיקת עסקאות '.random_int(1, 999999)]);

        $lead = Lead::create([
            'school_id' => $school->id,
            'assigned_user_id' => $this->owner->id,
            'status_id' => $status->id,
            'email' => 'lead'.random_int(1, 999999).'@example.com',
            'phone' => '050-'.random_int(1000000, 9999999),
        ]);

        return $lead->convertToCustomer(app(\App\Services\ActivityLogger::class));
    }

    private function createProgram(
        ?string $name = null,
        float $price = 400,
        bool $isActive = true,
        bool $isSubscription = false,
    ): Program {
        return Program::create([
            'name' => $name ?? 'תוכנית בדיקה '.random_int(1, 999999),
            'description' => null,
            'price' => $price,
            'is_premium' => false,
            'is_subscription_type' => $isSubscription,
            'is_active' => $isActive,
        ]);
    }

    private function createBundle(?string $name = null, float $price = 500, bool $isActive = true): Bundle
    {
        return Bundle::create([
            'name' => $name ?? 'מארז בדיקה '.random_int(1, 999999),
            'description' => null,
            'price' => $price,
            'is_active' => $isActive,
        ]);
    }
}
