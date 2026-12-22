<?php

namespace Tests\Feature;

use App\Models\Deal;
use App\Models\Lead;
use App\Models\Program;
use App\Models\Role;
use App\Models\School;
use App\Models\StatusDefinition;
use App\Models\Task;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Build-plan 15 — light feature coverage for ⚡home.blade.php (US-019): the
 * page renders and requires auth, and its permission-based visibility
 * mirrors App\Services\DashboardSummary's scoping (see DashboardSummaryTest
 * for the exhaustive per-method coverage of that logic).
 */
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $repA;

    protected function setUp(): void
    {
        parent::setUp();

        $fullAccess = Role::create(['name' => 'גישה מלאה', 'is_active' => true]);
        $fullAccess->permissions()->create(['resource' => '*', 'action' => '*', 'is_allowed' => true]);

        $this->owner = User::create([
            'name' => 'בעלת העסק', 'email' => 'owner@kapaim.test', 'password' => 'password',
            'role_id' => $fullAccess->id, 'is_active' => true,
        ]);

        $salesRep = Role::create(['name' => 'עובדת מכירות', 'is_active' => true]);
        $salesRep->permissions()->create(['resource' => 'leads', 'action' => 'view', 'is_allowed' => true]);
        foreach ([['leads', 'edit'], ['dashboard', 'view'], ['search', 'view']] as [$resource, $action]) {
            $salesRep->permissions()->create(['resource' => $resource, 'action' => $action, 'is_allowed' => true]);
        }

        $this->repA = User::create([
            'name' => 'שרית לוי', 'email' => 'sarit@kapaim.test', 'password' => 'password',
            'role_id' => $salesRep->id, 'is_active' => true,
        ]);
    }

    public function test_home_page_requires_auth(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    public function test_home_page_renders_for_an_authenticated_user(): void
    {
        $response = $this->actingAs($this->owner)->get('/');

        $response->assertOk();
        $response->assertSee('ממתין לטיפול');
    }

    public function test_full_access_user_sees_both_lead_and_financial_kpis(): void
    {
        $this->createLead($this->owner, 'בית ספר לדשבורד');

        $response = $this->actingAs($this->owner)->get('/');

        $response->assertOk();
        $response->assertSee('לידים');
        $response->assertSee(route('leads'));
        $response->assertSee('מכירות בתקופה');
        $response->assertSee('התקבל בפועל');
        $response->assertSee('יתרת גבייה כוללת');
    }

    /**
     * FR-7.3, the important assertion for this screen: a leads.view-only
     * user must never see the financial/collections KPI cards at all, even
     * though genuinely-open collection data exists in the system.
     */
    public function test_leads_view_only_user_never_sees_financial_kpis(): void
    {
        $this->createLead($this->repA, 'ליד של שרית בדשבורד');

        $deal = $this->createDealWithOpenCollectionTask();

        $response = $this->actingAs($this->repA)->get('/');

        $response->assertOk();
        $response->assertSee('לידים');
        $response->assertSee(route('leads'));
        $response->assertDontSee('יתרת גבייה כוללת');
        $response->assertDontSee('התקבל בפועל');
        $response->assertDontSee("עסקה #{$deal->id}");
    }

    /** 2026-12-22: the balance splits into overdue / not yet due / covered by checks. */
    public function test_balance_splits_overdue_upcoming_and_covered(): void
    {
        $overdue = $this->createDealWithOpenCollectionTask();
        Task::where('deal_id', $overdue->id)->where('task_type', 'collection')->update(['due_at' => now()->subDays(3)]);

        $upcoming = $this->createDealWithOpenCollectionTask();
        Task::where('deal_id', $upcoming->id)->where('task_type', 'collection')->update(['due_at' => now()->addDays(5)]);

        $covered = $this->createDealWithOpenCollectionTask();
        $check = \App\Models\PaymentMethod::create(['name' => "צ'ק", 'type' => 'check', 'is_active' => true]);
        $covered->fresh()->recordPayment($covered->fresh()->version, 200, now()->toDateString(), $check->id, '1001', now()->addMonth()->toDateString());

        $balance = app(\App\Services\DashboardMetrics::class)->balance($this->owner);

        $this->assertEqualsWithDelta(500, $balance['overdue'], 0.01);
        $this->assertGreaterThanOrEqual(500, $balance['upcoming']);
        $this->assertEqualsWithDelta(200, $balance['checks'], 0.01);
        $this->assertEqualsWithDelta($balance['overdue'] + $balance['upcoming'] + $balance['covered'], $balance['total'], 0.01);

        // A leads-only user gets nothing.
        $this->assertSame(0.0, app(\App\Services\DashboardMetrics::class)->balance($this->repA)['total']);
    }

    public function test_sales_and_received_follow_the_period_and_open_their_records(): void
    {
        $deal = $this->createDealWithOpenCollectionTask();
        $cash = \App\Models\PaymentMethod::create(['name' => 'העברה', 'type' => 'bank_transfer', 'is_active' => true]);
        $deal->fresh()->recordPayment($deal->fresh()->version, 150, now()->toDateString(), $cash->id);

        $metrics = app(\App\Services\DashboardMetrics::class);
        [$start, $end] = \App\Services\DashboardMetrics::periodRange('month');
        $this->assertEqualsWithDelta(500, $metrics->sales($this->owner, $start, $end)['amount'], 0.01);
        $this->assertEqualsWithDelta(150, $metrics->received($this->owner, $start, $end)['amount'], 0.01);

        [$prevStart, $prevEnd] = \App\Services\DashboardMetrics::periodRange('prev_month');
        $this->assertSame(0, $metrics->sales($this->owner, $prevStart, $prevEnd)['count']);

        \Livewire\Livewire::actingAs($this->owner)->test('home')
            ->call('openDrill', 'sales')
            ->assertSee('בית ספר עם גבייה פתוחה')
            ->call('setPeriod', 'prev_month')
            ->assertSee('אין רשומות לתקופה הזו');
    }

    public function test_every_drill_down_opens_for_the_owner(): void
    {
        $this->createDealWithOpenCollectionTask();
        $page = \Livewire\Livewire::actingAs($this->owner)->test('home');

        foreach (['sales', 'received', 'balance:all', 'balance:overdue', 'balance:upcoming', 'balance:covered', 'tasks_overdue', 'leads_new', 'leads_open', 'leads_converted', 'followups', 'subs_active', 'subs_behind', 'subs_cancelled'] as $key) {
            $page->call('openDrill', $key)->assertOk()->assertSee('רשומות');
        }

        $page->call('setPeriod', 'custom')->set('from', '2020-01-01')->set('to', '2030-01-01')->call('openDrill', 'sales')->assertSee('בית ספר עם גבייה פתוחה');
    }

    public function test_the_bell_lists_integration_failures_and_marks_them_handled(): void
    {
        $op = \App\Models\ExternalOperation::create([
            'system' => 'summit', 'operation_type' => 'payment_sync', 'trigger_source' => 'scheduled_job',
            'status' => \App\Models\ExternalOperation::STATUS_FAILED, 'error_message' => 'תקלת בדיקה', 'completed_at' => now(),
        ]);

        $bell = \Livewire\Livewire::actingAs($this->owner)->test('notifications-bell')->assertSee('תקלת בדיקה');
        $bell->call('dismiss', 'op-'.$op->id)->assertDontSee('תקלת בדיקה');
        $this->assertNotNull($op->fresh()->dismissed_at);

        // Not for a sales rep.
        $op->update(['dismissed_at' => null]);
        \Livewire\Livewire::actingAs($this->repA)->test('notifications-bell')->assertDontSee('תקלת בדיקה');
    }

    public function test_top_bar_search_lands_on_the_search_page_with_the_term(): void
    {
        $this->createLead($this->owner, 'בית ספר חיפוש עליון');

        $this->actingAs($this->owner)->get('/search?q='.urlencode('חיפוש עליון'))->assertOk()->assertSee('בית ספר חיפוש עליון');
        $this->actingAs($this->owner)->get('/customers')->assertSee('חיפוש גלובלי')->assertSee('התרעות');
    }

    // ----- helpers -----

    private function createLead(User $assignedUser, string $schoolName): Lead
    {
        $status = StatusDefinition::firstOrCreate(
            ['scope' => 'lead', 'name' => Lead::NEW_STATUS_NAME],
            ['is_active' => true, 'sort_order' => 1],
        );

        $school = School::create(['name' => $schoolName]);

        return Lead::create([
            'school_id' => $school->id,
            'assigned_user_id' => $assignedUser->id,
            'status_id' => $status->id,
            'email' => 'lead'.random_int(1, 999999).'@example.com',
            'phone' => '050-'.random_int(1000000, 9999999),
        ]);
    }

    private function createDealWithOpenCollectionTask(): Deal
    {
        $lead = $this->createLead($this->owner, 'בית ספר עם גבייה פתוחה');
        $customer = $lead->convertToCustomer(app(ActivityLogger::class));
        $program = Program::create([
            'name' => 'תוכנית לבדיקת דשבורד '.random_int(1, 999999),
            'price' => 500, 'is_premium' => false, 'is_subscription_type' => false, 'is_active' => true,
        ]);
        $deal = Deal::createForCustomer($customer, $program, null, 500);

        Task::create([
            'user_id' => $this->owner->id, 'deal_id' => $deal->id, 'customer_id' => $deal->customer_id,
            'task_type' => 'collection', 'status' => 'open', 'title' => 'משימת גבייה', 'due_at' => now()->subDay(),
        ]);

        return $deal;
    }
}
