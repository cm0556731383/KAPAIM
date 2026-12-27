<?php

use App\Concerns\CleansEmails;
use App\Concerns\Notifies;
use App\Models\Bundle;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\Program;
use App\Models\School;
use App\Models\StatusDefinition;
use App\Services\ActivityLogger;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

new
#[Layout('layouts.app', ['title' => 'לידים — כפיים'])]
class extends Component
{
    use CleansEmails;
    use Notifies;

    // ===== סינון ===== (each filter takes several values — nothing ticked means all)
    public string $filterName = '';
    public array $filterCities = [];
    public array $filterSourceIds = [];
    public array $filterStatusIds = [];
    /** "program:{id}" / "bundle:{id}" — same encoding as ⚡lead-detail's itemToAttach. */
    public array $filterItems = [];

    // ===== ליד חדש (יצירה מהירה — FR-1.2: מייל+טלפון בלבד חובה) =====
    public string $newSchoolName = '';
    public string $newSchoolPhone = '';
    public string $newContactName = '';
    public string $newEmail = '';
    public string $newPhone = '';
    public string $newSourceId = '';
    public string $newNotes = '';
    /** Requested programs/bundles ticked in the window — "program:{id}" / "bundle:{id}". */
    public array $newItems = [];

    /**
     * Business-rule error (FR-7.25 "הודעת שגיאה עסקית") — e.g. blocking a
     * duplicate creation because the school already has a lead (FR-1.9).
     */
    public ?string $leadError = null;

    /**
     * Non-blocking "possible duplicate" warning (FR-1.9, fuzzy match) —
     * shown but does not stop creation.
     */
    public ?string $duplicateWarning = null;

    /**
     * The school typed in is already a customer (2026-11-30): its id, while
     * the user is asked whether this is a purchase of a new program — then
     * a lead is opened for it again (Lead::openForReturningCustomer()).
     */
    public ?int $returningCustomerId = null;

    public function mount(): void
    {
        // Build-plan 13: a "leads.view"-only role (future "עובדת מכירות") may
        // also open this page — the leads() query below scopes what such a
        // user actually sees to their own not-yet-converted assignments;
        // leads-all.view holders (owner/secretary) are unaffected, unfiltered.
        $user = auth()->user();
        abort_unless($user->can('leads.view'), 403);
    }

    /**
     * FR-1.2/FR-1.3/FR-1.9: creates a lead requiring only email+phone; when a
     * school name is given, "search before create" blocks an exact-duplicate
     * school (the repeat inquiry is logged on the existing lead instead) and
     * warns — without blocking — on a fuzzy-duplicate school name/phone.
     */
    public function addLead(ActivityLogger $activityLogger, bool $confirmedReturning = false): void
    {
        $this->leadError = null;
        $this->duplicateWarning = null;
        $this->returningCustomerId = null;

        $this->cleanEmails('newEmail');

        $data = $this->validate([
            'newEmail' => ['required', 'email', 'max:255'],
            'newPhone' => ['required', 'string', 'max:50', new \App\Rules\Phone],
            'newContactName' => ['nullable', 'string', 'max:255'],
            // A contact belongs to a school, as on the lead card.
            'newSchoolName' => ['nullable', 'required_with:newContactName', 'string', 'max:255'],
            'newSchoolPhone' => ['nullable', 'string', 'max:50', new \App\Rules\Phone],
            'newSourceId' => ['nullable', 'exists:lead_sources,id'],
            'newNotes' => ['nullable', 'string'],
            'newItems' => ['array'],
            'newItems.*' => [\Illuminate\Validation\Rule::in([
                ...$this->programs->map(fn ($p) => "program:{$p->id}"),
                ...$this->bundles->map(fn ($b) => "bundle:{$b->id}"),
            ])],
        ], [
            'newSchoolName.required_with' => 'כדי לשמור שם איש קשר יש למלא גם שם בית ספר.',
            'newItems.*.in' => 'אחת התוכניות שנבחרו כבר לא פעילה — יש לבחור מחדש מהרשימה.',
        ], [
            'newEmail' => 'דוא"ל',
            'newPhone' => 'טלפון',
            'newSchoolName' => 'שם בית הספר',
        ]);

        $school = null;
        $schoolName = trim($data['newSchoolName'] ?? '');
        $schoolPhone = $data['newSchoolPhone'] ?: null;

        if ($schoolName !== '') {
            $exactSchool = Lead::findExactDuplicateSchool($schoolName, $schoolPhone ?? $data['newPhone']);

            $existingCustomer = $exactSchool?->customer;

            // Already a customer, with no new inquiry of hers being tracked:
            // ask whether it's a purchase of a new program before reopening.
            if ($existingCustomer && ! Lead::openReturningLeadFor($existingCustomer)) {
                if (! $confirmedReturning) {
                    $this->returningCustomerId = $existingCustomer->id;
                    $this->dispatch('close-modals');
                    $this->dispatch('open-modal', name: 'returning-customer');

                    return;
                }

                $lead = Lead::openForReturningCustomer($existingCustomer, [
                    'assigned_user_id' => auth()->id(),
                    'lead_source_id' => $data['newSourceId'] ?: null,
                    'email' => $data['newEmail'],
                    'phone' => $data['newPhone'],
                    'notes' => $data['newNotes'] ?: null,
                ], $activityLogger);

                $this->addNewLeadContact($lead, $activityLogger);
                $this->attachNewLeadItems($lead, $activityLogger);
                $lead->joinPrimaryMailingList();

                $this->reset(['newContactName', 'newSchoolName', 'newSchoolPhone', 'newEmail', 'newPhone', 'newSourceId', 'newNotes', 'newItems']);
                $this->dispatch('close-modals');
                $this->redirect(route('lead-detail', $lead), navigate: false);

                return;
            }

            if ($exactSchool) {
                $existingLead = Lead::where('school_id', $exactSchool->id)->latest('id')->first();

                if ($existingLead) {
                    $this->leadError = "קיים כבר ליד עבור \"{$exactSchool->name}\" — הפנייה נרשמה על הליד הקיים ולא נוצר ליד כפול.";

                    $activityLogger->log('lead.repeat_inquiry', "פנייה חוזרת מ\"{$exactSchool->name}\" נרשמה על ליד קיים #{$existingLead->id}", [
                        'lead_id' => $existingLead->id,
                        'school_id' => $exactSchool->id,
                    ]);

                    unset($this->leads);

                    return;
                }

                $school = $exactSchool;
            } else {
                $fuzzySchool = Lead::findFuzzyDuplicateSchool($schoolName, $schoolPhone);

                if ($fuzzySchool) {
                    $this->duplicateWarning = "כפילות אפשרית: קיים כבר בית ספר בשם דומה — \"{$fuzzySchool->name}\". נא לוודא שאין כפילות לפני יצירת ליד חדש.";
                    // FR-7.23 — non-blocking, doesn't stop lead creation below;
                    // pops up on the new lead's card, which opens next.
                    session()->flash('leadDuplicateWarning', $this->duplicateWarning);
                }

                $school = School::create(['name' => $schoolName, 'phone' => $schoolPhone]);
            }
        }

        $newStatus = StatusDefinition::firstOrCreate(
            ['scope' => 'lead', 'name' => Lead::NEW_STATUS_NAME],
            ['is_active' => true, 'sort_order' => 1],
        );

        $lead = Lead::create([
            'school_id' => $school?->id,
            'assigned_user_id' => auth()->id(),
            'lead_source_id' => $data['newSourceId'] ?: null,
            'status_id' => $newStatus->id,
            'email' => $data['newEmail'],
            'phone' => $data['newPhone'],
            'notes' => $data['newNotes'] ?: null,
        ]);

        $school?->fillContactDetailsIfBlank($lead->email, $lead->phone);

        $this->addNewLeadContact($lead, $activityLogger);
        $this->attachNewLeadItems($lead, $activityLogger);

        // FR-1.17 — stub, see Lead::joinPrimaryMailingList() (stage 10).
        $lead->joinPrimaryMailingList();

        $activityLogger->log('lead.created', 'נוצר ליד חדש: '.($school?->name ?? $lead->email), [
            'lead_id' => $lead->id,
            'school_id' => $school?->id,
        ]);

        $this->reset(['newContactName', 'newSchoolName', 'newSchoolPhone', 'newEmail', 'newPhone', 'newSourceId', 'newNotes', 'newItems']);

        session()->flash('leadCreated', 'ליד חדש נוצר בהצלחה.');
        $this->dispatch('close-modals');
        $this->redirect(route('lead-detail', $lead), navigate: false);
    }

    /** The programs/bundles ticked in the new-lead window, saved as the lead's interests. */
    private function attachNewLeadItems(Lead $lead, ActivityLogger $activityLogger): void
    {
        $programs = $this->programs->whereIn('id', $this->filterItemIds('program:', $this->newItems));
        $bundles = $this->bundles->whereIn('id', $this->filterItemIds('bundle:', $this->newItems));

        $lead->interestedPrograms()->syncWithoutDetaching($programs->modelKeys());
        $lead->interestedBundles()->syncWithoutDetaching($bundles->modelKeys());

        foreach ($programs as $program) {
            $activityLogger->log('lead.program_interest_added', "התעניינות בתוכנית \"{$program->name}\" נוספה לליד #{$lead->id}", ['lead_id' => $lead->id]);
        }

        foreach ($bundles as $bundle) {
            $activityLogger->log('lead.bundle_interest_added', "התעניינות במארז \"{$bundle->name}\" נוספה לליד #{$lead->id}", ['lead_id' => $lead->id]);
        }
    }

    /**
     * The contact named in the new-lead window, with the lead's email/phone.
     * On a returning customer's lead it isn't flagged primary, so joining the
     * customer card doesn't add a second primary contact there.
     */
    private function addNewLeadContact(Lead $lead, ActivityLogger $activityLogger): void
    {
        $name = trim($this->newContactName);

        if ($name === '' || ! $lead->school_id) {
            return;
        }

        $returning = $lead->returning_customer_id !== null;

        \App\Models\Contact::create([
            'school_id' => $lead->school_id,
            'lead_id' => $returning ? $lead->id : null,
            'name' => $name,
            'email' => $lead->email,
            'phone' => $lead->phone,
            'is_primary' => ! $returning,
        ]);

        $activityLogger->log('contact.created', "נוסף איש קשר \"{$name}\" לבית ספר \"{$lead->school?->name}\"", [
            'lead_id' => $lead->id, 'school_id' => $lead->school_id,
        ]);
    }

    /** The user confirmed: a purchase of a new program by the existing customer. */
    public function confirmReturningCustomer(ActivityLogger $activityLogger): void
    {
        $this->addLead($activityLogger, true);
    }

    /** Not a new purchase — just a repeat inquiry, logged on the customer's lead. */
    public function declineReturningCustomer(ActivityLogger $activityLogger): void
    {
        $customer = \App\Models\Customer::with('school')->find($this->returningCustomerId);
        $this->returningCustomerId = null;
        $this->dispatch('close-modals');

        if ($customer) {
            $activityLogger->log('lead.repeat_inquiry', "פנייה חוזרת מ\"{$customer->school?->name}\" נרשמה על כרטיס הלקוחה", [
                'lead_id' => $customer->lead_id, 'customer_id' => $customer->id, 'school_id' => $customer->school_id,
            ]);
            $this->notifyInfo('הפנייה נרשמה בכרטיס הלקוחה ולא נפתח ליד.');
        }

        $this->reset(['newContactName', 'newSchoolName', 'newSchoolPhone', 'newEmail', 'newPhone', 'newSourceId', 'newNotes', 'newItems']);
    }

    #[Computed]
    public function returningCustomer(): ?\App\Models\Customer
    {
        return $this->returningCustomerId
            ? \App\Models\Customer::with('school')->withCount('deals')->find($this->returningCustomerId)
            : null;
    }

    #[Computed]
    public function leads()
    {
        $user = auth()->user();

        return Lead::query()
            ->with(['school', 'status', 'source', 'assignedUser', 'interestedPrograms', 'interestedBundles', 'followUps'])
            ->whereNull('converted_at')
            ->when(! $user->can('leads-all.view'), fn ($q) => $q->where('assigned_user_id', $user->id))
            ->when(trim($this->filterName) !== '', fn ($q) => $q->whereHas('school', fn ($sq) => $sq->where('name', 'like', '%'.trim($this->filterName).'%')))
            ->when($this->filterCities, fn ($q) => $q->whereHas('school', fn ($sq) => $sq->whereIn('city', $this->filterCities)))
            ->when($this->filterSourceIds, fn ($q) => $q->whereIn('lead_source_id', array_map('intval', $this->filterSourceIds)))
            // Any of the ticked items. A program also matches a lead interested
            // in a bundle (e.g. the annual subscription) that includes it.
            ->when($this->filterItems, function ($q) {
                $programIds = $this->filterItemIds('program:');
                $bundleIds = $this->filterItemIds('bundle:');

                $q->where(fn ($outer) => $outer
                    ->when($programIds, fn ($o) => $o
                        ->orWhereHas('interestedPrograms', fn ($pq) => $pq->whereIn('programs.id', $programIds))
                        ->orWhereHas('interestedBundles.programs', fn ($pq) => $pq->whereIn('programs.id', $programIds)))
                    ->when($bundleIds, fn ($o) => $o->orWhereHas('interestedBundles', fn ($bq) => $bq->whereIn('bundles.id', $bundleIds)))
                    ->when(! $programIds && ! $bundleIds, fn ($o) => $o->whereRaw('1 = 0')));
            })
            ->when(
                $this->filterStatusIds,
                fn ($q) => $q->whereIn('status_id', array_map('intval', $this->filterStatusIds)),
                // No status explicitly chosen: default to hiding closed-lost
                // leads rather than showing every status unfiltered.
                fn ($q) => $q->whereHas('status', fn ($sq) => $sq->where('name', '!=', Lead::CLOSED_NO_SALE_STATUS_NAME)),
            )
            ->orderBy(School::select('name')->whereColumn('schools.id', 'leads.school_id'))
            ->orderBy('id')
            ->get();
    }

    /** The ids of the ticked items (the list's filter by default) with this prefix ("program:" / "bundle:"). */
    private function filterItemIds(string $prefix, ?array $items = null): array
    {
        return collect($items ?? $this->filterItems)
            ->filter(fn ($item) => str_starts_with((string) $item, $prefix))
            ->map(fn ($item) => (int) substr($item, strlen($prefix)))
            ->values()->all();
    }

    #[Computed]
    public function cities()
    {
        $user = auth()->user();

        return School::whereNotNull('city')->where('city', '!=', '')
            ->when(! $user->can('leads-all.view'), fn ($q) => $q->whereHas(
                'leads', fn ($lq) => $lq->where('assigned_user_id', $user->id)->whereNull('converted_at')
            ))
            ->distinct()->orderBy('city')->pluck('city');
    }

    #[Computed]
    public function sources()
    {
        return LeadSource::where('is_active', true)->orderBy('name')->get();
    }

    #[Computed]
    public function programs()
    {
        return Program::where('is_active', true)->orderBy('name')->get();
    }

    #[Computed]
    public function bundles()
    {
        return Bundle::where('is_active', true)->orderBy('name')->get();
    }

    #[Computed]
    public function statuses()
    {
        return StatusDefinition::where('scope', 'lead')->where('is_active', true)->orderBy('sort_order')->get();
    }

};
?>

<div>
    <div class="topbar">
        <div>
            <h1 class="mb-0.5">לידים</h1>
        </div>
        <x-modal trigger-label="+ ליד חדש" title="ליד חדש">
            <form wire:submit="addLead" class="form-grid">
                <div class="full">
                    <label for="newContactName">שם איש קשר (אופציונלי)</label>
                    <input type="text" id="newContactName" wire:model="newContactName">
                    @error('newContactName') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                </div>
                <div>
                    <label for="newEmail">דוא"ל</label>
                    <input type="text" id="newEmail" wire:model="newEmail" class="ltr-num" dir="ltr" placeholder="contact@example.com">
                    @error('newEmail') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                </div>
                <div>
                    <label for="newPhone">טלפון</label>
                    <input type="text" id="newPhone" wire:model="newPhone" class="ltr-num" dir="ltr" placeholder="050-0000000">
                    @error('newPhone') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                </div>
                <div>
                    <label for="newSchoolName">שם בית הספר (אופציונלי)</label>
                    <input type="text" id="newSchoolName" wire:model="newSchoolName" placeholder="למשל: בית ספר יובלים">
                    @error('newSchoolName') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                </div>
                <div>
                    <label for="newSchoolPhone">טלפון בית הספר (אופציונלי)</label>
                    <input type="text" id="newSchoolPhone" wire:model="newSchoolPhone" class="ltr-num" dir="ltr">
                </div>
                <div>
                    <label for="newSourceId">מקור פנייה</label>
                    <select id="newSourceId" wire:model="newSourceId">
                        <option value="">— ללא —</option>
                        @foreach ($this->sources as $source)
                            <option value="{{ $source->id }}">{{ $source->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-multi-filter model="newItems" label="תוכניות מבוקשות" all-label="ללא" :selected="$newItems"
                        :groups="[
                            'תוכניות' => $this->programs->mapWithKeys(fn ($p) => ['program:'.$p->id => $p->name])->all(),
                            'מארזים' => $this->bundles->mapWithKeys(fn ($b) => ['bundle:'.$b->id => $b->name])->all(),
                        ]" />
                    @error('newItems.*') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                </div>
                <div class="full">
                    <label for="newNotes">הערות</label>
                    <textarea id="newNotes" wire:model="newNotes" rows="2"></textarea>
                </div>
                <div class="full"><button type="submit" class="btn btn-primary">+ ליד חדש</button></div>
            </form>
        </x-modal>
    </div>

    {{-- Outside the topbar: a third item there pushed the "+ ליד חדש" button to the middle. --}}
    <x-modal name="returning-customer" title="לקוחה קיימת">
        @if ($this->returningCustomer)
            <p style="margin-top:0">
                <strong>{{ $this->returningCustomer->school?->name }}</strong> כבר לקוחה במערכת ({{ $this->returningCustomer->deals_count }} עסקאות).
                האם מדובר בתהליך רכישה של תוכנית חדשה ללקוחה קיימת?
            </p>
            <p>
                אם כן, ייפתח כרטיס ליד חדש למעקב. הנתונים יצטרפו לכרטיס הלקוחה רק אחרי אישור הצעת המחיר או המרה ידנית.
            </p>
            <div style="display:flex; gap:var(--sp-sm); flex-wrap:wrap">
                <button type="button" class="btn btn-primary" wire:click="confirmReturningCustomer">כן, לפתוח ליד למעקב</button>
                <button type="button" class="btn btn-ghost" wire:click="declineReturningCustomer">לא, רק לרשום פנייה חוזרת</button>
                <a href="{{ route('customer-detail', $this->returningCustomer) }}" class="btn btn-ghost">לכרטיס הלקוחה</a>
            </div>
        @endif
    </x-modal>


    {{-- ===== סינון ===== --}}
    <div class="filter-row">
        <div>
            <label for="filterName">שם בית ספר</label>
            <input type="text" id="filterName" wire:model.live.debounce.400ms="filterName" placeholder="חיפוש לפי שם...">
        </div>
        <x-multi-filter model="filterCities" label="עיר" all-label="כל הערים" :selected="$filterCities"
            :options="$this->cities->combine($this->cities)->all()" />
        <x-multi-filter model="filterSourceIds" label="מקור פנייה" all-label="כל המקורות" :selected="$filterSourceIds"
            :options="$this->sources->pluck('name', 'id')->all()" />
        <x-multi-filter model="filterStatusIds" label="סטטוס" all-label="כל הסטטוסים" :selected="$filterStatusIds"
            :options="$this->statuses->pluck('name', 'id')->all()" />
        <x-multi-filter model="filterItems" label="תוכנית / מארז מבוקש" all-label="כל התוכניות והמארזים" :selected="$filterItems"
            :groups="[
                'תוכניות' => $this->programs->mapWithKeys(fn ($p) => ['program:'.$p->id => $p->name])->all(),
                'מארזים' => $this->bundles->mapWithKeys(fn ($b) => ['bundle:'.$b->id => $b->name])->all(),
            ]" />
    </div>

    <div class="card" style="padding:0; overflow:hidden; margin-bottom: var(--sp-lg)">
        <div class="table-scroll">
        <table>
            <thead>
                <tr>
                    <th>בית ספר</th>
                    <th>איש קשר ראשי</th>
                    <th>מקור פנייה</th>
                    <th>תוכניות מבוקשות</th>
                    <th>סטטוס</th>
                    <th>מטפלת</th>
                    <th>Follow Up הבא</th>
                    <th>עדכון אחרון</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($this->leads as $lead)
                    @php
                        $primaryContact = $lead->school ? $lead->cardContacts()->orderByDesc('is_primary')->orderBy('id')->when(! $lead->returning_customer_id, fn ($q) => $q->where('is_primary', true))->first() : null;
                        $nextFollowUp = $lead->followUps->whereNotNull('next_at')->sortBy('next_at')->first();
                    @endphp
                    <tr class="row-link {{ $lead->isInterestedInSubscription() ? 'is-subscription' : '' }}" @if ($lead->isInterestedInSubscription()) title="מתעניינים במנוי" @endif onclick="window.location='{{ route('lead-detail', $lead) }}'">
                        <td>{{ $lead->school?->name ?? '— (ללא בית ספר) —' }}@if ($lead->returning_customer_id) <span class="badge badge-primary">לקוחה קיימת</span>@endif</td>
                        <td>{{ $primaryContact ? $primaryContact->name.($primaryContact->role ? ', '.$primaryContact->role : '') : '—' }}</td>
                        <td>{{ $lead->source?->name ?? '—' }}</td>
                        <td>
                            <div class="chip-list">
                                @foreach ($lead->interestedPrograms as $program)
                                    <span class="chip">{{ $program->name }}</span>
                                @endforeach
                                @foreach ($lead->interestedBundles as $bundle)
                                    <span class="chip">מארז: {{ $bundle->name }}</span>
                                @endforeach
                                @if ($lead->interestedPrograms->isEmpty() && $lead->interestedBundles->isEmpty() && ! $lead->requested_programs_text)
                                    —
                                @endif
                            </div>
                            @if ($lead->requested_programs_text)
                                <div style="font-size:var(--fs-small)" title="{{ $lead->requested_programs_text }}">{{ \Illuminate\Support\Str::limit($lead->requested_programs_text, 60) }}</div>
                            @endif
                        </td>
                        <td><span class="badge {{ Lead::badgeClassForStatusName($lead->status?->name) }}">{{ $lead->status?->name }}@if ($lead->sub_status) · {{ $lead->sub_status }} @endif</span></td>
                        <td>{{ $lead->assignedUser?->name ?? '—' }}</td>
                        <td class="ltr-num">{{ $nextFollowUp?->next_at?->format('d/m/Y') ?? '—' }}</td>
                        <td class="ltr-num">{{ $lead->updated_at->format('d/m/Y') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-text-secondary">אין לידים התואמים לסינון.</td></tr>
                @endforelse
            </tbody>
        </table>
        </div>
    </div>

</div>
