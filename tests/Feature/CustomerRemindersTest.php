<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\ExternalIntegrationSetting;
use App\Models\Lead;
use App\Models\Role;
use App\Models\School;
use App\Models\StatusDefinition;
use App\Models\Task;
use App\Models\User;
use App\Services\DashboardMetrics;
use App\Services\DashboardSummary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** Personal reminders on the customer card, handed to a chosen user. */
class CustomerRemindersTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $worker;

    private User $leadsOnly;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-23 10:00:00');

        $this->owner = $this->user('בעלת העסק', '*');
        $this->worker = $this->user('נועה', 'customers');
        $this->leadsOnly = $this->user('דינה', 'leads');

        $school = School::create(['name' => 'אורות']);
        $status = StatusDefinition::create(['scope' => 'customer', 'name' => 'פעילה', 'is_active' => true, 'sort_order' => 1]);
        $leadStatus = StatusDefinition::firstOrCreate(['scope' => 'lead', 'name' => Lead::NEW_STATUS_NAME], ['is_active' => true, 'sort_order' => 1]);
        $lead = Lead::create(['school_id' => $school->id, 'assigned_user_id' => $this->owner->id, 'status_id' => $leadStatus->id, 'email' => 'a@example.com', 'phone' => '050-1234567']);
        $this->customer = Customer::create(['school_id' => $school->id, 'lead_id' => $lead->id, 'status_id' => $status->id, 'converted_at' => now()]);
    }

    public function test_a_reminder_shows_on_the_chosen_users_dashboard_when_its_date_comes(): void
    {
        $this->add($this->worker, '2026-12-30')->assertHasNoErrors()->assertSee('להתקשר למנהלת')->assertSee('לטיפול: נועה');

        $task = Task::sole();
        $this->assertSame([$this->worker->id, $this->customer->id, 'reminder'], [$task->user_id, $task->customer_id, $task->task_type]);
        $this->assertNull($this->dashboardItem($this->worker));

        $this->travelTo('2026-12-30 09:00:00');
        $item = $this->dashboardItem($this->worker);
        $this->assertSame(['היום', 'לקוחה · אורות', route('customer-detail', $this->customer)], [$item['badge'], $item['subtitle'], $item['url']]);
        $this->assertNull($this->dashboardItem($this->owner));

        // Past its date it stays there, and is in the overdue tasks too.
        $this->travelTo('2027-01-03 09:00:00');
        $this->assertSame('באיחור', $this->dashboardItem($this->worker)['badge']);
        $row = app(DashboardMetrics::class)->overdueTasksQuery($this->worker)->sole();
        $this->assertSame($task->id, $row->id);

        Livewire::actingAs($this->worker)->test('customer-detail', ['customer' => $this->customer])->call('completeReminder', $task->id);
        $this->assertTrue($task->fresh()->isDone());
        $this->assertNull($this->dashboardItem($this->worker));
    }

    public function test_user_and_date_are_required_and_the_user_must_be_able_to_open_the_card(): void
    {
        $page = $this->add($this->leadsOnly, '')->assertHasErrors(['reminderUserId', 'reminderDueAt']);
        $this->assertSame([$this->owner->id, $this->worker->id], $page->instance()->reminderUsers->pluck('id')->sort()->values()->all());

        $this->worker->update(['is_active' => false]);
        $this->add($this->worker, '2026-12-30')->assertHasErrors('reminderUserId');
        $this->assertSame(0, Task::count());
    }

    public function test_editing_hands_it_to_another_user_and_cancelling_removes_it(): void
    {
        $this->add($this->worker, '2026-12-23');
        $task = Task::sole();
        $task->update(['reminder_sent_at' => now()]);

        $page = Livewire::actingAs($this->owner)->test('customer-detail', ['customer' => $this->customer])
            ->call('editReminder', $task->id)->assertSet('reminderDueAt', '2026-12-23')
            ->set('reminderUserId', (string) $this->owner->id)->call('saveReminder')
            ->assertHasNoErrors()->assertSet('editingReminderId', null);

        $this->assertSame(1, Task::count());
        $this->assertNull($task->fresh()->reminder_sent_at);
        $this->assertNotNull($this->dashboardItem($this->owner));
        $this->assertNull($this->dashboardItem($this->worker));

        $page->call('cancelReminder', $task->id)->assertDontSee('להתקשר למנהלת');
        $this->assertSoftDeleted($task);
        $this->assertNull($this->dashboardItem($this->owner));
    }

    public function test_the_morning_email_goes_to_the_chosen_user_and_links_to_the_customer(): void
    {
        ExternalIntegrationSetting::updateOrCreate(['system' => 'smove'], ['is_active' => true, 'settings' => ['api_key' => 'x']]);
        Http::fake(fn ($request) => Http::response($request->method() === 'GET' ? [] : ['id' => 42], 200));
        $this->add($this->worker, '2026-12-23');

        $this->artisan('tasks:send-reminders')->assertSuccessful();

        $this->assertNotNull(Task::sole()->reminder_sent_at);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/Campaigns')
            && str_contains($request['body'], e(route('customer-detail', $this->customer)))
            && str_contains($request['body'], 'תזכורת בלקוחה · אורות'));
        Http::assertSent(fn ($request) => str_contains($request->url(), '/Contacts') && $request->method() === 'POST' && $request['email'] === $this->worker->email);
    }

    private function add(User $for, string $dueAt)
    {
        return Livewire::actingAs($this->owner)->test('customer-detail', ['customer' => $this->customer])
            ->set('reminderTitle', 'להתקשר למנהלת')->set('reminderUserId', (string) $for->id)->set('reminderDueAt', $dueAt)
            ->call('saveReminder');
    }

    private function dashboardItem(User $user): ?array
    {
        return app(DashboardSummary::class)->attentionItems($user->fresh())->first(fn ($item) => str_contains($item['label'], 'להתקשר למנהלת'));
    }

    private function user(string $name, string $resource): User
    {
        $role = Role::create(['name' => 'תפקיד '.$name, 'is_active' => true]);
        $role->permissions()->create(['resource' => $resource, 'action' => '*', 'is_allowed' => true]);

        return User::create(['name' => $name, 'email' => 'u'.$role->id.'@kapaim.test', 'password' => 'password', 'role_id' => $role->id, 'is_active' => true]);
    }
}
