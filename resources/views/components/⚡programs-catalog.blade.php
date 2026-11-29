<?php

use App\Concerns\Notifies;
use App\Models\Bundle;
use App\Models\DocumentTemplate;
use App\Models\Program;
use App\Services\ActivityLogger;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

new
#[Layout('layouts.app', ['title' => 'קטלוג תוכניות, מארזים ומנויים — כפיים'])]
class extends Component
{
    use Notifies;
    use WithFileUploads;

    // ===== תוכניות (PROGRAM) =====
    public string $programName = '';
    public string $programDescription = '';
    public string $programType = '';
    public string $programDuration = '';
    public string $programHavara = '';
    public string $programGrades = '';
    public string $programPrice = '';
    public string $programPrice34 = '';
    public string $programPrice56 = '';
    public bool $programIsPremium = false;
    public string $programContractTemplateId = '';

    // ===== מארזים (BUNDLE) =====
    public string $bundleName = '';
    public string $bundleDescription = '';
    public string $bundlePrice = '';
    public string $bundlePrice34 = '';
    public string $bundlePrice56 = '';
    public bool $bundleIsSubscriptionType = false;

    /** A subscription bundle's school year (Hebrew year, 5787 = תשפ״ז) — required for one (2026-11-24). */
    public string $bundleSchoolYear = '';
    public string $bundleContractTemplateId = '';

    // ===== עריכה =====
    /** "program:{id}" / "bundle:{id}" being edited inline. */
    public ?string $editingItem = null;
    public string $editName = '';
    public string $editDescription = '';
    public string $editProgramType = '';
    public string $editDuration = '';
    public string $editHavara = '';
    public string $editGrades = '';

    // ===== קבצים נלווים (ProgramFile) =====
    /** The program whose files window is open. */
    public ?int $filesProgramId = null;

    /** Files chosen in that window — stored right away (updatedProgramUploads()). */
    public array $programUploads = [];
    public string $editPrice = '';
    public string $editPrice34 = '';
    public string $editPrice56 = '';
    public bool $editFlag = false;
    public string $editSchoolYear = '';
    public string $editContractTemplateId = '';

    // ===== שיוך תוכניות למארז =====
    public ?int $membershipBundleId = null;
    public ?int $membershipProgramId = null;

    /** What the window adds: "program:ID", or "bundle:ID" (only into a subscription bundle). */
    public string $membershipItem = '';

    /**
     * Business-rule error (FR-7.25 "הודעת שגיאה עסקית") — blocks an action and
     * explains why, distinct from a plain validation error on a form field.
     */
    public ?string $catalogError = null;

    public function mount(): void
    {
        abort_unless(auth()->user()->can('catalog.view'), 403);

        $this->resetContractDefaults();
    }

    /** A new item's default contract starts as "חוזה סטנדרטי" — changeable (2026-10-27). */
    private function resetContractDefaults(): void
    {
        $this->programContractTemplateId = $this->bundleContractTemplateId = (string) (DocumentTemplate::standardContract()?->id ?? '');
    }

    /** The default-contract picker's options — the active contract templates. */
    #[Computed]
    public function contractTemplates()
    {
        return DocumentTemplate::where('is_active', true)->where('document_type', 'contract')->orderBy('name')->orderBy('id')->get();
    }

    private function contractTemplateRule(): array
    {
        return ['nullable', \Illuminate\Validation\Rule::exists('document_templates', 'id')->where('document_type', 'contract')];
    }

    // ----- תוכניות -----

    public function addProgram(ActivityLogger $activityLogger): void
    {
        $this->catalogError = null;

        $data = $this->validate([
            'programName' => ['required', 'string', 'max:255', 'unique:programs,name'],
            'programDescription' => ['nullable', 'string'],
            'programType' => ['nullable', 'string', 'max:255'],
            'programDuration' => ['nullable', 'string', 'max:255'],
            'programHavara' => ['nullable', 'string', 'max:255'],
            'programGrades' => ['nullable', 'string', 'max:255'],
            'programPrice' => ['required', 'numeric', 'gt:0', \App\Support\Money::maxRule()],
            'programPrice34' => ['nullable', 'numeric', 'gt:0', \App\Support\Money::maxRule()],
            'programPrice56' => ['nullable', 'numeric', 'gt:0', \App\Support\Money::maxRule()],
            'programIsPremium' => ['boolean'],
            'programContractTemplateId' => $this->contractTemplateRule(),
        ], [], [
            'programName' => 'שם התוכנית',
            'programType' => 'סוג תכנית',
            'programDuration' => 'אורך',
            'programHavara' => 'הברה',
            'programGrades' => 'מתאים לכיתות',
            'programPrice' => 'מחיר 1–2 כיתות',
            'programPrice34' => 'מחיר 3–4 כיתות',
            'programPrice56' => 'מחיר 5–6 כיתות',
        ]);

        $program = Program::create([
            'name' => $data['programName'],
            'description' => $data['programDescription'] ?: null,
            'program_type' => trim($data['programType']) ?: null,
            'duration' => trim($data['programDuration']) ?: null,
            'havara' => trim($data['programHavara']) ?: null,
            'suitable_grades' => trim($data['programGrades']) ?: null,
            'price' => $data['programPrice'],
            'price_3_4' => $data['programPrice34'] ?: null,
            'price_5_6' => $data['programPrice56'] ?: null,
            'is_premium' => $data['programIsPremium'],
            'contract_template_id' => $data['programContractTemplateId'] ?: null,
            'is_active' => true,
        ]);

        $activityLogger->log('program.created', "נוצרה תוכנית חדשה: {$program->name}");

        $this->reset(['programName', 'programDescription', 'programType', 'programDuration', 'programHavara', 'programGrades', 'programPrice', 'programPrice34', 'programPrice56', 'programIsPremium']);
        $this->resetContractDefaults();
        unset($this->programs);

        $this->dispatch('close-modals');
    }

    public function toggleProgram(int $id, ActivityLogger $activityLogger): void
    {
        $this->catalogError = null;

        /** @var Program $program */
        $program = Program::findOrFail($id);

        $program->is_active = ! $program->is_active;
        $program->save();

        $verb = $program->is_active ? 'הופעלה' : 'הושבתה';
        $activityLogger->log('program.toggled', "תוכנית \"{$program->name}\" {$verb}", [
            'metadata' => ['id' => $program->id, 'is_active' => $program->is_active],
        ]);

        unset($this->programs);
    }

    /**
     * Editing the catalog never touches past sales — every deal keeps its
     * own program/bundle name and price snapshot (FR-8.25).
     */
    public function editItem(string $type, int $id): void
    {
        $item = $type === 'program' ? Program::findOrFail($id) : Bundle::findOrFail($id);

        $this->catalogError = null;
        $this->resetErrorBag();
        $this->editingItem = "{$type}:{$id}";
        $this->editName = $item->name;
        $this->editDescription = (string) $item->description;
        $this->editProgramType = (string) ($type === 'program' ? $item->program_type : '');
        $this->editDuration = (string) ($type === 'program' ? $item->duration : '');
        $this->editHavara = (string) ($type === 'program' ? $item->havara : '');
        $this->editGrades = (string) ($type === 'program' ? $item->suitable_grades : '');
        $this->editPrice = (string) (float) $item->price;
        $this->editPrice34 = $item->price_3_4 !== null ? (string) (float) $item->price_3_4 : '';
        $this->editPrice56 = $item->price_5_6 !== null ? (string) (float) $item->price_5_6 : '';
        $this->editFlag = (bool) ($type === 'program' ? $item->is_premium : $item->is_subscription_type);
        $this->editContractTemplateId = (string) ($item->contract_template_id ?? '');
        $this->editSchoolYear = (string) ($type === 'bundle' ? ($item->school_year ?? '') : '');
    }

    /** The school-year rule: required for a subscription bundle. */
    private function schoolYearRule(string $flagField): array
    {
        return ["required_if_accepted:{$flagField}", 'nullable', 'integer', 'between:5700,5999'];
    }

    /** School-year picker options (keeps an edited bundle's own year even when outside the range). */
    public function schoolYearOptions(?int $include = null): array
    {
        return \App\Services\HebrewCalendar::schoolYearOptions($include);
    }

    public function cancelItemEdit(): void
    {
        $this->reset(['editingItem', 'editName', 'editDescription', 'editProgramType', 'editDuration', 'editHavara', 'editGrades', 'editPrice', 'editPrice34', 'editPrice56', 'editFlag', 'editSchoolYear', 'editContractTemplateId']);
    }

    public function saveItem(ActivityLogger $activityLogger): void
    {
        $this->catalogError = null;
        [$type, $id] = explode(':', (string) $this->editingItem) + [null, null];
        $table = $type === 'program' ? 'programs' : 'bundles';

        // A bundle stays in its section: מארז or מנוי is chosen at creation and can't be switched (2026-11-29).
        if ($type === 'bundle') {
            $this->editFlag = (bool) Bundle::findOrFail((int) $id)->is_subscription_type;
        }

        $data = $this->validate([
            'editName' => ['required', 'string', 'max:255', "unique:{$table},name,".(int) $id],
            'editDescription' => ['nullable', 'string'],
            'editProgramType' => ['nullable', 'string', 'max:255'],
            'editDuration' => ['nullable', 'string', 'max:255'],
            'editHavara' => ['nullable', 'string', 'max:255'],
            'editGrades' => ['nullable', 'string', 'max:255'],
            'editPrice' => ['required', 'numeric', 'gt:0', \App\Support\Money::maxRule()],
            'editPrice34' => ['nullable', 'numeric', 'gt:0', \App\Support\Money::maxRule()],
            'editPrice56' => ['nullable', 'numeric', 'gt:0', \App\Support\Money::maxRule()],
            'editFlag' => ['boolean'],
            'editSchoolYear' => $type === 'bundle' ? $this->schoolYearRule('editFlag') : ['nullable'],
            'editContractTemplateId' => $this->contractTemplateRule(),
        ], ['editSchoolYear.required_if_accepted' => 'למנוי יש לבחור את שנת הלימודים שלו.'], ['editName' => 'שם', 'editProgramType' => 'סוג תכנית', 'editDuration' => 'אורך', 'editHavara' => 'הברה', 'editGrades' => 'מתאים לכיתות', 'editSchoolYear' => 'שנת לימודים', 'editPrice' => 'מחיר 1–2 כיתות', 'editPrice34' => 'מחיר 3–4 כיתות', 'editPrice56' => 'מחיר 5–6 כיתות', 'editContractTemplateId' => 'חוזה ברירת מחדל']);

        if ($type === 'program') {
            $item = Program::findOrFail((int) $id);
            $oldName = $item->name;
            $item->update([
                'name' => $data['editName'],
                'description' => $data['editDescription'] ?: null,
                'program_type' => trim($data['editProgramType']) ?: null,
                'duration' => trim($data['editDuration']) ?: null,
                'havara' => trim($data['editHavara']) ?: null,
                'suitable_grades' => trim($data['editGrades']) ?: null,
                'price' => $data['editPrice'],
                'price_3_4' => $data['editPrice34'] ?: null,
                'price_5_6' => $data['editPrice56'] ?: null,
                'is_premium' => $data['editFlag'],
                'contract_template_id' => $data['editContractTemplateId'] ?: null,
            ]);

            // The program's own mailing list is named after it.
            \App\Models\MailingList::where('program_id', $item->id)->where('name', $oldName)->update(['name' => $item->name]);
        } else {
            $item = Bundle::findOrFail((int) $id);

            $item->update([
                'name' => $data['editName'],
                'description' => $data['editDescription'] ?: null,
                'price' => $data['editPrice'],
                'price_3_4' => $data['editPrice34'] ?: null,
                'price_5_6' => $data['editPrice56'] ?: null,
                'is_subscription_type' => $data['editFlag'],
                // Subscriptions already sold keep their months; the year applies to new sales.
                'school_year' => $data['editFlag'] && $data['editSchoolYear'] !== '' ? (int) $data['editSchoolYear'] : null,
                'contract_template_id' => $data['editContractTemplateId'] ?: null,
            ]);
        }

        $activityLogger->log("{$type}.updated", ($type === 'program' ? 'עודכנה תוכנית: ' : 'עודכן מארז: ').$item->name, [
            'metadata' => ['id' => $item->id],
        ]);

        $this->cancelItemEdit();
        unset($this->programs, $this->bundles);
    }

    #[Computed]
    public function programs()
    {
        return Program::with('contractTemplate')->withCount('files')->orderBy('name')->get();
    }

    // ----- קבצים נלווים -----

    public function openProgramFiles(int $id): void
    {
        $this->filesProgramId = Program::findOrFail($id)->id;
        $this->programUploads = [];
        $this->resetErrorBag();
        unset($this->filesProgram);
        $this->dispatch('open-modal', name: 'program-files');
    }

    #[Computed]
    public function filesProgram(): ?Program
    {
        return $this->filesProgramId ? Program::with('files.uploader')->find($this->filesProgramId) : null;
    }

    private function ensureCanEditCatalog(): bool
    {
        if (auth()->user()->hasPermission('catalog', 'edit')) {
            return true;
        }

        $this->notifyError('אין לך הרשאת עריכה בקטלוג.');

        return false;
    }

    public function updatedProgramUploads(): void
    {
        $program = $this->filesProgram;

        if (! $program || ! $this->ensureCanEditCatalog()) {
            $this->programUploads = [];

            return;
        }

        $this->validate(
            ['programUploads' => ['array', 'max:20'], 'programUploads.*' => ['file', 'mimes:'.\App\Models\ProgramFile::MIMES, 'max:'.\App\Models\ProgramFile::MAX_KB]],
            [
                'programUploads.*.mimes' => 'ניתן להעלות PDF, Word, PowerPoint, Excel או תמונות בלבד.',
                'programUploads.*.max' => 'קובץ גדול מדי — עד 20MB לקובץ.',
                'programUploads.max' => 'עד 20 קבצים בכל העלאה.',
            ],
        );

        $logger = app(ActivityLogger::class);

        foreach ($this->programUploads as $upload) {
            $file = \App\Models\ProgramFile::attachTo($program, $upload, auth()->user());
            $logger->log('program.file_uploaded', "הועלה הקובץ \"{$file->original_name}\" לתוכנית \"{$program->name}\"", [
                'metadata' => ['program_id' => $program->id, 'file_id' => $file->id],
            ]);
        }

        $count = count($this->programUploads);
        $this->programUploads = [];
        unset($this->filesProgram, $this->programs);
        $this->notifySuccess($count === 1 ? 'הקובץ נשמר.' : "{$count} קבצים נשמרו.");
    }

    public function deleteProgramFile(int $fileId, ActivityLogger $logger): void
    {
        if (! $this->ensureCanEditCatalog()) {
            return;
        }

        $file = \App\Models\ProgramFile::where('program_id', $this->filesProgramId)->findOrFail($fileId);
        $name = $file->original_name;
        $file->remove();
        $logger->log('program.file_removed', "נמחק הקובץ \"{$name}\" מהתוכנית \"{$this->filesProgram?->name}\"", [
            'metadata' => ['program_id' => $this->filesProgramId],
        ]);
        unset($this->filesProgram, $this->programs);
        $this->notifySuccess('הקובץ נמחק.');
    }

    // ----- מארזים -----

    /** $subscription: which section's "new" window sent it — מארזים (false) or מנויים (true). */
    public function addBundle(?bool $subscription = null): void
    {
        $activityLogger = app(ActivityLogger::class);
        $this->catalogError = null;

        if ($subscription !== null) {
            $this->bundleIsSubscriptionType = $subscription;
        }

        $data = $this->validate([
            'bundleName' => ['required', 'string', 'max:255', 'unique:bundles,name'],
            'bundleDescription' => ['nullable', 'string'],
            'bundlePrice' => ['required', 'numeric', 'gt:0', \App\Support\Money::maxRule()],
            'bundlePrice34' => ['nullable', 'numeric', 'gt:0', \App\Support\Money::maxRule()],
            'bundlePrice56' => ['nullable', 'numeric', 'gt:0', \App\Support\Money::maxRule()],
            'bundleIsSubscriptionType' => ['boolean'],
            'bundleSchoolYear' => $this->schoolYearRule('bundleIsSubscriptionType'),
            'bundleContractTemplateId' => $this->contractTemplateRule(),
        ], ['bundleSchoolYear.required_if_accepted' => 'למנוי יש לבחור את שנת הלימודים שלו.'], [
            'bundleSchoolYear' => 'שנת לימודים',
            'bundleName' => 'שם',
            'bundlePrice' => 'מחיר 1–2 כיתות',
            'bundlePrice34' => 'מחיר 3–4 כיתות',
            'bundlePrice56' => 'מחיר 5–6 כיתות',
        ]);

        $bundle = Bundle::create([
            'name' => $data['bundleName'],
            'description' => $data['bundleDescription'] ?: null,
            'price' => $data['bundlePrice'],
            'price_3_4' => $data['bundlePrice34'] ?: null,
            'price_5_6' => $data['bundlePrice56'] ?: null,
            'is_subscription_type' => $data['bundleIsSubscriptionType'],
            'school_year' => $data['bundleIsSubscriptionType'] && $data['bundleSchoolYear'] !== '' ? (int) $data['bundleSchoolYear'] : null,
            'contract_template_id' => $data['bundleContractTemplateId'] ?: null,
            'is_active' => true,
        ]);

        $activityLogger->log('bundle.created', ($bundle->is_subscription_type ? 'נוצר מנוי חדש: ' : 'נוצר מארז חדש: ').$bundle->name);

        $this->reset(['bundleName', 'bundleDescription', 'bundlePrice', 'bundlePrice34', 'bundlePrice56', 'bundleIsSubscriptionType', 'bundleSchoolYear']);
        $this->resetContractDefaults();
        unset($this->bundles);

        $this->dispatch('close-modals');
    }

    public function toggleBundle(int $id, ActivityLogger $activityLogger): void
    {
        $this->catalogError = null;

        /** @var Bundle $bundle */
        $bundle = Bundle::findOrFail($id);

        $bundle->is_active = ! $bundle->is_active;
        $bundle->save();

        $verb = $bundle->is_active ? 'הופעל' : 'הושבת';
        $activityLogger->log('bundle.toggled', "מארז \"{$bundle->name}\" {$verb}", [
            'metadata' => ['id' => $bundle->id, 'is_active' => $bundle->is_active],
        ]);

        unset($this->bundles);
    }

    /**
     * Bundle-program membership is a plain many-to-many that can be freely
     * edited (attach/detach) — unlike is_active, there's no historical
     * snapshot to protect yet since DEAL (stage 6) doesn't exist.
     */
    public function addBundleProgram(ActivityLogger $activityLogger): void
    {
        $this->catalogError = null;

        [$itemType, $itemId] = explode(':', $this->membershipItem) + [null, null];

        if ($itemType === 'bundle') {
            $this->addIncludedBundle((int) $itemId, $activityLogger);

            return;
        }

        if ($itemType === 'program') {
            $this->membershipProgramId = (int) $itemId;
        }

        $data = $this->validate([
            'membershipBundleId' => ['required', 'exists:bundles,id'],
            'membershipProgramId' => ['required', 'exists:programs,id'],
        ], [], ['membershipBundleId' => 'מארז', 'membershipProgramId' => 'תוכנית']);

        $bundle = Bundle::findOrFail($data['membershipBundleId']);

        if ($bundle->programs()->where('programs.id', $data['membershipProgramId'])->exists()) {
            $this->catalogError = 'התוכנית כבר כלולה במארז זה.';

            return;
        }

        $bundle->programs()->attach($data['membershipProgramId']);
        $program = Program::find($data['membershipProgramId']);
        $bundle->syncSubscriberProgramList($program, joined: true);

        $activityLogger->log('bundle.program_added', "תוכנית \"{$program?->name}\" נוספה למארז \"{$bundle->name}\"", [
            'metadata' => ['bundle_id' => $bundle->id, 'program_id' => $program?->id],
        ]);

        unset($this->bundles);
        $this->reset(['membershipItem', 'membershipProgramId']);

        $this->dispatch('close-modals');
    }

    /** A bundle included in a subscription bundle: its programs become part of the subscription (Bundle::allPrograms()). */
    private function addIncludedBundle(int $childId, ActivityLogger $activityLogger): void
    {
        $this->validate(['membershipBundleId' => ['required', 'exists:bundles,id']], [], ['membershipBundleId' => 'מארז']);

        $parent = Bundle::findOrFail($this->membershipBundleId);
        $child = Bundle::find($childId);

        $error = match (true) {
            ! $child => 'יש לבחור תוכנית או מארז.',
            ! $parent->is_subscription_type => 'רק מנוי יכול לכלול מארזים אחרים.',
            $child->id === $parent->id => 'מארז אינו יכול לכלול את עצמו.',
            $child->is_subscription_type => 'אי אפשר לכלול מארז מנוי בתוך מארז מנוי.',
            $parent->includedBundles()->whereKey($child->id)->exists() => 'המארז כבר כלול במארז זה.',
            default => null,
        };

        if ($error) {
            $this->catalogError = $error;

            return;
        }

        $parent->includedBundles()->attach($child->id);
        $parent->refresh();
        $child->programs->each(fn (Program $program) => $parent->syncSubscriberProgramList($program, joined: true));

        $activityLogger->log('bundle.bundle_added', "מארז \"{$child->name}\" נכלל במארז \"{$parent->name}\"", [
            'metadata' => ['bundle_id' => $parent->id, 'included_bundle_id' => $child->id],
        ]);

        unset($this->bundles);
        $this->reset(['membershipItem', 'membershipProgramId']);
        $this->dispatch('close-modals');
    }

    public function removeIncludedBundle(int $bundleId, int $childId, ActivityLogger $activityLogger): void
    {
        $this->catalogError = null;
        $parent = Bundle::findOrFail($bundleId);
        $child = Bundle::findOrFail($childId);

        $parent->includedBundles()->detach($child->id);
        $parent->refresh();
        // Leaves only programs no longer in the subscription another way (Bundle::syncSubscriberProgramList()).
        $child->programs->each(fn (Program $program) => $parent->syncSubscriberProgramList($program, joined: false));

        $activityLogger->log('bundle.bundle_removed', "מארז \"{$child->name}\" הוסר ממארז \"{$parent->name}\"", [
            'metadata' => ['bundle_id' => $parent->id, 'included_bundle_id' => $child->id],
        ]);

        unset($this->bundles);
    }

    public function removeBundleProgram(int $bundleId, int $programId, ActivityLogger $activityLogger): void
    {
        $bundle = Bundle::findOrFail($bundleId);
        $program = Program::find($programId);

        $bundle->programs()->detach($programId);

        if ($program) {
            $bundle->syncSubscriberProgramList($program, joined: false);
        }

        $activityLogger->log('bundle.program_removed', "תוכנית \"{$program?->name}\" הוסרה ממארז \"{$bundle->name}\"", [
            'metadata' => ['bundle_id' => $bundle->id, 'program_id' => $programId],
        ]);

        unset($this->bundles);
    }

    #[Computed]
    public function bundles()
    {
        return Bundle::with(['programs', 'includedBundles', 'contractTemplate'])->orderBy('name')->get();
    }

    /** The page's two bundle sections: מארזים (plain) and מנויים (subscription bundles) — 2026-11-29. */
    public function bundleSections(): array
    {
        return [
            'bundle' => ['title' => 'מארזים', 'item' => 'מארז', 'subscription' => false, 'rows' => $this->bundles->where('is_subscription_type', false)],
            'subscription' => ['title' => 'מנויים', 'item' => 'מנוי', 'subscription' => true, 'rows' => $this->bundles->where('is_subscription_type', true)],
        ];
    }
};
?>

<div>
    <div class="topbar">
        <div>
            <h1 class="mb-0.5">קטלוג תוכניות, מארזים ומנויים</h1>
        </div>
    </div>


    {{-- ===== תוכניות ===== --}}
    <section class="settings-section">
        <div class="section-head">
            <div>
                <h2>תוכניות</h2>
            </div>
            <x-modal trigger-label="+ תוכנית חדשה" title="תוכנית חדשה">
                <form wire:submit="addProgram" class="form-grid">
                    <div class="full">
                        <label for="programName">שם</label>
                        <input type="text" id="programName" wire:model="programName" placeholder="למשל: פרחי אביב — תוכנית חודשית">
                        @error('programName') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                    </div>
                    <div class="full">
                        <label for="programDescription">תיאור</label>
                        <textarea id="programDescription" wire:model="programDescription" rows="2" placeholder="תיאור קצר של התוכנית..."></textarea>
                    </div>
                    <div class="full tier-prices">
                        <div><label for="programType">סוג תכנית</label><input type="text" id="programType" wire:model="programType"> @error('programType') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror</div>
                        <div><label for="programDuration">אורך</label><input type="text" id="programDuration" wire:model="programDuration"> @error('programDuration') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror</div>
                        <div><label for="programHavara">הברה</label><input type="text" id="programHavara" wire:model="programHavara"> @error('programHavara') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror</div>
                    </div>
                    <div class="full">
                        <label for="programGrades">מתאים לכיתות</label>
                        <input type="text" id="programGrades" wire:model="programGrades">
                        @error('programGrades') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                    </div>
                    <div class="full tier-prices">
                        <div><label for="programPrice">מחיר 1–2 כיתות</label><input type="text" id="programPrice" wire:model="programPrice" class="ltr-num" dir="ltr" placeholder="₪ 0"> @error('programPrice') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror</div>
                        <div><label for="programPrice34">מחיר 3–4 כיתות</label><input type="text" id="programPrice34" wire:model="programPrice34" class="ltr-num" dir="ltr" placeholder="כמו 1–2"> @error('programPrice34') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror</div>
                        <div><label for="programPrice56">מחיר 5–6 כיתות</label><input type="text" id="programPrice56" wire:model="programPrice56" class="ltr-num" dir="ltr" placeholder="כמו 1–2"> @error('programPrice56') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror</div>
                    </div>
                    <div class="full">
                        <span class="checkbox-row"><input type="checkbox" id="programIsPremium" wire:model="programIsPremium"><label for="programIsPremium" style="margin:0">תוכנית פרימיום</label></span>
                    </div>
                    <div class="full">
                        <label for="programContractTemplateId">חוזה ברירת מחדל</label>
                            <select id="programContractTemplateId" wire:model="programContractTemplateId">
                                <option value="">— החוזה הסטנדרטי —</option>
                                @foreach ($this->contractTemplates as $template)
                                    <option value="{{ $template->id }}">{{ $template->name }}</option>
                                @endforeach
                            </select>
                            @error('programContractTemplateId') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                    </div>
                    <div class="full"><button type="submit" class="btn btn-primary">יצירת תוכנית</button></div>
                </form>
            </x-modal>
        </div>
        <div class="card" style="padding:0; overflow:hidden; margin-bottom: var(--sp-md)">
            <div class="table-scroll">
            <table class="catalog-table">
                <thead><tr><th>שם</th><th>סוג תכנית</th><th>אורך</th><th>הברה</th><th>מתאים לכיתות</th><th>מחיר</th><th>פרימיום</th><th>חוזה</th><th>סטטוס</th><th></th></tr></thead>
                <tbody>
                    @foreach ($this->programs as $program)
                        @if ($editingItem === "program:{$program->id}")
                        <tr>
                            <td colspan="10" class="edit-cell">
                                <form wire:submit="saveItem" class="form-grid catalog-edit">
                                    <div><label>שם</label><input type="text" wire:model="editName"> @error('editName') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror</div>
                                    <div><label>מחיר 1–2 כיתות</label><input type="text" wire:model="editPrice" class="ltr-num" dir="ltr"> @error('editPrice') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror</div>
                                    <div><label>מחיר 3–4 כיתות</label><input type="text" wire:model="editPrice34" class="ltr-num" dir="ltr" placeholder="כמו 1–2"> @error('editPrice34') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror</div>
                                    <div><label>מחיר 5–6 כיתות</label><input type="text" wire:model="editPrice56" class="ltr-num" dir="ltr" placeholder="כמו 1–2"> @error('editPrice56') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror</div>
                                    <div><label for="editProgramType">סוג תכנית</label><input type="text" id="editProgramType" wire:model="editProgramType"> @error('editProgramType') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror</div>
                                    <div><label for="editDuration">אורך</label><input type="text" id="editDuration" wire:model="editDuration"> @error('editDuration') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror</div>
                                    <div><label for="editHavara">הברה</label><input type="text" id="editHavara" wire:model="editHavara"> @error('editHavara') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror</div>
                                    <div><label for="editGrades">מתאים לכיתות</label><input type="text" id="editGrades" wire:model="editGrades"> @error('editGrades') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror</div>
                                    <div class="full"><label>תיאור</label><textarea wire:model="editDescription" rows="1"></textarea></div>
                                    <div class="half"><label for="editContractTemplateId">חוזה ברירת מחדל</label>
                                        <select id="editContractTemplateId" wire:model="editContractTemplateId">
                                            <option value="">— החוזה הסטנדרטי —</option>
                                            @foreach ($this->contractTemplates as $template)
                                                <option value="{{ $template->id }}">{{ $template->name }}</option>
                                            @endforeach
                                        </select>
                                        @error('editContractTemplateId') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror</div>
                                    <div class="half" style="align-self:end; padding-bottom:10px"><span class="checkbox-row"><input type="checkbox" id="editFlag" wire:model="editFlag"><label for="editFlag" style="margin:0">תוכנית פרימיום</label></span></div>
                                    <div class="full catalog-edit-actions">
                                        <button type="submit" class="btn btn-primary btn-sm">שמירה</button>
                                        <button type="button" class="btn btn-ghost btn-sm" wire:click="cancelItemEdit">ביטול</button>
                                    </div>
                                </form>
                            </td>
                        </tr>
                        @continue
                        @endif
                        <tr>
                            <td>{{ $program->name }}</td>
                            <td>{{ $program->program_type ?: '—' }}</td>
                            <td>{{ $program->duration ?: '—' }}</td>
                            <td>{{ $program->havara ?: '—' }}</td>
                            <td>{{ $program->suitable_grades ?: '—' }}</td>
                            <td class="ltr-num" title="{{ collect(\App\Models\Program::CLASS_TIERS)->map(fn ($l, $t) => $l.': ₪'.number_format($program->priceForClassTier($t), 0))->implode(' · ') }}">₪{{ number_format((float) $program->price, 0) }}</td>
                            <td>@if ($program->is_premium)<span class="badge badge-primary">פרימיום</span>@else —@endif</td>
                            <td>{{ $program->contractTemplate?->is_active ? $program->contractTemplate->name : 'החוזה הסטנדרטי' }}</td>
                            <td>
                                @if ($program->is_active)
                                    <span class="badge badge-success">פעיל</span>
                                @else
                                    <span class="badge badge-neutral">מושבת</span>
                                @endif
                            </td>
                            <td class="actions"><button type="button" wire:click="openProgramFiles({{ $program->id }})" class="btn btn-ghost btn-sm" title="קבצים נלווים">📎 {{ $program->files_count }}</button><button type="button" wire:click="editItem('program', {{ $program->id }})" class="btn btn-ghost btn-sm">עריכה</button><button type="button" wire:click="toggleProgram({{ $program->id }})" class="btn btn-ghost btn-sm">{{ $program->is_active ? 'השבתה' : 'הפעלה' }}</button></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
        </div>
    </section>

    {{-- ===== מארזים ===== --}}
    {{-- ===== קבצים נלווים של תוכנית (ProgramFile) ===== --}}
    <x-modal name="program-files" title="קבצים נלווים{{ $this->filesProgram ? ' — '.$this->filesProgram->name : '' }}" width="720px">
        @if ($program = $this->filesProgram)
            <div style="display:flex; justify-content:flex-end">
                <label class="btn btn-secondary btn-sm" style="cursor:pointer">
                    + העלאת קבצים
                    <input type="file" wire:model="programUploads" multiple accept=".pdf,.doc,.docx,.ppt,.pptx,.pps,.ppsx,.xls,.xlsx,image/*" style="display:none">
                </label>
            </div>
            <div wire:loading wire:target="programUploads" style="font-size:var(--fs-caption); color:var(--color-text-secondary); margin-top:var(--sp-sm)">מעלה...</div>
            @error('programUploads') <div style="color:var(--color-error); font-size:var(--fs-caption); margin-top:4px">{{ $message }}</div> @enderror
            @foreach ($errors->get('programUploads.*') as $messages)
                <div style="color:var(--color-error); font-size:var(--fs-caption); margin-top:4px">{{ $messages[0] }}</div>
            @endforeach

            @if ($program->files->isEmpty())
                <p class="text-text-secondary" style="margin:var(--sp-md) 0 0">אין עדיין קבצים.</p>
            @else
                <div class="table-scroll" style="margin-top:var(--sp-md)">
                <table>
                    <thead><tr><th>קובץ</th><th>גודל</th><th>הועלה</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($program->files as $file)
                            <tr wire:key="program-file-{{ $file->id }}">
                                <td>
                                    <a href="{{ route('programs.files.show', [$program, $file]) }}" target="_blank" style="display:inline-flex; align-items:center; gap:6px">
                                        <span aria-hidden="true">{{ $file->isImage() ? '🖼️' : '📄' }}</span>
                                        <span style="word-break:break-all">{{ $file->original_name }}</span>
                                    </a>
                                </td>
                                <td class="ltr-num" style="white-space:nowrap">{{ $file->sizeLabel() }}</td>
                                <td style="white-space:nowrap; font-size:var(--fs-caption)">
                                    <span class="ltr-num">{{ $file->created_at->format('d/m/Y H:i') }}</span>
                                    @if ($file->uploader) · {{ $file->uploader->name }} @endif
                                </td>
                                <td style="white-space:nowrap">
                                    @if ($file->opensInBrowser())<a href="{{ route('programs.files.show', [$program, $file]) }}" target="_blank" class="btn btn-ghost btn-sm">צפייה</a>@endif
                                    <a href="{{ route('programs.files.show', [$program, $file, 'download' => 1]) }}" class="btn btn-ghost btn-sm">הורדה</a>
                                    <button type="button" wire:click="deleteProgramFile({{ $file->id }})" wire:confirm="למחוק את הקובץ &quot;{{ $file->original_name }}&quot;?" class="btn btn-ghost btn-sm" style="color:var(--color-error)">מחיקה</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>
            @endif
        @endif
    </x-modal>

    {{-- ===== מארזים / מנויים — one table each (a subscription is a bundle that opens a yearly subscription) ===== --}}
    @foreach ($this->bundleSections() as $kind => $section)
    @php($isSub = $section['subscription'])
    <section class="settings-section" wire:key="bundle-section-{{ $kind }}">
        <div class="section-head">
            <div>
                <h2>{{ $section['title'] }}</h2>
            </div>
            <div style="display:flex; gap:var(--sp-sm)">
                <x-modal trigger-label="+ {{ $section['item'] }} חדש" title="{{ $section['item'] }} חדש">
                    <form wire:submit="addBundle(@js($isSub))" class="form-grid">
                        <div class="full">
                            <label for="{{ $kind }}Name">שם</label>
                            <input type="text" id="{{ $kind }}Name" wire:model="bundleName">
                            @error('bundleName') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                        </div>
                        <div class="full">
                            <label for="{{ $kind }}Description">תיאור</label>
                            <textarea id="{{ $kind }}Description" wire:model="bundleDescription" rows="2"></textarea>
                        </div>
                        <div class="full tier-prices">
                            <div><label for="{{ $kind }}Price">מחיר 1–2 כיתות</label><input type="text" id="{{ $kind }}Price" wire:model="bundlePrice" class="ltr-num" dir="ltr" placeholder="₪ 0"> @error('bundlePrice') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror</div>
                            <div><label for="{{ $kind }}Price34">מחיר 3–4 כיתות</label><input type="text" id="{{ $kind }}Price34" wire:model="bundlePrice34" class="ltr-num" dir="ltr" placeholder="כמו 1–2"> @error('bundlePrice34') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror</div>
                            <div><label for="{{ $kind }}Price56">מחיר 5–6 כיתות</label><input type="text" id="{{ $kind }}Price56" wire:model="bundlePrice56" class="ltr-num" dir="ltr" placeholder="כמו 1–2"> @error('bundlePrice56') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror</div>
                        </div>
                        @if ($isSub)
                            <div class="full">
                                <label for="bundleSchoolYear">שנת לימודים</label>
                                <select id="bundleSchoolYear" wire:model="bundleSchoolYear">
                                    <option value="">— בחרו שנה —</option>
                                    @foreach ($this->schoolYearOptions() as $year => $label)
                                        <option value="{{ $year }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                                @error('bundleSchoolYear') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                            </div>
                        @endif
                        <div class="full">
                            <label for="{{ $kind }}ContractTemplateId">חוזה ברירת מחדל</label>
                            <select id="{{ $kind }}ContractTemplateId" wire:model="bundleContractTemplateId">
                                <option value="">— החוזה הסטנדרטי —</option>
                                @foreach ($this->contractTemplates as $template)
                                    <option value="{{ $template->id }}">{{ $template->name }}</option>
                                @endforeach
                            </select>
                            @error('bundleContractTemplateId') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                        </div>
                        <div class="full"><button type="submit" class="btn btn-primary">יצירת {{ $section['item'] }}</button></div>
                    </form>
                </x-modal>
                <x-modal trigger-label="+ שיוך ל{{ $section['item'] }}" trigger-class="btn btn-secondary" title="{{ $isSub ? 'שיוך תוכנית או מארז למנוי' : 'שיוך תוכנית למארז' }}">
                    <form wire:submit="addBundleProgram" class="form-grid">
                        <div class="full">
                            <label for="{{ $kind }}MembershipBundleId">{{ $section['item'] }}</label>
                            <select id="{{ $kind }}MembershipBundleId" wire:model.live="membershipBundleId">
                                <option value="">בחרו {{ $section['item'] }}</option>
                                @foreach ($section['rows'] as $bundle)
                                    <option value="{{ $bundle->id }}">{{ $bundle->name }}</option>
                                @endforeach
                            </select>
                            @error('membershipBundleId') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                        </div>
                        <div class="full">
                            <label for="{{ $kind }}MembershipItem">{{ $isSub ? 'תוכנית או מארז' : 'תוכנית' }}</label>
                            <select id="{{ $kind }}MembershipItem" wire:model="membershipItem">
                                <option value="">{{ $isSub ? 'בחרו תוכנית או מארז' : 'בחרו תוכנית' }}</option>
                                <optgroup label="תוכניות">
                                    @foreach ($this->programs as $program)
                                        <option value="program:{{ $program->id }}">{{ $program->name }}</option>
                                    @endforeach
                                </optgroup>
                                @if ($isSub)
                                    <optgroup label="מארזים">
                                        @foreach ($this->bundles->where('is_subscription_type', false) as $childBundle)
                                            <option value="bundle:{{ $childBundle->id }}">{{ $childBundle->name }}</option>
                                        @endforeach
                                    </optgroup>
                                @endif
                            </select>
                            @error('membershipProgramId') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                        </div>
                        <div class="full"><button type="submit" class="btn btn-primary">הוספה ל{{ $section['item'] }}</button></div>
                    </form>
                </x-modal>
            </div>
        </div>
        <div class="card" style="padding:0; overflow:hidden; margin-bottom: var(--sp-md)">
            <div class="table-scroll">
            <table class="catalog-table">
                <thead><tr><th>שם</th><th>מחיר</th>@if ($isSub)<th>שנת לימודים</th>@endif<th>{{ $isSub ? 'תוכניות ומארזים כלולים' : 'תוכניות כלולות' }}</th><th>חוזה</th><th>סטטוס</th><th></th></tr></thead>
                <tbody>
                    @forelse ($section['rows'] as $bundle)
                        @if ($editingItem === "bundle:{$bundle->id}")
                        <tr wire:key="bundle-edit-{{ $bundle->id }}">
                            <td colspan="{{ $isSub ? 7 : 6 }}" class="edit-cell">
                                <form wire:submit="saveItem" class="form-grid catalog-edit">
                                    <div><label>שם</label><input type="text" wire:model="editName"> @error('editName') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror</div>
                                    <div><label>מחיר 1–2 כיתות</label><input type="text" wire:model="editPrice" class="ltr-num" dir="ltr"> @error('editPrice') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror</div>
                                    <div><label>מחיר 3–4 כיתות</label><input type="text" wire:model="editPrice34" class="ltr-num" dir="ltr" placeholder="כמו 1–2"> @error('editPrice34') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror</div>
                                    <div><label>מחיר 5–6 כיתות</label><input type="text" wire:model="editPrice56" class="ltr-num" dir="ltr" placeholder="כמו 1–2"> @error('editPrice56') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror</div>
                                    <div class="full"><label>תיאור</label><textarea wire:model="editDescription" rows="1"></textarea></div>
                                    <div class="half"><label for="editContractTemplateId">חוזה ברירת מחדל</label>
                                        <select id="editContractTemplateId" wire:model="editContractTemplateId">
                                            <option value="">— החוזה הסטנדרטי —</option>
                                            @foreach ($this->contractTemplates as $template)
                                                <option value="{{ $template->id }}">{{ $template->name }}</option>
                                            @endforeach
                                        </select>
                                        @error('editContractTemplateId') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror</div>
                                    @if ($isSub)
                                        <div class="half"><label for="editSchoolYear">שנת לימודים</label>
                                            <select id="editSchoolYear" wire:model="editSchoolYear">
                                                <option value="">— בחרו שנה —</option>
                                                @foreach ($this->schoolYearOptions($bundle->school_year) as $year => $label)
                                                    <option value="{{ $year }}">{{ $label }}</option>
                                                @endforeach
                                            </select>
                                            @error('editSchoolYear') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror</div>
                                    @endif
                                    <div class="full catalog-edit-actions">
                                        <button type="submit" class="btn btn-primary btn-sm">שמירה</button>
                                        <button type="button" class="btn btn-ghost btn-sm" wire:click="cancelItemEdit">ביטול</button>
                                    </div>
                                </form>
                            </td>
                        </tr>
                        @continue
                        @endif
                        <tr wire:key="bundle-row-{{ $bundle->id }}">
                            <td>{{ $bundle->name }}</td>
                            <td class="ltr-num" title="{{ collect(\App\Models\Program::CLASS_TIERS)->map(fn ($l, $t) => $l.': ₪'.number_format($bundle->priceForClassTier($t), 0))->implode(' · ') }}">₪{{ number_format((float) $bundle->price, 0) }}</td>
                            @if ($isSub)
                                <td>@if ($bundle->school_year){{ $bundle->schoolYearLabel() }}@if ($bundle->schoolYearHasEnded()) <span class="badge badge-neutral">השנה הסתיימה</span>@endif @else<span style="color:var(--color-error)">חסרה שנת לימודים</span>@endif</td>
                            @endif
                            <td>
                                <div class="chip-list">
                                    @foreach ($bundle->includedBundles as $childBundle)
                                        <span class="chip chip-bundle" title="מארז כלול — התוכניות שבו: {{ $childBundle->programs->pluck('name')->implode(', ') ?: 'אין עדיין' }}">מארז: {{ $childBundle->name }} <button type="button" wire:click="removeIncludedBundle({{ $bundle->id }}, {{ $childBundle->id }})" wire:confirm="להסיר את המארז &quot;{{ $childBundle->name }}&quot; מהמנוי &quot;{{ $bundle->name }}&quot;?" style="background:none;border:0;cursor:pointer;color:inherit;font-weight:700;padding:0 0 0 4px" title="הסרה">×</button></span>
                                    @endforeach
                                    @foreach ($bundle->programs as $program)
                                        <span class="chip">{{ $program->name }} <button type="button" wire:click="removeBundleProgram({{ $bundle->id }}, {{ $program->id }})" style="background:none;border:0;cursor:pointer;color:inherit;font-weight:700;padding:0 0 0 4px" title="הסרה">×</button></span>
                                    @endforeach
                                    @if ($bundle->includedBundles->isEmpty() && $bundle->programs->isEmpty())
                                        <span class="text-text-secondary" style="font-size:var(--fs-caption)">—</span>
                                    @endif
                                </div>
                            </td>
                            <td>{{ $bundle->contractTemplate?->is_active ? $bundle->contractTemplate->name : 'החוזה הסטנדרטי' }}</td>
                            <td>
                                @if ($bundle->is_active)
                                    <span class="badge badge-success">פעיל</span>
                                @else
                                    <span class="badge badge-neutral">מושבת</span>
                                @endif
                            </td>
                            <td class="actions"><button type="button" wire:click="editItem('bundle', {{ $bundle->id }})" class="btn btn-ghost btn-sm">עריכה</button><button type="button" wire:click="toggleBundle({{ $bundle->id }})" class="btn btn-ghost btn-sm">{{ $bundle->is_active ? 'השבתה' : 'הפעלה' }}</button></td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ $isSub ? 7 : 6 }}" class="text-text-secondary" style="text-align:center">אין עדיין {{ $section['title'] }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
            </div>
        </div>
    </section>
    @endforeach
</div>
