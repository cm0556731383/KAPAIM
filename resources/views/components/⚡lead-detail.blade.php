<?php

use App\Concerns\CleansEmails;
use App\Concerns\Notifies;
use App\Models\Bundle;
use App\Models\Contact;
use App\Models\Document;
use App\Models\DocumentTemplate;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadInteraction;
use App\Models\LeadSource;
use App\Models\Program;
use App\Support\DealLines;
use App\Models\School;
use App\Models\StatusDefinition;
use App\Models\Task;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

new
#[Layout('layouts.app', ['title' => 'כרטיס ליד — כפיים'])]
class extends Component
{
    use CleansEmails;
    use Notifies;

    public Lead $lead;

    // ===== פרטי בית ספר (עריכה) =====
    public bool $editingSchool = false;
    public string $schoolName = '';
    public string $schoolCity = '';
    public string $schoolAddress = '';
    public string $schoolPhone = '';
    public string $schoolEmail = '';

    // ===== פרטי ליד =====
    public string $leadSourceId = '';
    public string $leadNotes = '';

    // ===== שיוך ליד (FR-7.5 — הקצאה ידנית, leads-all.edit בלבד) =====
    public string $assignedUserId = '';

    /** @see Lead::findFuzzyDuplicateSchool() */
    public ?string $duplicateWarning = null;

    /**
     * Business-rule error (FR-7.25) from Lead::convertToCustomer() — e.g.
     * blocking a re-conversion (FR-1.15) or a conversion with no school yet.
     */
    public ?string $conversionError = null;

    // ===== סטטוס =====
    public string $selectedStatusId = '';
    public string $selectedSubStatus = '';

    // ===== תוכניות מבוקשות (תוכניות ומארזים) =====
    /** "program:{id}" or "bundle:{id}" — one picker for both, same encoding as the customer card's new-deal form. */
    public string $itemToAttach = '';

    /** Free text beside the list, for what isn't in the catalog. */
    public string $requestedProgramsText = '';

    // ===== הצעת מחיר — נשלחת מהליד, לפני ההמרה (בעלת העסק, 2026-10-27) =====
    /** "program:{id}" or "bundle:{id}", same encoding as itemToAttach. */
    /** The add-item picker of the quote window. */
    public string $quoteItem = '';

    /** The quote's programs/bundles — App\Support\DealLines lines (2026-11-24). */
    public array $quoteLines = [];

    /** Classes-per-grade price tier the quote is priced by ('1-2'/'3-4'/'5-6'). */
    public string $quoteClassTier = '1-2';
    public string $quoteStudentsCount = '';
    public string $quoteTemplateId = '';
    public ?string $quoteError = null;

    // ===== אנשי קשר =====
    public string $contactName = '';
    public string $contactRole = '';
    public string $contactPhone = '';
    public string $contactPhoneSecondary = '';
    public string $contactEmail = '';
    public string $contactEmailSecondary = '';
    public bool $contactIsPrimary = false;
    public bool $contactIsAccountingContact = false;
    public ?int $editingContactId = null;

    // ===== אינטראקציות (LEAD_INTERACTION) =====
    public string $interactionType = '';
    public string $interactionSummary = '';
    public string $interactionResult = '';

    // ===== Follow Up (FOLLOW_UP) =====
    public string $followUpSummary = '';
    public string $followUpResult = '';
    public string $followUpNextAt = '';

    // ===== תזכורות אישיות (TASK) =====
    /** Timeline item being edited inline: "interaction:{id}" / "follow_up:{id}". */
    public ?string $editingTimelineItem = null;

    public string $editInteractionType = '';
    public string $editSummary = '';
    public string $editResult = '';
    public string $editNextAt = '';

    public ?int $editingTaskId = null;
    public string $editTaskTitle = '';
    public string $editTaskDescription = '';
    public string $editTaskDueAt = '';

    public string $taskTitle = '';
    public string $taskDescription = '';
    public string $taskDueAt = '';

    public function mount(Lead $lead): void
    {
        // Build-plan 13: resource-level gate first (leads.view — a
        // "עובדת מכירות" has it without leads-all.view), then
        // the record-level LeadPolicy::view() check (a non-dotted ability,
        // so it falls through Gate::before to the actual Policy) — this is
        // what enforces "own assigned, not-yet-converted leads only" for a
        // user without leads-all.view, and revokes access the instant FR-7.4 fires.
        $user = auth()->user();
        abort_unless($user->can('leads.view'), 403);
        abort_unless($user->can('view', $lead), 403);

        $this->lead = $lead->load('school');
        $this->syncSchoolFields();
        $this->leadSourceId = (string) ($lead->lead_source_id ?? '');
        $this->leadNotes = (string) $lead->notes;
        $this->requestedProgramsText = (string) $lead->requested_programs_text;
        $this->selectedStatusId = (string) $lead->status_id;
        $this->selectedSubStatus = (string) $lead->sub_status;
        $this->assignedUserId = (string) ($lead->assigned_user_id ?? '');

        // Just created in the leads page's window, which opens this card.
        $this->duplicateWarning = session('leadDuplicateWarning');
        if ($created = session('leadCreated')) {
            $this->notifySuccess($created);
        }
    }

    /**
     * FR-1.15/FR-2.3/FR-8.2: the only place a lead becomes a customer — see
     * Lead::convertToCustomer() for the actual business rules/logging.
     */
    /**
     * A converted lead is history — its customer card is where work goes on
     * (the lead's interactions and tasks show there too). Every write from
     * this page is blocked the same way as for a view-only user.
     */
    public function hydrate(): void
    {
        if ($this->lead->converted_at) {
            \App\Support\ReadOnlyGuard::enable('leads', 'ליד זה הומר ללקוחה ולכן הכרטיס לקריאה בלבד — ההמשך בכרטיס הלקוחה.');
        }
    }

    public function convertToCustomer(ActivityLogger $activityLogger): void
    {
        $this->conversionError = null;

        try {
            $customer = $this->lead->convertToCustomer($activityLogger);
        } catch (\RuntimeException $e) {
            // A second click that lost the race: the conversion already happened.
            if ($existing = $this->lead->fresh()->convertedCustomer()) {
                $this->redirect(route('customer-detail', $existing), navigate: false);

                return;
            }

            $this->conversionError = $e->getMessage();

            return;
        }

        $this->redirect(route('customer-detail', $customer), navigate: false);
    }

    // ----- הצעת מחיר -----

    /** Opens on what the lead asked about, with its price — both still changeable. */
    public function openQuoteForm(): void
    {
        $this->quoteError = null;
        $this->resetValidation();

        $this->quoteStudentsCount = '';
        $this->quoteClassTier = Program::classTierFor($this->lead->school?->classes_per_grade) ?? '1-2';
        $this->quoteTemplateId = (string) ($this->quoteTemplates->first()?->id ?? '');
        $this->quoteItem = '';
        $this->quoteLines = [];

        // Opens on everything the lead asked about.
        foreach ($this->lead->interestedPrograms as $program) {
            $this->quoteLines = DealLines::add($this->quoteLines, "program:{$program->id}", $this->quotePriceFor(...));
        }
        foreach ($this->lead->interestedBundles as $bundle) {
            $this->quoteLines = DealLines::add($this->quoteLines, "bundle:{$bundle->id}", $this->quotePriceFor(...));
        }

        $this->dispatch('open-modal', name: 'lead-quote');
    }

    public function updatedQuoteItem(): void
    {
        $this->quoteLines = DealLines::add($this->quoteLines, $this->quoteItem, $this->quotePriceFor(...));
        $this->quoteItem = '';
    }

    public function removeQuoteLine(int $index): void
    {
        unset($this->quoteLines[$index]);
        $this->quoteLines = array_values($this->quoteLines);
    }

    public function updatedQuoteClassTier(): void
    {
        $this->quoteLines = DealLines::reprice($this->quoteLines, $this->quotePriceFor(...));
    }

    private function quotePriceFor(?Program $program, ?Bundle $bundle): float
    {
        return ($program ?? $bundle)->priceForClassTier(array_key_exists($this->quoteClassTier, Program::CLASS_TIERS) ? $this->quoteClassTier : null);
    }

    /**
     * Creates the quote as a draft on this lead and opens it — the document
     * screen is where recipients are set, the email previewed and it's sent.
     * See Document::generateForLead() for the rules and for what the
     * recipient's confirmation does (converts the lead, opens the deal).
     */
    public function createQuote(): void
    {
        $this->quoteError = null;

        $data = $this->validate([
            ...DealLines::rules('quoteLines'),
            'quoteLines.*.amount' => ['required', 'numeric', 'gt:0', \App\Support\Money::maxRule()],
            'quoteStudentsCount' => ['nullable', 'integer', 'min:0'],
            'quoteTemplateId' => ['required'],
            'quoteClassTier' => ['required', \Illuminate\Validation\Rule::in(array_keys(Program::CLASS_TIERS))],
        ], [], DealLines::attributes('quoteLines') + ['quoteClassTier' => 'מספר כיתות', 'quoteStudentsCount' => 'מספר תלמידות', 'quoteTemplateId' => 'תבנית']);

        $template = $this->quoteTemplates->firstWhere('id', (int) $data['quoteTemplateId']);

        if (! $template) {
            $this->quoteError = 'לא נמצאה תבנית פעילה של הצעת מחיר — יש להגדיר אחת תחילה בהגדרות, בלשונית תבניות מסמכים.';

            return;
        }

        try {
            $document = Document::generateForLeadWithItems(
                $this->lead,
                $template,
                DealLines::toItems($this->quoteLines),
                $data['quoteStudentsCount'] !== null && $data['quoteStudentsCount'] !== '' ? (int) $data['quoteStudentsCount'] : null,
                $data['quoteClassTier'],
            );
        } catch (\RuntimeException $e) {
            $this->quoteError = $e->getMessage();

            return;
        }

        $this->redirect(route('document-view', $document), navigate: false);
    }

    #[Computed]
    public function quoteTemplates()
    {
        return DocumentTemplate::where('is_active', true)->where('document_type', 'quote')->orderBy('name')->orderBy('id')->get();
    }

    /** This lead's quotes — including any already confirmed into a deal. */
    #[Computed]
    public function quotes()
    {
        return Document::where('lead_id', $this->lead->id)->with('deal')->orderByDesc('id')->get();
    }

    #[Computed]
    public function quotePrograms()
    {
        return Program::where('is_active', true)->orderBy('name')->get();
    }

    #[Computed]
    public function quoteBundles()
    {
        return Bundle::where('is_active', true)->orderBy('name')->get();
    }

    private function syncSchoolFields(): void
    {
        $school = $this->lead->school;
        $this->schoolName = $school?->name ?? '';
        $this->schoolCity = $school?->city ?? '';
        $this->schoolAddress = $school?->address ?? '';
        // Falls back to the email/phone entered when the lead was opened, so
        // they're pre-filled here and saved onto the school on first save.
        $this->schoolPhone = (string) $this->lead->cardPhone();
        $this->schoolEmail = (string) $this->lead->cardEmail();
    }

    // ----- פרטי בית ספר -----

    public function saveSchool(ActivityLogger $activityLogger): void
    {
        $this->duplicateWarning = null;

        // A returning customer's school is the customer card's — edited there.
        if ($this->lead->returning_customer_id) {
            $this->editingSchool = false;

            return;
        }

        $this->cleanEmails('schoolEmail');

        $data = $this->validate([
            'schoolName' => ['required', 'string', 'max:255'],
            'schoolCity' => ['nullable', 'string', 'max:255'],
            'schoolAddress' => ['nullable', 'string', 'max:255'],
            'schoolPhone' => ['nullable', 'string', 'max:50', new \App\Rules\Phone],
            'schoolEmail' => ['nullable', 'email', 'max:255'],
        ], [], ['schoolName' => 'שם המוסד']);

        $school = $this->lead->school;

        if (! $school) {
            // FR-1.9 "search before create" also applies when a school is
            // attached to an existing lead for the first time.
            $exact = Lead::findExactDuplicateSchool($data['schoolName'], $data['schoolPhone'] ?: null);

            if ($exact) {
                $school = $exact;
            } else {
                $fuzzy = Lead::findFuzzyDuplicateSchool($data['schoolName'], $data['schoolPhone'] ?: null);

                if ($fuzzy) {
                    $this->duplicateWarning = "כפילות אפשרית: קיים כבר בית ספר בשם דומה — \"{$fuzzy->name}\". נא לוודא שאין כפילות.";
                    // FR-7.23 — non-blocking, doesn't stop the school update below.
                    $this->notifyInfo($this->duplicateWarning);
                }

                $school = School::create(['name' => $data['schoolName']]);
            }

            $this->lead->update(['school_id' => $school->id]);
        }

        $school->update([
            'name' => $data['schoolName'],
            'city' => $data['schoolCity'] ?: null,
            'address' => $data['schoolAddress'] ?: null,
            'phone' => $data['schoolPhone'] ?: null,
            'email' => $data['schoolEmail'] ?: null,
        ]);

        $activityLogger->log('lead.school_updated', "עודכנו פרטי בית ספר עבור ליד #{$this->lead->id}: {$school->name}", [
            'lead_id' => $this->lead->id,
            'school_id' => $school->id,
        ]);

        // School name feeds the Smove contact's display name — re-push so
        // an edit here doesn't leave Smove showing a stale name.
        $this->lead->joinPrimaryMailingList();

        $this->lead->refresh()->load('school');
        $this->syncSchoolFields();
        $this->editingSchool = false;
    }

    // ----- פרטי ליד (מקור, הערות) -----

    public function saveLeadDetails(ActivityLogger $activityLogger): void
    {
        $data = $this->validate([
            'leadSourceId' => ['nullable', 'exists:lead_sources,id'],
            'leadNotes' => ['nullable', 'string'],
        ]);

        $this->lead->update([
            'lead_source_id' => $data['leadSourceId'] ?: null,
            'notes' => $data['leadNotes'] ?: null,
        ]);

        $activityLogger->log('lead.updated', "עודכנו פרטי ליד #{$this->lead->id}", ['lead_id' => $this->lead->id]);

        $this->lead->refresh();
    }

    // ----- שיוך ליד (FR-7.5) -----

    /**
     * Manual half of FR-7.5 (the landing-page-automatic half is stage 12's
     * territory). Gated on leads-all.edit only — a "עובדת מכירות" without
     * leads-all.edit has no route to this method at all (no control rendered
     * for her, and this check re-verifies it server-side regardless).
     */
    public function assignUser(ActivityLogger $activityLogger): void
    {
        abort_unless(auth()->user()->can('leads-all.edit'), 403);

        $data = $this->validate(['assignedUserId' => ['nullable', 'exists:users,id']]);

        $oldUser = $this->lead->assignedUser;
        $newUserId = $data['assignedUserId'] ?: null;

        $this->lead->update(['assigned_user_id' => $newUserId]);
        $newUser = $newUserId ? User::find($newUserId) : null;

        $activityLogger->log('lead.assigned', "ליד #{$this->lead->id} שויך מ\"{$oldUser?->name}\" ל\"{$newUser?->name}\"", [
            'lead_id' => $this->lead->id,
            'metadata' => ['old_user_id' => $oldUser?->id, 'new_user_id' => $newUserId],
        ]);

        $this->lead->refresh();
    }

    #[Computed]
    public function activeUsers()
    {
        return User::where('is_active', true)->orderBy('name')->get();
    }

    // ----- סטטוס (FR-1.4, FR-1.5, FR-1.6, FR-1.8) -----

    public function updateStatus(ActivityLogger $activityLogger): void
    {
        // A converted lead's status is frozen — the customer card carries on from here.
        if ($this->lead->converted_at) {
            return;
        }

        $data = $this->validate([
            'selectedStatusId' => ['required', \Illuminate\Validation\Rule::exists('status_definitions', 'id')->where('scope', 'lead')],
            'selectedSubStatus' => ['nullable', 'string', 'max:255'],
        ]);

        $oldStatusName = $this->lead->status?->name;
        $oldSubStatus = $this->lead->sub_status;

        $newStatus = StatusDefinition::findOrFail($data['selectedStatusId']);
        $isYellow = Lead::trafficLightColorForStatusName($newStatus->name) === 'yellow';
        $newSubStatus = $isYellow ? ($data['selectedSubStatus'] ?: null) : null;

        $this->lead->update(['status_id' => $newStatus->id, 'sub_status' => $newSubStatus]);

        $description = "סטטוס ליד #{$this->lead->id} שונה מ\"{$oldStatusName}\" ל\"{$newStatus->name}\"";
        if ($newSubStatus) {
            $description .= " (תת-סטטוס: {$newSubStatus})";
        }

        $activityLogger->log('lead.status_changed', $description, [
            'lead_id' => $this->lead->id,
            'metadata' => [
                'old_status' => $oldStatusName, 'new_status' => $newStatus->name,
                'old_sub_status' => $oldSubStatus, 'new_sub_status' => $newSubStatus,
            ],
        ]);

        $this->lead->refresh();
        $this->selectedSubStatus = (string) $this->lead->sub_status;

        $this->notifySuccess("סטטוס הליד עודכן ל\"{$newStatus->name}\".");
    }

    // ----- תוכניות מבוקשות (LEAD }o--o{ PROGRAM, LEAD }o--o{ BUNDLE) -----

    public function attachItem(ActivityLogger $activityLogger): void
    {
        $this->validate(
            ['itemToAttach' => ['required', 'regex:/^(program|bundle):\d+$/']],
            ['itemToAttach.regex' => 'יש לבחור תוכנית או מארז מהרשימה.'],
            ['itemToAttach' => 'תוכנית / מארז'],
        );

        [$type, $id] = explode(':', $this->itemToAttach, 2);
        $item = $type === 'program' ? Program::find($id) : Bundle::find($id);

        if (! $item) {
            $this->addError('itemToAttach', 'הפריט שנבחר לא נמצא.');

            return;
        }

        $relation = $type === 'program' ? $this->lead->interestedPrograms() : $this->lead->interestedBundles();

        if (! $relation->whereKey($item->id)->exists()) {
            $relation->attach($item->id);

            $label = $type === 'program' ? 'בתוכנית' : 'במארז';
            $activityLogger->log("lead.{$type}_interest_added", "התעניינות {$label} \"{$item->name}\" נוספה לליד #{$this->lead->id}", ['lead_id' => $this->lead->id]);
        }

        $this->reset('itemToAttach');
        $this->lead->refresh();

        if ($bought = $this->alreadyPurchasedFor([['item' => "{$type}:{$item->id}"]])) {
            $this->notifyWarning('הלקוחה כבר רכשה בעבר: '.implode(', ', $bought));
        }
    }

    /**
     * A returning customer's lead (2026-12-10): the programs in these lines
     * that she already bought — see Customer::alreadyPurchasedIn().
     */
    private function alreadyPurchasedFor(array $lines): array
    {
        $customer = $this->lead->isOpenReturningLead() ? $this->lead->returningCustomer : null;

        return $customer && $lines ? $customer->alreadyPurchasedIn($lines) : [];
    }

    /** Interested programs/bundles the returning customer already bought. */
    #[Computed]
    public function interestsAlreadyPurchased(): array
    {
        return $this->alreadyPurchasedFor([
            ...$this->lead->interestedPrograms->map(fn ($program) => ['item' => "program:{$program->id}"]),
            ...$this->lead->interestedBundles->map(fn ($bundle) => ['item' => "bundle:{$bundle->id}"]),
        ]);
    }

    /** Quote lines the returning customer already bought. */
    #[Computed]
    public function quoteAlreadyPurchased(): array
    {
        return $this->alreadyPurchasedFor($this->quoteLines);
    }

    public function saveRequestedProgramsText(ActivityLogger $activityLogger): void
    {
        $data = $this->validate(['requestedProgramsText' => ['nullable', 'string', 'max:5000']], [], ['requestedProgramsText' => 'מלל חופשי']);

        $this->lead->update(['requested_programs_text' => trim((string) $data['requestedProgramsText']) ?: null]);
        $this->requestedProgramsText = (string) $this->lead->requested_programs_text;

        if ($this->lead->wasChanged('requested_programs_text')) {
            $activityLogger->log('lead.updated', "עודכן המלל החופשי של התוכניות המבוקשות בליד #{$this->lead->id}", ['lead_id' => $this->lead->id]);
        }

        $this->notifySuccess('המלל נשמר.');
    }

    public function removeProgram(int $programId, ActivityLogger $activityLogger): void
    {
        $program = Program::find($programId);
        $this->lead->interestedPrograms()->detach($programId);

        $activityLogger->log('lead.program_interest_removed', "התעניינות בתוכנית \"{$program?->name}\" הוסרה מליד #{$this->lead->id}", ['lead_id' => $this->lead->id]);

        $this->lead->refresh();
    }

    public function removeBundle(int $bundleId, ActivityLogger $activityLogger): void
    {
        $bundle = Bundle::find($bundleId);
        $this->lead->interestedBundles()->detach($bundleId);

        $activityLogger->log('lead.bundle_interest_removed', "התעניינות במארז \"{$bundle?->name}\" הוסרה מליד #{$this->lead->id}", ['lead_id' => $this->lead->id]);

        $this->lead->refresh();
    }

    // ----- אנשי קשר (CONTACT) -----

    public function addContact(ActivityLogger $activityLogger): void
    {
        if (! $this->lead->school) {
            $this->addError('contactName', 'יש להוסיף פרטי בית ספר לפני הוספת אנשי קשר.');

            return;
        }

        $data = $this->validateContact();

        $contact = Contact::create(array_merge($data, [
            'school_id' => $this->lead->school->id,
            'lead_id' => $this->lead->returning_customer_id ? $this->lead->id : null,
        ]));

        $activityLogger->log('contact.created', "נוסף איש קשר \"{$contact->name}\" לבית ספר \"{$this->lead->school->name}\"", [
            'lead_id' => $this->lead->id, 'school_id' => $this->lead->school->id,
        ]);

        $this->resetContactForm();
        unset($this->contacts, $this->smovePendingEmails);

        $this->dispatch('close-modals');
        $this->notifySuccess("איש קשר \"{$contact->name}\" נוסף בהצלחה.");
    }

    public function editContact(int $id): void
    {
        $contact = $this->lead->cardContacts()->findOrFail($id);
        $this->editingContactId = $id;
        $this->contactName = $contact->name;
        $this->contactRole = (string) $contact->role;
        $this->contactPhone = (string) $contact->phone;
        $this->contactPhoneSecondary = (string) $contact->phone_secondary;
        $this->contactEmail = (string) $contact->email;
        $this->contactEmailSecondary = (string) $contact->email_secondary;
        $this->contactIsPrimary = $contact->is_primary;
        $this->contactIsAccountingContact = $contact->is_accounting_contact;
    }

    public function updateContact(ActivityLogger $activityLogger): void
    {
        $contact = $this->lead->cardContacts()->findOrFail($this->editingContactId);
        $data = $this->validateContact();

        $contact->update($data);

        $activityLogger->log('contact.updated', "עודכן איש קשר \"{$contact->name}\"", [
            'lead_id' => $this->lead->id, 'school_id' => $contact->school_id,
        ]);

        $this->resetContactForm();
        unset($this->contacts, $this->smovePendingEmails);
    }

    public function cancelContactEdit(): void
    {
        $this->resetContactForm();
    }

    /**
     * Removal is a logical delete (deleted_at), never a real one, and is
     * logged to ACTIVITY_LOG (build-plan 04, 1.3.14).
     */
    public function removeContact(int $id, ActivityLogger $activityLogger): void
    {
        $contact = $this->lead->cardContacts()->findOrFail($id);
        $name = $contact->name;
        $schoolId = $contact->school_id;
        $contact->delete();

        $activityLogger->log('contact.removed', "הוסר איש קשר \"{$name}\" (מחיקה לוגית)", [
            'lead_id' => $this->lead->id, 'school_id' => $schoolId,
        ]);

        if ($this->editingContactId === $id) {
            $this->resetContactForm();
        }

        unset($this->contacts, $this->smovePendingEmails);
        unset($this->recentlyRemovedContacts);

        $this->notifySuccess("איש קשר \"{$name}\" הוסר.");
    }

    /**
     * FR-8.22: restores a contact removed within the last 30 days (see
     * recentlyRemovedContacts() below) via Contact::restore().
     */
    public function restoreContact(int $id, ActivityLogger $activityLogger): void
    {
        $contact = $this->lead->cardContacts()->onlyTrashed()->findOrFail($id);
        $contact->restore($activityLogger);

        unset($this->contacts, $this->smovePendingEmails);
        unset($this->recentlyRemovedContacts);

        $this->notifySuccess("איש קשר \"{$contact->name}\" שוחזר.");
    }

    private function validateContact(): array
    {
        $this->cleanEmails('contactEmail', 'contactEmailSecondary');

        $data = $this->validate([
            'contactName' => ['required', 'string', 'max:255'],
            'contactRole' => ['nullable', 'string', 'max:255'],
            'contactPhone' => ['nullable', 'string', 'max:50', new \App\Rules\Phone],
            'contactPhoneSecondary' => ['nullable', 'string', 'max:50', new \App\Rules\Phone],
            'contactEmail' => ['nullable', 'email', 'max:255'],
            'contactEmailSecondary' => ['nullable', 'email', 'max:255'],
            'contactIsPrimary' => ['boolean'],
            'contactIsAccountingContact' => ['boolean'],
        ], [], ['contactName' => 'שם מלא']);

        return [
            'name' => $data['contactName'],
            'role' => $data['contactRole'] ?: null,
            'phone' => $data['contactPhone'] ?: null,
            'phone_secondary' => $data['contactPhoneSecondary'] ?: null,
            'email' => $data['contactEmail'] ?: null,
            'email_secondary' => $data['contactEmailSecondary'] ?: null,
            'is_primary' => $data['contactIsPrimary'],
            'is_accounting_contact' => $data['contactIsAccountingContact'],
        ];
    }

    private function resetContactForm(): void
    {
        $this->reset([
            'editingContactId', 'contactName', 'contactRole', 'contactPhone',
            'contactPhoneSecondary', 'contactEmail', 'contactEmailSecondary',
            'contactIsPrimary', 'contactIsAccountingContact',
        ]);
    }

    // ----- אינטראקציות (LEAD_INTERACTION) -----

    public function addInteraction(ActivityLogger $activityLogger): void
    {
        $data = $this->validate([
            'interactionType' => ['required', 'string', 'max:255'],
            'interactionSummary' => ['nullable', 'string'],
            'interactionResult' => ['nullable', 'string'],
        ], [], ['interactionType' => 'סוג אינטראקציה']);

        LeadInteraction::create([
            'lead_id' => $this->lead->id,
            'user_id' => auth()->id(),
            'interaction_type' => $data['interactionType'],
            'summary' => $data['interactionSummary'] ?: null,
            'result' => $data['interactionResult'] ?: null,
            'occurred_at' => now(),
        ]);

        $activityLogger->log('lead.interaction_logged', "תועדה אינטראקציה עבור ליד #{$this->lead->id}: {$data['interactionType']}", ['lead_id' => $this->lead->id]);

        $this->reset(['interactionType', 'interactionSummary', 'interactionResult']);
        unset($this->interactions, $this->timeline);

        $this->dispatch('close-modals');
    }

    // ----- Follow Up (FOLLOW_UP) -----

    public function addFollowUp(ActivityLogger $activityLogger): void
    {
        $data = $this->validate([
            'followUpSummary' => ['nullable', 'string'],
            'followUpResult' => ['nullable', 'string'],
            'followUpNextAt' => ['nullable', 'date'],
        ]);

        FollowUp::create([
            'lead_id' => $this->lead->id,
            'user_id' => auth()->id(),
            'occurred_at' => now(),
            'summary' => $data['followUpSummary'] ?: null,
            'result' => $data['followUpResult'] ?: null,
            'next_at' => $data['followUpNextAt'] ?: null,
        ]);

        $activityLogger->log('lead.follow_up_logged', "נרשם Follow Up עבור ליד #{$this->lead->id}", ['lead_id' => $this->lead->id]);

        $this->reset(['followUpSummary', 'followUpResult', 'followUpNextAt']);
        unset($this->followUps, $this->timeline);

        $this->dispatch('close-modals');
    }

    // ----- עריכה / מחיקה של אינטראקציה ו-Follow Up -----

    public function editTimelineItem(string $kind, int $id): void
    {
        $this->resetErrorBag();

        if ($kind === 'interaction') {
            $interaction = $this->lead->interactions()->findOrFail($id);
            $this->editInteractionType = $interaction->interaction_type;
            $this->editSummary = (string) $interaction->summary;
            $this->editResult = (string) $interaction->result;
        } else {
            $followUp = $this->lead->followUps()->findOrFail($id);
            $this->editSummary = (string) $followUp->summary;
            $this->editResult = (string) $followUp->result;
            $this->editNextAt = (string) $followUp->next_at?->format('Y-m-d');
        }

        $this->editingTimelineItem = "{$kind}:{$id}";
    }

    public function cancelTimelineEdit(): void
    {
        $this->reset(['editingTimelineItem', 'editInteractionType', 'editSummary', 'editResult', 'editNextAt']);
    }

    public function updateTimelineItem(ActivityLogger $activityLogger): void
    {
        [$kind, $id] = explode(':', (string) $this->editingTimelineItem) + [null, null];

        if ($kind === 'interaction') {
            $data = $this->validate([
                'editInteractionType' => ['required', 'string', 'max:255'],
                'editSummary' => ['nullable', 'string'],
                'editResult' => ['nullable', 'string'],
            ], [], ['editInteractionType' => 'סוג אינטראקציה']);

            $this->lead->interactions()->findOrFail((int) $id)->update([
                'interaction_type' => $data['editInteractionType'],
                'summary' => $data['editSummary'] ?: null,
                'result' => $data['editResult'] ?: null,
            ]);
            $activityLogger->log('lead.interaction_updated', "עודכנה אינטראקציה עבור ליד #{$this->lead->id}: {$data['editInteractionType']}", ['lead_id' => $this->lead->id]);
        } elseif ($kind === 'follow_up') {
            $data = $this->validate([
                'editSummary' => ['nullable', 'string'],
                'editResult' => ['nullable', 'string'],
                'editNextAt' => ['nullable', 'date'],
            ]);

            $this->lead->followUps()->findOrFail((int) $id)->update([
                'summary' => $data['editSummary'] ?: null,
                'result' => $data['editResult'] ?: null,
                'next_at' => $data['editNextAt'] ?: null,
            ]);
            $activityLogger->log('lead.follow_up_updated', "עודכן Follow Up עבור ליד #{$this->lead->id}", ['lead_id' => $this->lead->id]);
        } else {
            return;
        }

        $this->cancelTimelineEdit();
        unset($this->interactions, $this->followUps, $this->timeline);
    }

    /** A logical delete (deleted_at), logged — same convention as removeContact()/cancelTask(). */
    public function deleteTimelineItem(string $kind, int $id, ActivityLogger $activityLogger): void
    {
        if ($kind === 'interaction') {
            $interaction = $this->lead->interactions()->findOrFail($id);
            $interaction->delete();
            $activityLogger->log('lead.interaction_deleted', "נמחקה אינטראקציה עבור ליד #{$this->lead->id}: {$interaction->interaction_type} (מחיקה לוגית)", ['lead_id' => $this->lead->id]);
        } else {
            $this->lead->followUps()->findOrFail($id)->delete();
            $activityLogger->log('lead.follow_up_deleted', "נמחק Follow Up עבור ליד #{$this->lead->id} (מחיקה לוגית)", ['lead_id' => $this->lead->id]);
        }

        $this->cancelTimelineEdit();
        unset($this->interactions, $this->followUps, $this->timeline);
    }

    // ----- תזכורות אישיות (TASK) -----

    public function addTask(ActivityLogger $activityLogger): void
    {
        $data = $this->validate([
            'taskTitle' => ['required', 'string', 'max:255'],
            'taskDescription' => ['nullable', 'string'],
            'taskDueAt' => ['nullable', 'date'],
        ], [], ['taskTitle' => 'כותרת']);

        $task = Task::create([
            'user_id' => auth()->id(),
            'lead_id' => $this->lead->id,
            'task_type' => 'reminder',
            'status' => \App\Models\Task::STATUS_OPEN,
            'title' => $data['taskTitle'],
            'description' => $data['taskDescription'] ?: null,
            'due_at' => $data['taskDueAt'] ?: null,
        ]);

        $activityLogger->log('task.created', "נוצרה תזכורת \"{$task->title}\" עבור ליד #{$this->lead->id}", ['lead_id' => $this->lead->id, 'task_id' => $task->id]);

        $this->reset(['taskTitle', 'taskDescription', 'taskDueAt']);
        unset($this->tasks);

        $this->dispatch('close-modals');
    }

    public function editTask(int $id): void
    {
        $task = Task::where('lead_id', $this->lead->id)->findOrFail($id);
        $this->editingTaskId = $task->id;
        $this->editTaskTitle = $task->title;
        $this->editTaskDescription = (string) $task->description;
        $this->editTaskDueAt = (string) $task->due_at?->format('Y-m-d');
        $this->resetErrorBag();
    }

    public function cancelTaskEdit(): void
    {
        $this->reset(['editingTaskId', 'editTaskTitle', 'editTaskDescription', 'editTaskDueAt']);
    }

    public function updateTask(ActivityLogger $activityLogger): void
    {
        $data = $this->validate([
            'editTaskTitle' => ['required', 'string', 'max:255'],
            'editTaskDescription' => ['nullable', 'string'],
            'editTaskDueAt' => ['nullable', 'date'],
        ], [], ['editTaskTitle' => 'כותרת']);

        $task = Task::where('lead_id', $this->lead->id)->findOrFail($this->editingTaskId);
        $task->update([
            'title' => $data['editTaskTitle'],
            'description' => $data['editTaskDescription'] ?: null,
            'due_at' => $data['editTaskDueAt'] ?: null,
        ]);

        $activityLogger->log('task.updated', "עודכנה תזכורת \"{$task->title}\"", ['lead_id' => $this->lead->id, 'task_id' => $task->id]);

        $this->cancelTaskEdit();
        unset($this->tasks);
    }

    public function completeTask(int $id, ActivityLogger $activityLogger): void
    {
        $task = Task::where('lead_id', $this->lead->id)->findOrFail($id);
        $task->markDone();

        $activityLogger->log('task.completed', "הושלמה תזכורת \"{$task->title}\"", ['lead_id' => $this->lead->id, 'task_id' => $task->id]);

        unset($this->tasks);
    }

    /**
     * Cancelling a task is a logical delete (deleted_at) — same convention
     * as Contact::delete() above — never a real one, and is logged.
     */
    public function cancelTask(int $id, ActivityLogger $activityLogger): void
    {
        $task = Task::where('lead_id', $this->lead->id)->findOrFail($id);
        $title = $task->title;
        $task->delete();

        $activityLogger->log('task.cancelled', "בוטלה תזכורת \"{$title}\" (מחיקה לוגית)", ['lead_id' => $this->lead->id, 'task_id' => $id]);

        unset($this->tasks);
        unset($this->recentlyRemovedTasks);
    }

    /**
     * FR-8.22: restores a task cancelled within the last 30 days (see
     * recentlyRemovedTasks() below) via Task::restore().
     */
    public function restoreTask(int $id, ActivityLogger $activityLogger): void
    {
        $task = Task::onlyTrashed()->where('lead_id', $this->lead->id)->findOrFail($id);
        $task->restore($activityLogger);

        unset($this->tasks);
        unset($this->recentlyRemovedTasks);

        $this->notifySuccess("התזכורת \"{$task->title}\" שוחזרה.");
    }

    #[Computed]
    public function contacts()
    {
        return $this->lead->school ? $this->lead->cardContacts()->orderByDesc('is_primary')->orderBy('name')->get() : collect();
    }

    /** Emails of this card's contacts still waiting to join Smove (SmovePendingSync). */
    #[Computed]
    public function smovePendingEmails()
    {
        return \App\Models\SmovePendingSync::joiningEmails($this->contacts);
    }

    #[Computed]
    public function interactions()
    {
        return $this->lead->interactions()->orderByDesc('occurred_at')->get();
    }

    #[Computed]
    public function followUps()
    {
        return $this->lead->followUps()->orderByDesc('occurred_at')->get();
    }

    #[Computed]
    public function tasks()
    {
        return $this->lead->tasks()->orderByDesc('created_at')->get();
    }

    /**
     * FR-8.22 recovery panel — contacts removed for this lead's school in
     * roughly the last 30 days (recovery window judgment call — see the
     * "פריטים שהוסרו לאחרונה" panel below).
     */
    #[Computed]
    public function recentlyRemovedContacts()
    {
        if (! $this->lead->school_id) {
            return collect();
        }

        return $this->lead->cardContacts()->onlyTrashed()
            ->where('deleted_at', '>=', now()->subDays(30))
            ->orderByDesc('deleted_at')
            ->get();
    }

    /** FR-8.22 recovery panel — this lead's own reminders cancelled in roughly the last 30 days. */
    #[Computed]
    public function recentlyRemovedTasks()
    {
        return Task::onlyTrashed()
            ->where('lead_id', $this->lead->id)
            ->where('deleted_at', '>=', now()->subDays(30))
            ->orderByDesc('deleted_at')
            ->get();
    }

    #[Computed]
    public function availablePrograms()
    {
        $attachedIds = $this->lead->interestedPrograms()->pluck('programs.id');

        return Program::where('is_active', true)->whereNotIn('id', $attachedIds)->orderBy('name')->get();
    }

    #[Computed]
    public function availableBundles()
    {
        $attachedIds = $this->lead->interestedBundles()->pluck('bundles.id');

        return Bundle::where('is_active', true)->whereNotIn('id', $attachedIds)->orderBy('name')->get();
    }

    #[Computed]
    public function leadStatuses()
    {
        return StatusDefinition::where('scope', 'lead')->where('is_active', true)->orderBy('sort_order')->get();
    }

    #[Computed]
    public function leadSources()
    {
        return LeadSource::where('is_active', true)->orderBy('name')->get();
    }

    /**
     * Merges LEAD_INTERACTION + FOLLOW_UP + the lead's own creation into one
     * chronological feed for the "היסטוריית פעילות ו-Follow Up" card
     * (docs/storyboard/lead-detail.html).
     */
    #[Computed]
    public function timeline()
    {
        $items = collect();

        $items->push([
            'date' => $this->lead->created_at,
            'title' => 'ליד נוצר',
            'body' => $this->lead->source?->name ? "התקבל דרך {$this->lead->source->name}." : 'נוצר ידנית.',
        ]);

        foreach ($this->interactions as $interaction) {
            $items->push([
                'kind' => 'interaction',
                'id' => $interaction->id,
                'date' => $interaction->occurred_at,
                'title' => $interaction->interaction_type,
                'body' => trim(($interaction->summary ?? '').($interaction->result ? ' — '.$interaction->result : '')),
            ]);
        }

        foreach ($this->followUps as $followUp) {
            $items->push([
                'kind' => 'follow_up',
                'id' => $followUp->id,
                'date' => $followUp->occurred_at,
                'title' => 'Follow Up'.($followUp->next_at ? ' · הבא: '.$followUp->next_at->format('d/m/Y') : ''),
                'body' => trim(($followUp->summary ?? '').($followUp->result ? ' — '.$followUp->result : '')),
            ]);
        }

        return $items->sortByDesc('date')->values();
    }
};
?>

<div>
    <div class="topbar">
        <div>
            @if ($lead->converted_at)
                {{-- Conversion is the lead's final state; its last sales status no longer means anything. --}}
                <span class="badge badge-success" style="margin-bottom:8px; display:inline-flex">{{ \App\Models\Lead::CONVERTED_LABEL }} · {{ $lead->converted_at->format('d/m/Y') }}</span>
            @else
                <span class="badge {{ \App\Models\Lead::badgeClassForStatusName($lead->status?->name) }}" style="margin-bottom:8px; display:inline-flex">{{ $lead->status?->name }}@if ($lead->sub_status) · {{ $lead->sub_status }} @endif</span>
            @endif
            <h1>{{ $lead->school?->name ?? $lead->email.' (ללא בית ספר)' }}</h1>
            <p style="color:var(--color-text-secondary); margin:0">נפתח <span class="ltr-num">{{ $lead->created_at->format('d/m/Y') }}</span> · מטפלת: {{ $lead->assignedUser?->name ?? '—' }}</p>
        </div>
        <div style="display:flex; gap:var(--sp-sm)">
            <a href="{{ route('leads') }}" class="btn btn-ghost">חזרה לרשימה</a>
            @if ($convertedCustomer = $lead->convertedCustomer())
                <a href="{{ route('customer-detail', $convertedCustomer) }}" class="btn btn-primary">מעבר לכרטיס הלקוחה</a>
            @elseif ($lead->isOpenReturningLead())
                @if ($lead->returningCustomer)
                    <a href="{{ route('customer-detail', $lead->returningCustomer) }}" class="btn btn-ghost">כרטיס הלקוחה</a>
                @endif
                <button type="button" class="btn btn-primary" wire:click="convertToCustomer" wire:confirm="לצרף את הליד לכרטיס הלקוחה הקיימת? אנשי הקשר והפרטים החדשים מהליד יתווספו לכרטיס הלקוחה.">צירוף לכרטיס הלקוחה</button>
            @else
                <button type="button" class="btn btn-primary" wire:click="convertToCustomer" wire:confirm="להמיר ליד זה ללקוחה? הליד יכול להיות מומר פעם אחת בלבד.">המרה ללקוחה</button>
            @endif
        </div>
    </div>

    @if ($convertedCustomer = $lead->convertedCustomer())
        <div class="mb-8" style="background: var(--color-info-bg); color: var(--color-info); border-radius: var(--radius-control); padding: var(--sp-sm) var(--sp-md); font-size: var(--fs-small); font-weight:500;">
            {{ $lead->returning_customer_id ? 'ליד זה צורף לכרטיס הלקוחה' : 'ליד זה הומר ללקוחה' }}, והכרטיס לקריאה בלבד — ההמשך (שיחות, משימות, אנשי קשר) ב<a href="{{ route('customer-detail', $convertedCustomer) }}" style="color:inherit; text-decoration:underline">כרטיס הלקוחה</a>.
        </div>
    @elseif ($lead->isOpenReturningLead())
        <div class="mb-8" style="background: var(--color-info-bg); color: var(--color-info); border-radius: var(--radius-control); padding: var(--sp-sm) var(--sp-md); font-size: var(--fs-small); font-weight:500;">
            לקוחה קיימת — רכישה חדשה. הנתונים מכאן יצטרפו ל<a href="{{ $lead->returningCustomer ? route('customer-detail', $lead->returningCustomer) : '#' }}" style="color:inherit; text-decoration:underline">כרטיס הלקוחה</a> רק אחרי אישור הצעת המחיר או צירוף ידני.
        </div>
    @endif


    <div class="cols2">
        <div>
            {{-- ===== פרטי בית ספר ===== --}}
            <div class="card" style="margin-bottom:var(--sp-lg)">
                <div class="contact-edit-head">
                    <h3 style="margin:0">פרטי בית ספר</h3>
                    @unless ($lead->returning_customer_id)
                        <button type="button" class="btn btn-ghost btn-sm" wire:click="$toggle('editingSchool')">{{ $editingSchool ? 'ביטול' : 'עריכה' }}</button>
                    @endunless
                </div>

                @if ($editingSchool)
                    <form wire:submit="saveSchool" class="form-grid">
                        <div class="full">
                            <label for="schoolName">שם המוסד</label>
                            <input type="text" id="schoolName" wire:model="schoolName">
                            @error('schoolName') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                        </div>
                        <div>
                            <label for="schoolCity">עיר</label>
                            <input type="text" id="schoolCity" wire:model="schoolCity">
                        </div>
                        <div>
                            <label for="schoolPhone">טלפון</label>
                            <input type="text" id="schoolPhone" wire:model="schoolPhone" class="ltr-num" dir="ltr">
                        </div>
                        <div>
                            <label for="schoolEmail">דוא"ל</label>
                            <input type="text" id="schoolEmail" wire:model="schoolEmail" class="ltr-num" dir="ltr">
                            @error('schoolEmail') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                        </div>
                        <div>
                            <label for="schoolAddress">כתובת</label>
                            <input type="text" id="schoolAddress" wire:model="schoolAddress">
                        </div>
                        <div class="full"><button type="submit" class="btn btn-primary">שמירת פרטי בית ספר</button></div>
                    </form>
                @else
                    <div class="form-grid">
                        <div class="full">
                            <label>שם המוסד</label>
                            <div class="field-box">{{ $lead->school?->name ?? '— טרם הוזן —' }}</div>
                        </div>
                        @unless ($lead->returning_customer_id)
                            <div>
                                <label>עיר</label>
                                <div class="field-box">{{ $lead->school?->city ?? '—' }}</div>
                            </div>
                        @endunless
                        <div>
                            <label>טלפון</label>
                            <div class="field-box ltr-num">{{ $lead->cardPhone() ?: '—' }}</div>
                        </div>
                        <div>
                            <label>דוא"ל</label>
                            <div class="field-box ltr-num">{{ $lead->cardEmail() ?: '—' }}</div>
                        </div>
                        @unless ($lead->returning_customer_id)
                            <div>
                                <label>כתובת</label>
                                <div class="field-box">{{ $lead->school?->address ?? '—' }}</div>
                            </div>
                        @endunless
                    </div>
                @endif
            </div>

            {{-- ===== פרטי ליד: מקור, תוכניות, הערות ===== --}}
            <div class="card" style="margin-bottom:var(--sp-lg)">
                <h3>פרטי הפנייה</h3>
                <form wire:submit="saveLeadDetails" class="form-grid">
                    <div class="full">
                        <label for="leadSourceId">מקור פנייה</label>
                        <select id="leadSourceId" wire:model="leadSourceId">
                            <option value="">— ללא —</option>
                            @foreach ($this->leadSources as $source)
                                <option value="{{ $source->id }}">{{ $source->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="full">
                        <label for="leadNotes">הערות</label>
                        <textarea id="leadNotes" wire:model="leadNotes" rows="3"></textarea>
                    </div>
                    <div class="full"><button type="submit" class="btn btn-secondary">שמירת פרטי הפנייה</button></div>
                </form>

                @can('leads-all.edit')
                    {{-- FR-7.5 — הקצאה ידנית של ליד; רק בעלת גישה מלאה יכולה
                    לשייך/לשנות שיוך, לא עובדת מכירות עצמה. --}}
                    <form wire:submit="assignUser" class="form-grid" style="margin-top:var(--sp-lg)">
                        <div class="full">
                            <label for="assignedUserId">מטפלת בליד</label>
                            <select id="assignedUserId" wire:model="assignedUserId">
                                <option value="">— ללא —</option>
                                @foreach ($this->activeUsers as $activeUser)
                                    <option value="{{ $activeUser->id }}">{{ $activeUser->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="full"><button type="submit" class="btn btn-secondary">עדכון שיוך</button></div>
                    </form>
                @endcan

                <h3 style="margin-top:var(--sp-lg)">תוכניות מבוקשות</h3>
                <div class="chip-list" style="margin-bottom:var(--sp-md)">
                    @foreach ($lead->interestedPrograms as $program)
                        <span class="chip">{{ $program->name }} <button type="button" wire:click="removeProgram({{ $program->id }})" style="background:none;border:0;cursor:pointer;color:inherit;font-weight:700;padding:0 0 0 4px" title="הסרה">×</button></span>
                    @endforeach
                    @foreach ($lead->interestedBundles as $bundle)
                        <span class="chip">מארז: {{ $bundle->name }} <button type="button" wire:click="removeBundle({{ $bundle->id }})" style="background:none;border:0;cursor:pointer;color:inherit;font-weight:700;padding:0 0 0 4px" title="הסרה">×</button></span>
                    @endforeach
                    @if ($lead->interestedPrograms->isEmpty() && $lead->interestedBundles->isEmpty())
                        <span class="text-text-secondary" style="font-size:var(--fs-caption)">— אין תוכניות מבוקשות —</span>
                    @endif
                </div>
                @if ($this->interestsAlreadyPurchased)
                    <div style="background: var(--color-warning-bg); color: var(--color-warning); border-radius: var(--radius-control); padding: var(--sp-sm) var(--sp-md); font-size: var(--fs-small); font-weight:600; margin-bottom:var(--sp-md);">
                        הלקוחה כבר רכשה בעבר: {{ implode(', ', $this->interestsAlreadyPurchased) }}
                    </div>
                @endif
                <form wire:submit="attachItem" style="display:flex; gap:var(--sp-sm)">
                    <select wire:model="itemToAttach" style="flex:1">
                        <option value="">בחרו תוכנית או מארז</option>
                        @if ($this->availablePrograms->isNotEmpty())
                            <optgroup label="תוכניות">
                                @foreach ($this->availablePrograms as $program)
                                    <option value="program:{{ $program->id }}">{{ $program->name }}</option>
                                @endforeach
                            </optgroup>
                        @endif
                        @if ($this->availableBundles->isNotEmpty())
                            <optgroup label="מארזים">
                                @foreach ($this->availableBundles as $bundle)
                                    <option value="bundle:{{ $bundle->id }}">{{ $bundle->name }}</option>
                                @endforeach
                            </optgroup>
                        @endif
                    </select>
                    <button type="submit" class="btn btn-secondary">הוספה</button>
                </form>
                @error('itemToAttach') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                <form wire:submit="saveRequestedProgramsText" class="form-grid" style="margin-top:var(--sp-md)">
                    <div class="full">
                        <label for="requestedProgramsText">מלל חופשי</label>
                        <textarea id="requestedProgramsText" wire:model="requestedProgramsText" rows="3"></textarea>
                        @error('requestedProgramsText') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                    </div>
                    <div class="full"><button type="submit" class="btn btn-secondary">שמירת המלל</button></div>
                </form>
            </div>

            {{-- ===== סטטוס ===== --}}
            <div class="card" style="margin-bottom:var(--sp-lg)">
                <h3>סטטוס ליד (רמזור)</h3>
                <form wire:submit="updateStatus" class="form-grid">
                    <div class="full">
                        <label for="selectedStatusId">סטטוס</label>
                        <div style="display:flex; align-items:center; gap:10px">
                            <select id="selectedStatusId" wire:model="selectedStatusId" style="flex:1">
                                @foreach ($this->leadStatuses as $status)
                                    <option value="{{ $status->id }}">{{ $status->name }}</option>
                                @endforeach
                            </select>
                            @php $previewColor = \App\Models\Lead::trafficLightColorForStatusName(optional($this->leadStatuses->firstWhere('id', (int) $selectedStatusId))->name); @endphp
                            <span class="dot {{ $previewColor }}" title="רמזור: {{ ['green' => 'ירוק', 'yellow' => 'צהוב', 'red' => 'אדום'][$previewColor] ?? '' }}"></span>
                        </div>
                        @error('selectedStatusId') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                    </div>
                    @if ($previewColor === 'yellow')
                        <div class="full sub-status" style="margin-top:0">
                            <label for="selectedSubStatus">תת-סטטוס (צהוב בלבד)</label>
                            <input type="text" id="selectedSubStatus" wire:model="selectedSubStatus" placeholder="למשל: ממתינה לשיחה חוזרת">
                        </div>
                    @endif
                    <div class="full"><button type="submit" class="btn btn-primary">עדכון סטטוס</button></div>
                </form>
            </div>
        </div>

        <div>
            {{-- ===== הצעות מחיר — אישור הצעה ע"י הנמענת ממיר את הליד ללקוחה ופותח עסקה ===== --}}
            <div class="card" style="margin-bottom:var(--sp-lg)">
                <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:var(--sp-sm)">
                    <h3 style="margin:0">הצעות מחיר</h3>
                    @unless ($lead->convertedCustomer())
                        <button type="button" class="btn btn-secondary btn-sm" wire:click="openQuoteForm">+ הצעת מחיר</button>
                    @endunless
                </div>
                @forelse ($this->quotes as $quote)
                    <div class="deal-row">
                        <div>
                            <div style="font-weight:600">{{ $quote->leadOfferItemName() ?? 'הצעת מחיר' }}</div>
                            <div style="font-size:var(--fs-caption); color:var(--color-text-secondary)">
                                נוצרה <span class="ltr-num">{{ $quote->created_at->format('d/m/Y') }}</span>
                                · @if ($quote->confirmed_at) אושרה <span class="ltr-num">{{ $quote->confirmed_at->format('d/m/Y') }}</span> @elseif ($quote->sent_at) נשלחה <span class="ltr-num">{{ $quote->sent_at->format('d/m/Y') }}</span>@if ($quote->viewed_at) · נפתחה @endif @else טיוטה @endif
                            </div>
                        </div>
                        <div style="display:flex; align-items:center; gap:var(--sp-md)">
                            <span class="amount ltr-num">₪{{ number_format((float) ($quote->lead_offer['agreed_amount'] ?? 0), 0) }}</span>
                            @if ($quote->deal)
                                <a href="{{ route('deal-detail', $quote->deal) }}" class="btn btn-ghost btn-sm">לעסקה</a>
                            @else
                                <a href="{{ route('document-view', $quote) }}" class="btn btn-ghost btn-sm">פתיחה</a>
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="text-text-secondary" style="font-size:var(--fs-small); margin:0">
                        @if ($lead->convertedCustomer())
                            הצעת מחיר לרכישה נוספת נשלחת מהעסקה, בכרטיס הלקוחה.
                        @else
                            עוד לא נשלחה הצעת מחיר. כשהנמענת מאשרת את ההצעה בטופס המקוון, הליד מומר ללקוחה ונפתחת עסקה לפי ההצעה.
                        @endif
                    </p>
                @endforelse

                <x-modal name="lead-quote" title="הצעת מחיר חדשה">
                    <form wire:submit="createQuote" class="form-grid">
                        @if ($quoteError)
                            <div class="full" style="background: var(--color-error-bg); color: var(--color-error); border-radius: var(--radius-control); padding: var(--sp-sm) var(--sp-md); font-size: var(--fs-small);">{{ $quoteError }}</div>
                        @endif
                        <div>
                            <label for="quoteClassTier">מספר כיתות בשנתון</label>
                            <select id="quoteClassTier" wire:model.live="quoteClassTier">
                                @foreach (\App\Models\Program::CLASS_TIERS as $tierKey => $tierLabel)
                                    <option value="{{ $tierKey }}">{{ $tierLabel }}</option>
                                @endforeach
                            </select>
                            @error('quoteClassTier') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                        </div>
                        <div>
                            <label for="quoteStudentsCount">מספר תלמידות</label>
                            <input type="text" id="quoteStudentsCount" wire:model="quoteStudentsCount" class="ltr-num" dir="ltr" inputmode="numeric">
                            @error('quoteStudentsCount') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                        </div>
                        @include('components.deal-lines.editor', [
                            'lines' => $quoteLines, 'prop' => 'quoteLines', 'picker' => 'quoteItem', 'remove' => 'removeQuoteLine',
                            'programs' => $this->quotePrograms, 'bundles' => $this->quoteBundles, 'tier' => $quoteClassTier,
                        ])
                        @if ($this->quoteAlreadyPurchased)
                            <div class="full" style="background: var(--color-warning-bg); color: var(--color-warning); border-radius: var(--radius-control); padding: var(--sp-sm) var(--sp-md); font-size: var(--fs-small); font-weight:600;">
                                הלקוחה כבר רכשה בעבר: {{ implode(', ', $this->quoteAlreadyPurchased) }}
                            </div>
                        @endif
                        @if ($this->quoteTemplates->count() > 1)
                            <div class="full">
                                <label for="quoteTemplateId">תבנית</label>
                                <select id="quoteTemplateId" wire:model="quoteTemplateId">
                                    @foreach ($this->quoteTemplates as $template)
                                        <option value="{{ $template->id }}">{{ $template->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @elseif ($this->quoteTemplates->isEmpty())
                            <p class="full" style="color: var(--color-error); font-size: var(--fs-caption); margin:0">אין תבנית פעילה של הצעת מחיר — יש להגדיר אחת בהגדרות, בלשונית תבניות מסמכים.</p>
                        @endif
                        <p class="full text-text-secondary" style="font-size:var(--fs-caption); margin:0">ההצעה תמולא בפרטי בית הספר ואנשי הקשר של הליד. במסך הבא בוחרים נמענים, צופים במייל ושולחים.</p>
                        <div class="full"><button type="submit" class="btn btn-primary">יצירת הצעת המחיר</button></div>
                    </form>
                </x-modal>
            </div>

            {{-- ===== אנשי קשר ===== --}}
            <div class="card" style="margin-bottom:var(--sp-lg)">
                <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:var(--sp-sm)">
                    <h3 style="margin:0">אנשי קשר</h3>
                    @if (! $editingContactId)
                        <x-modal trigger-label="+ איש קשר חדש" trigger-class="btn btn-secondary btn-sm" title="איש קשר חדש">
                            <form wire:submit="addContact" class="form-grid">
                                <div><label>שם מלא</label><input type="text" wire:model="contactName">@error('contactName') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror</div>
                                <div><label>תפקיד</label><input type="text" wire:model="contactRole"></div>
                                <div><label>טלפון ראשי</label><input type="text" class="ltr-num" dir="ltr" wire:model="contactPhone"></div>
                                <div><label>טלפון נוסף</label><input type="text" class="ltr-num" dir="ltr" wire:model="contactPhoneSecondary"></div>
                                <div><label>דוא"ל ראשי</label><input type="text" class="ltr-num" dir="ltr" wire:model="contactEmail"></div>
                                <div><label>דוא"ל נוסף</label><input type="text" class="ltr-num" dir="ltr" wire:model="contactEmailSecondary"></div>
                                <div class="full checkbox-row" style="gap:var(--sp-lg)">
                                    <span class="checkbox-row"><input type="checkbox" id="newContactIsPrimary" wire:model="contactIsPrimary"><label for="newContactIsPrimary" style="margin:0">איש קשר ראשי</label></span>
                                    <span class="checkbox-row"><input type="checkbox" id="newContactIsAccountingContact" wire:model="contactIsAccountingContact"><label for="newContactIsAccountingContact" style="margin:0">גורם חשבונאי</label></span>
                                </div>
                                <div class="full"><button type="submit" class="btn btn-primary">+ הוספת איש קשר</button></div>
                            </form>
                        </x-modal>
                    @endif
                </div>

                @forelse ($this->contacts as $contact)
                    @if ($editingContactId === $contact->id)
                        <div class="contact-item" style="border-color:var(--color-primary); box-shadow:0 0 0 3px var(--color-primary-lighter)">
                            <div class="contact-edit-head">
                                <span class="tag">עריכת איש קשר</span>
                                <button type="button" class="btn btn-ghost btn-sm" style="color:var(--color-error)" wire:click="removeContact({{ $contact->id }})" wire:confirm="הסרת איש קשר זה היא מחיקה לוגית — האם להמשיך?">הסרה</button>
                            </div>
                            <form wire:submit="updateContact" class="form-grid">
                                <div><label>שם מלא</label><input type="text" wire:model="contactName"></div>
                                <div><label>תפקיד</label><input type="text" wire:model="contactRole"></div>
                                <div><label>טלפון ראשי</label><input type="text" class="ltr-num" dir="ltr" wire:model="contactPhone"></div>
                                <div><label>טלפון נוסף</label><input type="text" class="ltr-num" dir="ltr" wire:model="contactPhoneSecondary"></div>
                                <div><label>דוא"ל ראשי</label><input type="text" class="ltr-num" dir="ltr" wire:model="contactEmail"></div>
                                <div><label>דוא"ל נוסף</label><input type="text" class="ltr-num" dir="ltr" wire:model="contactEmailSecondary"></div>
                                <div class="full checkbox-row" style="gap:var(--sp-lg)">
                                    <span class="checkbox-row"><input type="checkbox" id="contactIsPrimary" wire:model="contactIsPrimary"><label for="contactIsPrimary" style="margin:0">איש קשר ראשי</label></span>
                                    <span class="checkbox-row"><input type="checkbox" id="contactIsAccountingContact" wire:model="contactIsAccountingContact"><label for="contactIsAccountingContact" style="margin:0">גורם חשבונאי</label></span>
                                </div>
                                <div class="full" style="display:flex; gap:var(--sp-sm)">
                                    <button type="submit" class="btn btn-primary btn-sm">שמירת איש קשר</button>
                                    <button type="button" class="btn btn-ghost btn-sm" wire:click="cancelContactEdit">ביטול</button>
                                </div>
                            </form>
                        </div>
                    @else
                        <div class="contact-item">
                            <div class="contact-view">
                                <div>
                                    <div class="who">{{ $contact->name !== '' ? $contact->name : '(יש להשלים שם)' }}</div>
                                    <div class="role">{{ $contact->role }}@if ($contact->phone) · <span class="ltr-num">{{ $contact->phone }}</span> @endif</div>
                                </div>
                                <div class="actions">
                                    @if ($contact->is_primary)<span class="badge badge-primary">ראשי</span>@endif
                                    @if ($contact->is_accounting_contact)<span class="badge badge-neutral">חשבונאי</span>@endif
                                    <x-smove-badge :contact="$contact" :pending="$this->smovePendingEmails" />
                                    <button type="button" class="btn btn-ghost btn-sm" wire:click="editContact({{ $contact->id }})">עריכה</button>
                                </div>
                            </div>
                        </div>
                    @endif
                @empty
                    <p class="text-text-secondary" style="font-size:var(--fs-small)">אין עדיין אנשי קשר לבית ספר זה.</p>
                @endforelse
            </div>

            {{-- ===== היסטוריית פעילות ו-Follow Up ===== --}}
            <div class="card" style="margin-bottom:var(--sp-lg)">
                <h3>היסטוריית פעילות ו-Follow Up</h3>
                <div class="timeline">
                    @foreach ($this->timeline as $item)
                        @php $itemKey = isset($item['kind']) ? "{$item['kind']}:{$item['id']}" : null; @endphp
                        <div class="t-item">
                            <div class="t-date ltr-num" style="direction:ltr">{{ $item['date']?->format('d/m/Y H:i') }}</div>
                            @if ($itemKey && $editingTimelineItem === $itemKey)
                                <form wire:submit="updateTimelineItem" class="form-grid" style="margin-top:4px">
                                    @if ($item['kind'] === 'interaction')
                                        <div class="full">
                                            <label>סוג</label><input type="text" wire:model="editInteractionType">
                                            @error('editInteractionType') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                                        </div>
                                    @endif
                                    <div class="full"><label>סיכום</label><textarea wire:model="editSummary" rows="2"></textarea></div>
                                    <div class="full"><label>תוצאה</label><input type="text" wire:model="editResult"></div>
                                    @if ($item['kind'] === 'follow_up')
                                        <div class="full">
                                            <label>מועד Follow Up הבא</label><input type="date" wire:model="editNextAt">
                                            @error('editNextAt') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                                        </div>
                                    @endif
                                    <div class="full" style="display:flex; gap:var(--sp-sm)">
                                        <button type="submit" class="btn btn-primary btn-sm">שמירה</button>
                                        <button type="button" class="btn btn-ghost btn-sm" wire:click="cancelTimelineEdit">ביטול</button>
                                    </div>
                                </form>
                            @else
                                <div class="t-title" style="display:flex; align-items:center; gap:var(--sp-sm); flex-wrap:wrap">
                                    {{ $item['title'] }}
                                    @if ($itemKey)
                                        <button type="button" class="btn btn-ghost btn-sm" wire:click="editTimelineItem('{{ $item['kind'] }}', {{ $item['id'] }})">עריכה</button>
                                        <button type="button" class="btn btn-ghost btn-sm" style="color:var(--color-error)" wire:click="deleteTimelineItem('{{ $item['kind'] }}', {{ $item['id'] }})" wire:confirm="למחוק את הרשומה? (מחיקה לוגית)">מחיקה</button>
                                    @endif
                                </div>
                                @if ($item['body'])<div class="t-body">{{ $item['body'] }}</div>@endif
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- ===== אינטראקציה חדשה / Follow Up חדש ===== --}}
            <div class="card" style="margin-bottom:var(--sp-lg); display:flex; gap:var(--sp-sm); flex-wrap:wrap">
                <x-modal trigger-label="+ תיעוד אינטראקציה" trigger-class="btn btn-secondary" title="תיעוד אינטראקציה">
                    <form wire:submit="addInteraction" class="form-grid">
                        <div class="full">
                            <label for="interactionType">סוג</label>
                            <input type="text" id="interactionType" wire:model="interactionType" placeholder="למשל: שיחת טלפון, פגישה, מייל">
                            @error('interactionType') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                        </div>
                        <div class="full"><label for="interactionSummary">סיכום</label><textarea id="interactionSummary" wire:model="interactionSummary" rows="2"></textarea></div>
                        <div class="full"><label for="interactionResult">תוצאה</label><input type="text" id="interactionResult" wire:model="interactionResult"></div>
                        <div class="full"><button type="submit" class="btn btn-primary">שמירת אינטראקציה</button></div>
                    </form>
                </x-modal>

                <x-modal trigger-label="+ Follow Up חדש" trigger-class="btn btn-secondary" title="Follow Up חדש">
                    <form wire:submit="addFollowUp" class="form-grid">
                        <div class="full"><label for="followUpSummary">סיכום</label><textarea id="followUpSummary" wire:model="followUpSummary" rows="2"></textarea></div>
                        <div class="full"><label for="followUpResult">תוצאה</label><input type="text" id="followUpResult" wire:model="followUpResult"></div>
                        <div class="full">
                            <label for="followUpNextAt">מועד Follow Up הבא (אופציונלי)</label>
                            <input type="date" id="followUpNextAt" wire:model="followUpNextAt">
                            @error('followUpNextAt') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                        </div>
                        <div class="full"><button type="submit" class="btn btn-primary">שמירת Follow Up</button></div>
                    </form>
                </x-modal>
            </div>

            {{-- ===== תזכורות אישיות ===== --}}
            <div class="card">
                <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:var(--sp-sm)">
                    <h3 style="margin:0">תזכורות אישיות</h3>
                    <x-modal trigger-label="+ הוספת תזכורת" trigger-class="btn btn-secondary btn-sm" title="תזכורת אישית חדשה">
                        <form wire:submit="addTask" class="form-grid">
                            <div class="full"><label for="taskTitle">כותרת</label><input type="text" id="taskTitle" wire:model="taskTitle">@error('taskTitle') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror</div>
                            <div class="full"><label for="taskDescription">תיאור</label><textarea id="taskDescription" wire:model="taskDescription" rows="2"></textarea></div>
                            <div><label for="taskDueAt">מועד יעד</label><input type="date" id="taskDueAt" wire:model="taskDueAt"></div>
                            <div class="full"><button type="submit" class="btn btn-primary">+ הוספת תזכורת</button></div>
                        </form>
                    </x-modal>
                </div>
                @forelse ($this->tasks as $task)
                    @if ($editingTaskId === $task->id)
                        <form wire:submit="updateTask" class="form-grid list-item" style="display:grid">
                            <div class="full"><label>כותרת</label><input type="text" wire:model="editTaskTitle">@error('editTaskTitle') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror</div>
                            <div class="full"><label>תיאור</label><textarea wire:model="editTaskDescription" rows="2"></textarea></div>
                            <div><label>מועד יעד</label><input type="date" wire:model="editTaskDueAt"></div>
                            <div class="full" style="display:flex; gap:var(--sp-sm)">
                                <button type="submit" class="btn btn-primary btn-sm">שמירה</button>
                                <button type="button" class="btn btn-ghost btn-sm" wire:click="cancelTaskEdit">ביטול</button>
                            </div>
                        </form>
                        @continue
                    @endif
                    <div class="list-item">
                        <div>
                            <div style="font-weight:600; {{ $task->isDone() ? 'text-decoration:line-through; color:var(--color-text-secondary)' : '' }}">{{ $task->title }}</div>
                            <div class="who">{{ $task->due_at?->format('d/m/Y') ?? 'ללא מועד יעד' }}</div>
                        </div>
                        @if (! $task->isDone())
                            <div style="display:flex; gap:6px">
                                <button type="button" class="btn btn-ghost btn-sm" wire:click="completeTask({{ $task->id }})">הושלם</button>
                                <button type="button" class="btn btn-ghost btn-sm" wire:click="editTask({{ $task->id }})">עריכה</button>
                                <button type="button" class="btn btn-ghost btn-sm" style="color:var(--color-error)" wire:click="cancelTask({{ $task->id }})" wire:confirm="ביטול התזכורת הוא מחיקה לוגית — האם להמשיך?">ביטול</button>
                            </div>
                        @else
                            <span class="badge badge-success">הושלם</span>
                        @endif
                    </div>
                @empty
                    <p class="text-text-secondary" style="font-size:var(--fs-small)">אין תזכורות פתוחות.</p>
                @endforelse
            </div>

            @if ($this->recentlyRemovedContacts->isNotEmpty() || $this->recentlyRemovedTasks->isNotEmpty())
                {{-- ===== פריטים שהוסרו לאחרונה (FR-8.22) ===== --}}
                <div class="card" style="margin-top:var(--sp-lg)">
                    <h3>פריטים שהוסרו לאחרונה</h3>
                    <p class="text-text-secondary" style="font-size:var(--fs-caption); margin-top:-4px">פריטים שהוסרו/בוטלו בשלושים הימים האחרונים — ניתן לשחזר.</p>

                    @foreach ($this->recentlyRemovedContacts as $contact)
                        <div class="list-item">
                            <div>
                                <div style="font-weight:600">{{ $contact->name !== '' ? $contact->name : '(יש להשלים שם)' }}</div>
                                <div class="who">איש קשר · הוסר ב-{{ $contact->deleted_at->format('d/m/Y') }}</div>
                            </div>
                            <button type="button" class="btn btn-ghost btn-sm" wire:click="restoreContact({{ $contact->id }})">שחזור</button>
                        </div>
                    @endforeach

                    @foreach ($this->recentlyRemovedTasks as $task)
                        <div class="list-item">
                            <div>
                                <div style="font-weight:600">{{ $task->title }}</div>
                                <div class="who">תזכורת · בוטלה ב-{{ $task->deleted_at->format('d/m/Y') }}</div>
                            </div>
                            <button type="button" class="btn btn-ghost btn-sm" wire:click="restoreTask({{ $task->id }})">שחזור</button>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>
