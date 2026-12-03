<?php

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\User;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Read-only, chronological view of ActivityLog (FR-7.17–FR-7.19). Deliberately
 * has no edit/delete affordance anywhere — the model itself refuses both
 * (see App\Models\ActivityLog::booted()).
 */
new
#[Layout('layouts.app', ['title' => 'יומן פעילות — כפיים'])]
class extends Component
{
    use WithPagination;

    /** Several users at once — nothing ticked means everyone. */
    public array $filterUserIds = [];
    public array $filterCustomerIds = [];
    public array $filterTypes = [];
    public string $fromDate = '';
    public string $toDate = '';

    /**
     * Stage 19 hardening (FR-7.1-7.6 permission-gate exhaustiveness audit):
     * the activity log surfaces every business event across leads,
     * customers, deals, payments, etc. — genuinely sensitive, and
     * previously had no gate at all (harmless only because MVP's one real
     * role is full-access; a future limited role like "עובדת מכירות" would
     * otherwise be able to read the whole business's history through it).
     */
    public function mount(): void
    {
        abort_unless(auth()->user()->can('activity-log.view'), 403);
    }

    public function updatedFilterUserIds(): void
    {
        $this->resetPage();
    }

    public function updatedFilterCustomerIds(): void
    {
        $this->resetPage();
    }

    public function updatedFilterTypes(): void
    {
        $this->resetPage();
    }

    public function updatedFromDate(): void
    {
        $this->resetPage();
    }

    public function updatedToDate(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function entries()
    {
        return ActivityLog::with(['user', 'customer.school', 'lead.school'])
            ->when($this->filterUserIds, fn ($q) => $q->whereIn('user_id', array_map('intval', $this->filterUserIds)))
            ->when($this->filterCustomerIds, fn ($q) => $q->whereIn('customer_id', array_map('intval', $this->filterCustomerIds)))
            ->when($this->filterTypes, fn ($q) => $q->whereIn('activity_type', array_map('strval', $this->filterTypes)))
            ->when($this->fromDate !== '', fn ($q) => $q->whereDate('occurred_at', '>=', $this->fromDate))
            ->when($this->toDate !== '', fn ($q) => $q->whereDate('occurred_at', '<=', $this->toDate))
            ->orderByDesc('occurred_at')
            ->paginate(25);
    }

    /** Customers that have log entries, by school name. */
    #[Computed]
    public function filterCustomers(): array
    {
        return Customer::with('school')
            ->whereIn('id', ActivityLog::whereNotNull('customer_id')->distinct()->select('customer_id'))
            ->get()
            ->mapWithKeys(fn ($c) => [$c->id => $c->school?->name ?? "לקוחה #{$c->id}"])
            ->sort()
            ->all();
    }

    /** Activity types that occur in the log, by their Hebrew label. */
    #[Computed]
    public function filterTypeOptions(): array
    {
        return ActivityLog::distinct()->pluck('activity_type')
            ->mapWithKeys(fn ($type) => [$type => ActivityLog::typeLabel($type)])
            ->sort()
            ->all();
    }

    #[Computed]
    public function filterUsers()
    {
        return User::orderBy('name')->get();
    }
};
?>

<div>
    <div class="topbar">
        <div>
            <h1 class="mb-0.5">יומן פעילות</h1>
        </div>
    </div>

    <div class="filter-row">
        <x-multi-filter searchable model="filterUserIds" label="משתמשת" all-label="הכל" :selected="$filterUserIds"
            :options="$this->filterUsers->pluck('name', 'id')->all()" />
        <x-multi-filter searchable model="filterCustomerIds" label="לקוחה" all-label="כל הלקוחות" :selected="$filterCustomerIds"
            :options="$this->filterCustomers" />
        <x-multi-filter searchable model="filterTypes" label="סוג פעולה" all-label="כל הפעולות" :selected="$filterTypes"
            :options="$this->filterTypeOptions" />
        <div>
            <label for="fromDate">מתאריך</label>
            <input type="date" id="fromDate" wire:model.live="fromDate">
        </div>
        <div>
            <label for="toDate">עד תאריך</label>
            <input type="date" id="toDate" wire:model.live="toDate">
        </div>
    </div>

    <div class="card" style="padding:0; overflow:hidden">
        <div class="table-scroll">
        <table>
            <thead>
                <tr>
                    <th>תאריך ושעה</th>
                    <th>משתמשת</th>
                    <th>לקוחה</th>
                    <th>סוג פעולה</th>
                    <th>תיאור</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($this->entries as $entry)
                    <tr>
                        <td class="ltr-num" style="direction:ltr; text-align:right">{{ $entry->occurred_at->format('d/m/Y H:i') }}</td>
                        <td>
                            @if ($entry->isManual())
                                {{ $entry->user?->name ?? '—' }}
                            @else
                                מערכת חיצונית <span class="actor-auto">אוטומטי</span>
                            @endif
                        </td>
                        <td>
                            @if ($entry->customer)
                                <a href="{{ route('customer-detail', $entry->customer) }}">{{ $entry->customer->school?->name ?? "לקוחה #{$entry->customer_id}" }}</a>
                            @elseif ($entry->lead)
                                <a href="{{ route('lead-detail', $entry->lead) }}">{{ $entry->lead->school?->name ?? "ליד #{$entry->lead_id}" }}</a> <span class="text-text-secondary">(ליד)</span>
                            @else
                                —
                            @endif
                        </td>
                        <td><span class="badge badge-info">{{ \App\Models\ActivityLog::typeLabel($entry->activity_type) }}</span></td>
                        <td>{{ $entry->description }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-text-secondary">אין רשומות יומן פעילות התואמות לסינון.</td></tr>
                @endforelse
            </tbody>
        </table>
        </div>
    </div>

    <div class="mt-4">{{ $this->entries->links() }}</div>
</div>
