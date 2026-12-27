<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Deal;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\MaterialDelivery;
use App\Models\Program;
use App\Models\Role;
use App\Models\School;
use App\Models\StatusDefinition;
use App\Models\Task;
use App\Models\User;
use App\Services\DashboardSummary;
use App\Services\DealTasks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/** Putting a task off to tomorrow or another date (App\Services\TaskPostponer, ⚡postpone-task). */
class PostponeTaskTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Lead $lead;

    private Customer $customer;

    private Deal $deal;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-15 09:00:00');

        $this->owner = $this->user('*', '*');
        $school = School::create(['name' => 'אורות']);
        $status = fn (string $scope, string $name) => StatusDefinition::firstOrCreate(['scope' => $scope, 'name' => $name], ['is_active' => true, 'sort_order' => 1])->id;
        $this->lead = Lead::create([
            'school_id' => $school->id, 'assigned_user_id' => $this->owner->id, 'status_id' => $status('lead', Lead::NEW_STATUS_NAME),
            'lead_source_id' => LeadSource::create(['name' => 'אתר', 'is_active' => true])->id, 'email' => 'a@orot.test', 'phone' => '0500000000',
        ]);
        $this->customer = Customer::create(['school_id' => $school->id, 'lead_id' => $this->lead->id, 'status_id' => $status('customer', 'פעילה'), 'converted_at' => now()]);
        $program = Program::create(['name' => 'תוכנית', 'price' => 100, 'is_premium' => false, 'is_subscription_type' => false, 'is_active' => true]);
        $this->deal = Deal::create([
            'customer_id' => $this->customer->id, 'program_id' => $program->id, 'agreed_amount' => 100, 'version' => 1, 'purchased_at' => now(),
            'status_id' => $status('deal', 'חדשה'),
        ]);
    }

    private function user(string $resource, string $action): User
    {
        $role = Role::create(['name' => "{$resource}.{$action}", 'is_active' => true]);
        $role->permissions()->create(['resource' => $resource, 'action' => $action, 'is_allowed' => true]);

        return User::create(['name' => 'משתמשת', 'email' => uniqid().'@kapaim.test', 'password' => 'password', 'role_id' => $role->id, 'is_active' => true]);
    }

    private function task(array $values = []): Task
    {
        return Task::create($values + ['user_id' => $this->owner->id, 'task_type' => 'reminder', 'status' => 'open', 'title' => 'להתקשר', 'due_at' => now()]);
    }

    private function postpone(string $item, string $date = 'tomorrow', ?User $user = null)
    {
        return Livewire::actingAs($user ?? $this->owner)->test('postpone-task')->call('postpone', $item, $date);
    }

    /** @return list<string> the work screen's items, as named to the postponer */
    private function items(): array
    {
        return app(DashboardSummary::class)->attentionItems($this->owner)->pluck('postpone')->all();
    }

    public function test_every_kind_of_task_leaves_the_list_and_comes_back_on_its_date(): void
    {
        $delivery = MaterialDelivery::withoutEvents(fn () => MaterialDelivery::create([
            'customer_id' => $this->customer->id, 'program_id' => $this->deal->program_id, 'sent_at' => now(),
            'status_id' => StatusDefinition::create(['scope' => 'material_delivery', 'name' => MaterialDelivery::STATUS_NOT_OPENED, 'is_active' => true, 'sort_order' => 1])->id,
        ]));
        $followUp = FollowUp::create(['lead_id' => $this->lead->id, 'user_id' => $this->owner->id, 'occurred_at' => now(), 'next_at' => now()]);
        $keys = ['followup:'.$followUp->id, 'materials:'.$delivery->id];

        foreach ([
            ['lead_id' => $this->lead->id], ['customer_id' => $this->customer->id], ['customer_id' => $this->customer->id, 'task_type' => 'smove_missing'],
            ['deal_id' => $this->deal->id, 'task_type' => DealTasks::COLLECTION], ['deal_id' => $this->deal->id, 'task_type' => DealTasks::SEND_CONTRACT],
            ['deal_id' => $this->deal->id, 'task_type' => DealTasks::SEND_MATERIALS],
        ] as $values) {
            $keys[] = 'task:'.$this->task($values)->id;
        }

        $this->assertEqualsCanonicalizing($keys, $this->items());

        foreach ($keys as $key) {
            $this->postpone($key, '2026-06-20')->assertReturned(true)->assertDispatched('task-postponed');
            $this->assertNotContains($key, $this->items());
        }

        Carbon::setTestNow('2026-06-19 09:00:00');
        $this->assertSame([], $this->items());

        Carbon::setTestNow('2026-06-20 09:00:00');
        $this->assertEqualsCanonicalizing($keys, $this->items());
    }

    public function test_tomorrow_moves_the_due_date_and_is_logged(): void
    {
        $task = $this->task(['reminder_sent_at' => now()]);
        $this->postpone('task:'.$task->id);

        $this->assertSame('2026-06-16', $task->fresh()->due_at->toDateString());
        $this->assertNull($task->fresh()->reminder_sent_at);
        $this->assertDatabaseHas('activity_logs', ['activity_type' => 'task.postponed', 'task_id' => $task->id]);
    }

    public function test_a_past_or_missing_date_is_refused(): void
    {
        $task = $this->task();

        foreach (['2026-06-14', '', 'x'] as $date) {
            $this->postpone('task:'.$task->id, $date)->assertReturned(false);
        }

        $this->assertNull($task->fresh()->snoozed_until);
    }

    public function test_editing_the_date_afterwards_cancels_the_postponement(): void
    {
        $task = $this->task();
        $this->postpone('task:'.$task->id, '2026-07-01');
        $task->fresh()->update(['due_at' => '2026-06-15']);

        $this->assertContains('task:'.$task->id, $this->items());
    }

    public function test_only_her_own_reminder_can_be_moved_without_edit_permission(): void
    {
        $viewer = $this->user('customers', 'view');
        $own = $this->task(['user_id' => $viewer->id, 'customer_id' => $this->customer->id]);
        $other = $this->task(['customer_id' => $this->customer->id]);
        $collection = $this->task(['user_id' => $viewer->id, 'deal_id' => $this->deal->id, 'task_type' => DealTasks::COLLECTION]);

        $this->postpone('task:'.$own->id, user: $viewer)->assertReturned(true);
        $this->postpone('task:'.$other->id, user: $viewer)->assertReturned(false);
        $this->postpone('task:'.$collection->id, user: $viewer)->assertReturned(false);
        $this->assertNull($other->fresh()->snoozed_until);
        $this->assertNull($collection->fresh()->snoozed_until);
    }

    public function test_the_weekly_renewal_waits_for_a_postponed_collection_task(): void
    {
        // An invoice went out and isn't paid: collection is due.
        $this->deal->update(['status_id' => StatusDefinition::create(['scope' => 'deal', 'name' => Deal::INVOICE_SENT_STATUS_NAME, 'is_active' => true, 'sort_order' => 2])->id]);
        DealTasks::sync($this->deal);
        $task = Task::where('task_type', DealTasks::COLLECTION)->sole();
        $this->postpone('task:'.$task->id, '2026-07-05');

        Carbon::setTestNow('2026-07-05 00:00:00');
        $this->artisan('collections:process');
        $this->assertFalse($task->fresh()->isDone());

        Carbon::setTestNow('2026-07-12 00:00:00');
        $this->artisan('collections:process');
        $this->assertTrue($task->fresh()->isDone());
    }

    public function test_the_icon_is_on_the_work_screen_and_the_bell_only(): void
    {
        $reminder = $this->task(['customer_id' => $this->customer->id]);
        $collection = $this->task(['deal_id' => $this->deal->id, 'task_type' => DealTasks::COLLECTION, 'due_at' => now()->subDay()]);
        $smove = $this->task(['customer_id' => $this->customer->id, 'task_type' => 'smove_missing']);
        $act = Livewire::actingAs($this->owner);

        $act->test('home')->assertSeeHtml('task:'.$reminder->id)->assertSeeHtml('task:'.$collection->id)
            ->call('openDrill', 'tasks_overdue')->assertOk()->call('openDrill', 'balance:all')->assertOk();
        $act->test('notifications-bell')->assertSeeHtml('task:'.$smove->id);
        $act->test('customer-detail', ['customer' => $this->customer])->assertDontSeeHtml('class="postpone-btn"');
        $act->test('lead-detail', ['lead' => $this->lead])->assertDontSeeHtml('class="postpone-btn"');
        $act->test('collections')->assertDontSeeHtml('class="postpone-btn"');
    }

    private function handle(string $item, ?User $user = null)
    {
        return Livewire::actingAs($user ?? $this->owner)->test('postpone-task')->call('handle', $item);
    }

    public function test_handled_items_never_come_back(): void
    {
        $delivery = MaterialDelivery::withoutEvents(fn () => MaterialDelivery::create([
            'customer_id' => $this->customer->id, 'program_id' => $this->deal->program_id, 'sent_at' => now(),
            'status_id' => StatusDefinition::create(['scope' => 'material_delivery', 'name' => MaterialDelivery::STATUS_NOT_OPENED, 'is_active' => true, 'sort_order' => 1])->id,
        ]));
        $followUp = FollowUp::create(['lead_id' => $this->lead->id, 'user_id' => $this->owner->id, 'occurred_at' => now(), 'next_at' => now()]);
        $keys = ['followup:'.$followUp->id, 'materials:'.$delivery->id, 'task:'.$this->task(['customer_id' => $this->customer->id])->id];

        foreach ($keys as $key) {
            $this->assertContains($key, $this->items());
            $this->handle($key)->assertReturned(true)->assertDispatched('task-postponed');
        }

        Carbon::setTestNow('2026-09-01 09:00:00');
        $this->assertSame([], $this->items());
        $this->assertSame(3, \App\Models\ActivityLog::where('activity_type', 'task.handled')->count());
    }

    public function test_a_handled_collection_task_is_not_reopened_but_its_debt_still_counts(): void
    {
        $this->deal->update(['status_id' => StatusDefinition::create(['scope' => 'deal', 'name' => Deal::INVOICE_SENT_STATUS_NAME, 'is_active' => true, 'sort_order' => 2])->id]);
        DealTasks::sync($this->deal);
        $balance = fn () => app(\App\Services\DashboardMetrics::class)->balance($this->owner)['total'];
        $before = $balance();
        $this->assertGreaterThan(0, $before);

        $this->handle('task:'.Task::where('task_type', DealTasks::COLLECTION)->sole()->id);
        Carbon::setTestNow('2026-07-30 00:00:00');
        $this->artisan('collections:process');

        $this->assertSame(1, Task::where('task_type', DealTasks::COLLECTION)->count());
        $this->assertSame($before, $balance());

        // The step ended and is due again: a new task.
        DealTasks::keep($this->deal, DealTasks::COLLECTION, false);
        DealTasks::keep($this->deal, DealTasks::COLLECTION, true);
        $this->assertSame(2, Task::where('task_type', DealTasks::COLLECTION)->count());
    }

    public function test_a_handled_smove_task_returns_only_for_another_missing_contact(): void
    {
        \App\Models\ExternalIntegrationSetting::updateOrCreate(['system' => 'smove'], ['is_active' => true, 'settings' => ['api_key' => 'x', 'list_id' => 111]]);
        \Illuminate\Support\Facades\Http::fake(fn ($r) => str_contains($r->url(), '/Lists/') ? \Illuminate\Support\Facades\Http::response([]) : \Illuminate\Support\Facades\Http::response('', 404));
        \App\Models\MailingMembership::create(['mailing_list_id' => \App\Models\MailingList::primaryList()->id, 'customer_id' => $this->customer->id, 'membership_status' => 'active', 'joined_at' => now()]);
        $contact = fn (string $email) => \App\Models\Contact::create(['school_id' => $this->customer->school_id, 'customer_id' => $this->customer->id, 'name' => 'א', 'email' => $email]);
        $tasks = fn () => Task::where('task_type', 'smove_missing')->where('status', 'open')->count();

        $contact('one@orot.test');
        $this->artisan('smove:link-contacts');
        $this->handle('task:'.Task::where('task_type', 'smove_missing')->sole()->id);
        $this->artisan('smove:link-contacts');
        $this->assertSame(0, $tasks());

        $contact('two@orot.test');
        $this->artisan('smove:link-contacts');
        $this->assertSame(1, $tasks());
    }

    public function test_handling_needs_edit_permission(): void
    {
        $collection = $this->task(['deal_id' => $this->deal->id, 'task_type' => DealTasks::COLLECTION]);
        $this->handle('task:'.$collection->id, $this->user('payments', 'view'))->assertReturned(false);
        $this->assertFalse($collection->fresh()->isDone());
    }
}
