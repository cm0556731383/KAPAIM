<?php

use App\Concerns\Notifies;
use App\Concerns\PreviewsEmails;
use App\Jobs\SendMailingListEmail;
use App\Models\MailingList;
use App\Models\EmailTemplate;
use App\Models\MailingListSend;
use App\Models\MailingListSendAttachment;
use App\Models\MaterialDeliveryAttachment;
use App\Models\MailingMembership;
use App\Models\Program;
use App\Services\ActivityLogger;
use App\Support\EmailMessage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Build-plan 10 — מסך רשימות תפוצה. Membership itself is read-only here:
 * every membership change happens automatically as a side effect of a real
 * business event (new lead, program/subscription purchase, subscription
 * cancellation, a program added to the subscription bundle — see
 * Lead::joinPrimaryMailingList(), Deal::assignMailingListsFor*Purchase(),
 * Subscription::cancel(), Bundle::syncSubscriberProgramList()).
 *
 * Smove holds a single list for everyone (its id is set under settings →
 * אינטגרציות → Smove); the local lists here are what an email is aimed at:
 * the general list (every lead and customer), the subscribers, one per
 * catalog program, and the suppliers. Sending (owner's call, 2026-10-14)
 * goes to the chosen list's recipients through Smove, in the background
 * (App\Jobs\SendMailingListEmail) — either the owner's text inside the same
 * branded shell every other system email uses, or an uploaded HTML file
 * used as is (or typed/edited as code). Either can start from a template
 * (settings → תבניות דואר — the general ones), copied into the form and
 * editable for this send. Materials (files and links) can be attached to either — the
 * same way as a materials send: files are kept here and the email links to
 * them (MailingListSendAttachment), in place of {{רשימת_החומרים}} or at the
 * end of the email.
 */
new
#[Layout('layouts.app', ['title' => 'רשימות תפוצה — כפיים'])]
class extends Component
{
    use Notifies;
    use PreviewsEmails;
    use WithFileUploads;

    /** @var array<int, string> ids of the lists the email goes to */
    public array $sendListIds = [];
    /**
     * Only schools of these בעלות (School::OWNERSHIP_OPTIONS, or NO_OWNERSHIP
     * for a school with none set) — all ticked by default = everyone on the
     * lists, suppliers included; unticking some narrows it (2026-12-10).
     *
     * @var array<int, string>
     */
    public array $sendOwnerships = [...\App\Models\School::OWNERSHIP_OPTIONS, self::NO_OWNERSHIP];
    /** The template the wording was copied from ('' = written here). */
    public string $sendTemplateId = '';
    public string $sendSubject = '';
    /** text = the owner's text in the branded shell; html = her own HTML ($sendHtml), as is. */
    public string $sendMode = 'text';
    public string $sendBody = '';
    /** The HTML sent in html mode — from a template, an uploaded file, or typed. */
    public string $sendHtml = '';
    public $htmlFile = null;

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile[] */
    public array $sendFiles = [];

    /** [{name, url}, ...] — links sent with the files, e.g. a video too big to upload. */
    public array $sendLinks = [];

    /**
     * MailingListSendAttachment ids already stored for the current files and
     * links (by a preview or a test send) — reused by the real send, and
     * dropped whenever the files or links change.
     *
     * @var array<int, int>
     */
    public array $storedAttachmentIds = [];

    public ?string $sendError = null;

    public function mount(): void
    {
        abort_unless(auth()->user()->can('mailing-lists.view'), 403);

        // Every catalog program has its list, even before anyone joined it.
        Program::where('is_active', true)->get()->each(fn (Program $program) => MailingList::forProgram($program));
        MailingList::primaryList();
        MailingList::subscribersList();
        MailingList::formerSubscribersList();
        MailingList::suppliersList();
    }

    /** The email exactly as it would go out — in the preview window, with "שליחת בדיקה אליי". */
    public function preview(): void
    {
        $this->sendError = null;
        $this->validate(['sendSubject' => ['required', 'string', 'max:255']], [], ['sendSubject' => 'נושא']);
        $html = $this->buildBody();

        if ($html === null) {
            return;
        }

        $to = $this->sendListIds
            ? MailingList::whereIn('id', $this->sendListIds)->get()->map->displayName()->implode(', ').$this->ownershipSuffix()." ({$this->selectedRecipientCount} כתובות)"
            : null;

        $this->showEmailPreview(new EmailMessage($this->sendSubject, $html), $to);
    }

    /**
     * No list ticked pops a warning up and sends nothing. Otherwise, once the
     * email is valid, the app's confirm dialog asks first, and only its
     * "אישור" calls send(true) — the real send.
     */
    public function send(ActivityLogger $activityLogger, bool $confirmed = false): void
    {
        abort_unless(auth()->user()->can('mailing-lists.manage'), 403);

        $this->sendError = null;

        if (! $this->sendListIds) {
            $this->notifyWarning('לא נבחרה רשימת תפוצה. יש לסמן לפחות רשימה אחת לפני שליחת המייל.', sticky: true);

            return;
        }

        if ($this->ownershipFilter() === []) {
            $this->notifyWarning('לא סומנה אף בעלות. יש לסמן לפחות בעלות אחת לפני שליחת המייל.', sticky: true);

            return;
        }

        $data = $this->validate([
            'sendListIds' => ['required', 'array', 'min:1'],
            'sendListIds.*' => ['exists:mailing_lists,id'],
            'sendSubject' => ['required', 'string', 'max:255'],
            'sendOwnerships' => ['array'],
            'sendOwnerships.*' => [\Illuminate\Validation\Rule::in($this->ownershipChoices())],
        ], ['sendListIds.required' => 'יש לבחור לפחות רשימה אחת.'], ['sendListIds' => 'רשימות', 'sendSubject' => 'נושא']);

        $html = $this->buildBody();

        if ($html === null) {
            return;
        }

        $lists = MailingList::whereIn('id', $data['sendListIds'])->get();
        $ownerships = $this->ownershipFilter();
        $names = $lists->map->displayName()->implode(', ').$this->ownershipSuffix();
        $recipientCount = count(MailingList::recipientsOf($lists, $ownerships));

        if ($recipientCount === 0) {
            $this->sendError = match (true) {
                $ownerships !== null => 'ברשימות שנבחרו אין נמענים עם כתובת דוא"ל בבעלות שנבחרה.',
                $lists->count() === 1 => "ברשימה \"{$names}\" אין עדיין נמענים עם כתובת דוא\"ל.",
                default => 'ברשימות שנבחרו אין עדיין נמענים עם כתובת דוא"ל.',
            };

            return;
        }

        if (! $confirmed) {
            $question = "הודעות המייל יישלחו לכל הנמענים ברשימות התפוצה ({$names} — {$recipientCount} נמענים). האם לשלוח?";
            $this->js('confirmDialog('.json_encode($question, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP).').then((ok) => ok && $wire.send(true))');

            return;
        }

        $send = MailingListSend::create([
            'user_id' => auth()->id(),
            'subject' => $data['sendSubject'],
            'content_type' => $this->sendMode,
            'body_html' => $html,
            'recipient_count' => $recipientCount,
            'ownership_filter' => $ownerships,
            'status' => MailingListSend::STATUS_QUEUED,
        ]);
        $send->mailingLists()->attach($lists->pluck('id'));
        MailingListSendAttachment::whereIn('id', $this->storedAttachmentIds)->whereNull('mailing_list_send_id')->update(['mailing_list_send_id' => $send->id]);
        $this->storedAttachmentIds = [];

        SendMailingListEmail::dispatch($send->id);

        $activityLogger->log('mailing_list.email_sent', "נשלח מייל לרשימות התפוצה {$names} ({$recipientCount} נמענים): {$send->subject}", [
            'metadata' => ['mailing_list_send_id' => $send->id],
        ]);

        foreach ($this->sendFiles as $file) {
            $file->delete();
        }

        $this->reset(['sendListIds', 'sendOwnerships', 'sendTemplateId', 'sendSubject', 'sendBody', 'sendHtml', 'htmlFile', 'sendFiles', 'sendLinks', 'emailPreview']);
        unset($this->sends);
        $this->notifySuccess("המייל נשלח ל-{$recipientCount} נמענים ({$names}). השליחה מתבצעת ברקע.");
    }

    /** Picking a template copies its subject and wording into the form — edits stay with this send. */
    public function updatedSendTemplateId(): void
    {
        $this->resetErrorBag(['sendSubject', 'sendBody', 'htmlFile', 'sendHtml']);
        $this->sendError = null;
        $template = $this->sendTemplateId !== '' ? $this->templates->firstWhere('id', (int) $this->sendTemplateId) : null;

        if (! $template) {
            $this->sendTemplateId = '';

            return;
        }

        $this->sendSubject = (string) $template->subject;
        $this->sendMode = $template->isHtml() ? 'html' : 'text';
        $template->isHtml() ? $this->sendHtml = (string) $template->content : $this->sendBody = (string) $template->content;
        $this->htmlFile = null;
        $this->emailPreview = null;
    }

    /** An uploaded HTML file becomes the HTML to send (still editable as code). */
    public function updatedHtmlFile(): void
    {
        $this->validate(['htmlFile' => ['required', 'file', 'max:2048', 'mimes:html,htm']], [], ['htmlFile' => 'קובץ HTML']);
        $this->sendHtml = (string) file_get_contents($this->htmlFile->getRealPath());
        $this->emailPreview = null;
    }

    /** The general templates (settings → תבניות דואר) offered as a starting point. */
    #[Computed]
    public function templates()
    {
        return EmailTemplate::pickable();
    }

    public function addSendLink(): void
    {
        $this->sendLinks[] = ['name' => '', 'url' => ''];
    }

    public function removeSendLink(int $index): void
    {
        unset($this->sendLinks[$index]);
        $this->sendLinks = array_values($this->sendLinks);
        $this->resetErrorBag();
        $this->discardStoredAttachments();
    }

    public function updatedSendFiles(): void
    {
        $this->validate(['sendFiles.*' => MaterialDeliveryAttachment::FILE_RULES], [], ['sendFiles.*' => 'קובץ מצורף']);
        $this->discardStoredAttachments();
    }

    public function updatedSendLinks(): void
    {
        $this->discardStoredAttachments();
    }

    public function removeSendFile(int $index): void
    {
        ($this->sendFiles[$index] ?? null)?->delete();
        unset($this->sendFiles[$index]);
        $this->sendFiles = array_values($this->sendFiles);
        $this->discardStoredAttachments();
    }

    /** The email's HTML — or null after setting $sendError / a validation error. */
    private function buildBody(): ?string
    {
        $links = $this->attachmentLinks();
        $isHtml = $this->sendMode === 'html';

        if ($isHtml) {
            if (trim($this->sendHtml) === '') {
                $this->validate(['htmlFile' => ['required']], [], ['htmlFile' => 'קובץ HTML']);
            }

            if (trim(strip_tags($this->sendHtml)) === '' && ! str_contains($this->sendHtml, '<img')) {
                $this->sendError = 'קובץ ה-HTML ריק.';

                return null;
            }
        } else {
            $this->validate(['sendBody' => ['required', 'string']], [], ['sendBody' => 'תוכן המייל']);
        }

        $body = $isHtml ? $this->sendHtml : $this->sendBody;

        // A list email goes to everyone at once — there is no one school or program to fill in.
        $personal = collect(EmailTemplate::PERSONAL_PLACEHOLDERS)->map(fn ($name) => '{{'.$name.'}}')->filter(fn ($token) => str_contains($this->sendSubject.$body, $token));

        if ($personal->isNotEmpty()) {
            $this->sendError = 'במייל לרשימות תפוצה אי אפשר למלא את השדות '.$personal->implode(', ').' — יש להסיר אותם מהנושא ומהתוכן.';

            return null;
        }

        return EmailMessage::composed($this->sendSubject, $body, $isHtml, $links)->html;
    }

    /**
     * Validates and stores the attached files and links (once — see
     * $storedAttachmentIds), and returns them as [{name, url}] for the email.
     *
     * @return array<int, array{name: string, url: string}>
     */
    private function attachmentLinks(): array
    {
        $this->validate([
            'sendFiles.*' => MaterialDeliveryAttachment::FILE_RULES,
            'sendLinks.*.url' => ['required', 'url:http,https', 'max:2048'],
            'sendLinks.*.name' => ['nullable', 'string', 'max:255'],
        ], [], ['sendFiles.*' => 'קובץ מצורף', 'sendLinks.*.url' => 'קישור', 'sendLinks.*.name' => 'שם הקישור']);

        if (! $this->storedAttachmentIds) {
            $files = array_map(fn ($file) => MailingListSendAttachment::create([
                'file_reference' => $file->storeAs('mailing-list-attachments', $file->getFilename(), 'local'),
                'file_name' => $file->getClientOriginalName(),
            ]), $this->sendFiles);

            // A link without a name is shown by its address.
            $links = array_map(fn (array $link) => MailingListSendAttachment::create([
                'url' => trim($link['url']),
                'file_name' => trim((string) ($link['name'] ?? '')) ?: (parse_url(trim($link['url']), PHP_URL_HOST) ?: trim($link['url'])),
            ]), $this->sendLinks);

            $this->storedAttachmentIds = array_map(fn (MailingListSendAttachment $a) => $a->id, [...$files, ...$links]);
        }

        return MailingListSendAttachment::whereIn('id', $this->storedAttachmentIds)->orderBy('id')->get()
            ->map(fn (MailingListSendAttachment $a) => ['name' => $a->file_name, 'url' => $a->downloadUrl()])
            ->all();
    }

    /** Drops attachments stored for files/links that have since changed — never one of a real send. */
    private function discardStoredAttachments(): void
    {
        $stale = MailingListSendAttachment::whereIn('id', $this->storedAttachmentIds)->whereNull('mailing_list_send_id')->get();
        \Illuminate\Support\Facades\Storage::disk('local')->delete($stale->pluck('file_reference')->filter()->all());
        MailingListSendAttachment::whereIn('id', $stale->pluck('id'))->delete();
        $this->storedAttachmentIds = [];
        $this->emailPreview = null;
    }

    #[Computed]
    public function lists()
    {
        $order = [MailingList::TYPE_PRIMARY => 0, MailingList::TYPE_SUBSCRIPTION => 1, MailingList::TYPE_FORMER_SUBSCRIPTION => 2, MailingList::TYPE_PROGRAM => 3, MailingList::TYPE_SUPPLIER => 4];

        return MailingList::with('program')
            ->withCount(['memberships as active_members_count' => fn ($q) => $q->where('membership_status', MailingMembership::STATUS_ACTIVE)])
            ->get()
            // A program list shows while its program is active, or while it still has members.
            ->filter(fn (MailingList $list) => $list->list_type !== MailingList::TYPE_PROGRAM || $list->program?->is_active || $list->active_members_count > 0)
            ->sortBy([fn ($a, $b) => ($order[$a->list_type] ?? 9) <=> ($order[$b->list_type] ?? 9), fn ($a, $b) => strcmp($a->name, $b->name)])
            ->values()
            ->map(function (MailingList $list) {
                $list->recipients_count = count($list->recipients());

                if ($list->list_type === MailingList::TYPE_FORMER_SUBSCRIPTION) {
                    $list->active_members_count = $list->activeMemberCount();
                }

                return $list;
            });
    }

    /** Unique addresses across the lists currently ticked — what "שליחה" would reach. */
    #[Computed]
    public function selectedRecipientCount(): int
    {
        return $this->sendListIds && $this->ownershipFilter() !== []
            ? count(MailingList::recipientsOf(MailingList::whereIn('id', $this->sendListIds)->get(), $this->ownershipFilter()))
            : 0;
    }

    /** The ticked בעלות — null when all are ticked (= no narrowing), [] when none is. */
    private function ownershipFilter(): ?array
    {
        $picked = array_values(array_intersect($this->ownershipChoices(), array_map('strval', $this->sendOwnerships)));

        if (count($picked) === count($this->ownershipChoices())) {
            return null;
        }

        // Stored and matched as '' = a school with no בעלות set.
        return array_map(fn ($o) => $o === self::NO_OWNERSHIP ? '' : $o, $picked);
    }

    private const NO_OWNERSHIP = 'ללא בעלות';

    /** The בעלות checkboxes of the send form. */
    public function ownershipChoices(): array
    {
        return [...\App\Models\School::OWNERSHIP_OPTIONS, self::NO_OWNERSHIP];
    }

    /** " — בעלות: X, Y" after the list names, when a בעלות filter is on. */
    private function ownershipSuffix(): string
    {
        $filter = $this->ownershipFilter();

        return $filter ? ' — בעלות: '.collect($filter)->map(fn ($o) => $o === '' ? 'ללא בעלות' : $o)->implode(', ') : '';
    }

    #[Computed]
    public function sends()
    {
        return MailingListSend::with('mailingLists', 'user')->latest('id')->limit(20)->get();
    }

    private const TYPE_LABELS = [
        'primary' => 'כללית',
        'program' => 'תוכנית',
        'subscription' => 'מנויים',
        'former_subscription' => 'מנויים לשעבר',
        'supplier' => 'ספקים',
    ];

    /** The list picker's groups, in the order the lists are shown. */
    private const PICKER_GROUPS = [
        'primary' => 'כללית',
        'subscription' => 'מנויים',
        'former_subscription' => 'מנויים',
        'program' => 'תוכניות',
        'supplier' => 'ספקים',
    ];

    /** @return array<string, \Illuminate\Support\Collection<int, MailingList>> group label => lists */
    public function pickerGroups(): array
    {
        return $this->lists->groupBy(fn (MailingList $list) => self::PICKER_GROUPS[$list->list_type] ?? 'אחרות')->all();
    }

    public function removeSendList(int $listId): void
    {
        $this->sendListIds = array_values(array_filter($this->sendListIds, fn ($id) => (int) $id !== $listId));
    }

    private const TYPE_BADGE_CLASSES = [
        'primary' => 'badge-primary',
        'program' => 'badge-info',
        'subscription' => 'badge-success',
        'former_subscription' => 'badge-neutral',
        'supplier' => 'badge-warning',
    ];

    public function typeLabel(string $listType): string
    {
        return self::TYPE_LABELS[$listType] ?? $listType;
    }

    public function typeBadgeClass(string $listType): string
    {
        return self::TYPE_BADGE_CLASSES[$listType] ?? 'badge-neutral';
    }
};
?>

<div>
    <div class="topbar">
        <div>
            <h1>רשימות תפוצה</h1>
        </div>
    </div>

    <div class="card" style="margin-bottom:var(--sp-lg)">
        <h3>הרשימות במערכת</h3>
        <div class="table-scroll">
        <table>
            <thead>
                <tr><th>שם רשימה</th><th>סוג</th><th>חברים</th><th>כתובות דוא"ל</th></tr>
            </thead>
            <tbody>
                @foreach ($this->lists as $list)
                    <tr wire:key="list-{{ $list->id }}">
                        <td>{{ $list->list_type === 'primary' ? 'כללית — כל הלידים והלקוחות' : $list->name }}</td>
                        <td><span class="badge {{ $this->typeBadgeClass($list->list_type) }}">{{ $this->typeLabel($list->list_type) }}</span></td>
                        <td class="ltr-num">{{ $list->active_members_count }}</td>
                        <td class="ltr-num">{{ $list->recipients_count }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        </div>
    </div>

    <div class="card" style="margin-bottom:var(--sp-lg)">
        <h3>שליחת מייל לרשימות</h3>
        <form wire:submit="send" class="form-grid">
            <div class="full">
                <label id="sendListsLabel">רשימות</label>
                @php $pickedLists = $this->lists->whereIn('id', array_map('intval', $sendListIds)); @endphp
                <div class="list-picker">
                    <div class="multi-filter list-picker-select" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape="open = false">
                        <button type="button" class="multi-filter-btn {{ $pickedLists->isNotEmpty() ? 'is-set' : '' }}" x-on:click="open = ! open" :aria-expanded="open" aria-labelledby="sendListsLabel">
                            <span class="multi-filter-value">{{ $pickedLists->isEmpty() ? 'בחירת רשימות…' : 'נבחרו '.$pickedLists->count().' רשימות' }}</span>
                            <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m4 6 4 4 4-4"/></svg>
                        </button>
                        <div class="multi-filter-panel" x-show="open" x-cloak x-transition.opacity.duration.100ms>
                            @if ($pickedLists->isNotEmpty())
                                <button type="button" class="multi-filter-clear" wire:click="$set('sendListIds', [])">ניקוי הבחירה</button>
                            @endif
                            @foreach ($this->pickerGroups() as $groupLabel => $groupLists)
                                <div class="multi-filter-group">{{ $groupLabel }}</div>
                                @foreach ($groupLists as $list)
                                    <label class="multi-filter-item" wire:key="pick-{{ $list->id }}">
                                        <input type="checkbox" value="{{ $list->id }}" wire:model.live="sendListIds">
                                        <span style="flex:1">{{ $list->displayName() }}</span>
                                        <span class="text-text-secondary ltr-num">{{ $list->recipients_count }}</span>
                                    </label>
                                @endforeach
                            @endforeach
                        </div>
                    </div>
                    <div class="list-picker-selected" aria-live="polite">
                        <div class="list-picker-selected-head">
                            <span>רשימות שנבחרו</span>
                            @if ($pickedLists->isNotEmpty())
                                <span class="ltr-num">{{ $this->selectedRecipientCount }} כתובות</span>
                            @endif
                        </div>
                        @forelse ($pickedLists as $list)
                            <span class="chip-recipient" wire:key="picked-{{ $list->id }}">
                                {{ $list->displayName() }} <span class="ltr-num" style="opacity:.75">({{ $list->recipients_count }})</span>
                                <button type="button" wire:click="removeSendList({{ $list->id }})" aria-label="הסרת {{ $list->displayName() }}">&times;</button>
                            </span>
                        @empty
                            <span class="text-text-secondary" style="font-size:var(--fs-small)">עדיין לא נבחרה רשימה.</span>
                        @endforelse
                    </div>
                </div>
                @error('sendListIds') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
            </div>
            <div class="full">
                <label>סינון לפי בעלות</label>
                <div style="display:flex; gap:var(--sp-md); flex-wrap:wrap">
                    @foreach ($this->ownershipChoices() as $ownership)
                        <label style="display:inline-flex; align-items:center; gap:8px; margin:0; font-weight:500; cursor:pointer" wire:key="own-{{ $loop->index }}"><input type="checkbox" value="{{ $ownership }}" wire:model.live="sendOwnerships" style="width:auto; margin:0">{{ $ownership }}</label>
                    @endforeach
                </div>
            </div>
            <div class="full">
                <label for="sendTemplateId">תבנית</label>
                <select id="sendTemplateId" wire:model.live="sendTemplateId">
                    <option value="">ללא תבנית — כתיבה חופשית או קובץ HTML</option>
                    @foreach ($this->templates as $template)
                        <option value="{{ $template->id }}" wire:key="tpl-{{ $template->id }}">{{ $template->name }}{{ $template->isHtml() ? ' (HTML)' : '' }}</option>
                    @endforeach
                </select>
                <div class="text-text-secondary" style="font-size:var(--fs-caption); margin-top:4px">בחירת תבנית ממלאת את הנושא והתוכן — אפשר לשנות אותם לפני השליחה, והתבנית בהגדרות לא משתנה. תבניות חדשות מוסיפים בהגדרות ← תבניות דואר.</div>
            </div>
            <div class="full">
                <label for="sendSubject">נושא</label>
                <input type="text" id="sendSubject" wire:model="sendSubject">
                @error('sendSubject') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
            </div>
            <div class="full" role="radiogroup" aria-label="סוג התוכן" style="display:flex; gap:var(--sp-xl); flex-wrap:wrap">
                <label style="display:inline-flex; align-items:center; gap:8px; margin:0; font-weight:500; cursor:pointer"><input type="radio" value="text" wire:model.live="sendMode" style="width:auto; margin:0">טקסט בתבנית המיילים של המערכת</label>
                <label style="display:inline-flex; align-items:center; gap:8px; margin:0; font-weight:500; cursor:pointer"><input type="radio" value="html" wire:model.live="sendMode" style="width:auto; margin:0">HTML משלי</label>
            </div>
            @if ($sendMode === 'html')
                <div class="full">
                    <label for="htmlFile">העלאת קובץ HTML{{ $sendHtml !== '' ? ' (מחליף את הקוד שלמטה)' : '' }}</label>
                    <input type="file" id="htmlFile" wire:model="htmlFile" accept=".html,.htm,text/html">
                    @error('htmlFile') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                </div>
                <div class="full">
                    <label for="sendHtml">קוד ה-HTML</label>
                    <textarea id="sendHtml" wire:model.blur="sendHtml" rows="10" dir="ltr" placeholder="<html>…</html>" style="font-family:ui-monospace, Menlo, Consolas, monospace; font-size:var(--fs-caption)"></textarea>
                    <div class="text-text-secondary" style="font-size:var(--fs-caption); margin-top:4px">נשלח כמו שהוא, בלי מסגרת המיילים של המערכת. אפשר להדביק קוד, להעלות קובץ או לבחור תבנית HTML — ולערוך כאן לפני השליחה.</div>
                </div>
            @else
                <div class="full">
                    <label for="sendBody">תוכן המייל</label>
                    <textarea id="sendBody" wire:model="sendBody" rows="8"></textarea>
                    @error('sendBody') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                </div>
            @endif
            <div class="full" x-data="{ uploading: false, progress: 0, failed: false }"
                x-on:livewire-upload-start="uploading = true; failed = false; progress = 0"
                x-on:livewire-upload-progress="progress = $event.detail.progress"
                x-on:livewire-upload-finish="uploading = false"
                x-on:livewire-upload-error="uploading = false; failed = true"
                x-on:livewire-upload-cancel="uploading = false">
                <label for="sendFiles">חומרים מצורפים (לא חובה)</label>
                <input type="file" id="sendFiles" wire:model="sendFiles" multiple>
                <div class="text-text-secondary" style="font-size:var(--fs-caption); margin-top:4px">PDF, Word, PowerPoint, תמונה, וידאו או שמע — עד 95MB לקובץ. סרטון גדול יותר — כקישור (למטה). במייל יופיע קישור להורדת כל קובץ — במקום <span dir="ltr">{{ \App\Models\EmailTemplate::MATERIALS_LIST_TOKEN }}</span> אם כתבתם אותו בתוכן או בקוד ה-HTML, ואחרת בסוף המייל.</div>
                <div x-show="uploading" x-cloak class="text-text-secondary" style="font-size:var(--fs-caption); margin-top:4px">מעלה את הקבצים… <span class="ltr-num" x-text="progress + '%'"></span></div>
                <div x-show="failed" x-cloak style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">העלאת הקובץ נכשלה — ייתכן שהוא גדול מ-95MB (או שכמה קבצים יחד עוברים 100MB), או שהחיבור נקטע. נסו לבחור אותו שוב, או שלחו סרטון גדול כקישור.</div>
                @error('sendFiles.*') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                @if (! empty($sendFiles))
                    <div class="chip-row" style="display:flex; flex-wrap:wrap; gap:var(--sp-sm); margin-top:var(--sp-sm)">
                        @foreach ($sendFiles as $i => $file)
                            <span class="badge badge-neutral" wire:key="send-file-{{ $i }}">{{ $file->getClientOriginalName() }} <button type="button" wire:click="removeSendFile({{ $i }})" aria-label="הסרת הקובץ" style="background:none; border:none; cursor:pointer; color:inherit; font-weight:700; padding:0 2px">×</button></span>
                        @endforeach
                    </div>
                @endif
            </div>
            <div class="full">
                <label>קישורים</label>
                @foreach ($sendLinks as $i => $link)
                    <div class="material-link-row" wire:key="send-link-{{ $i }}">
                        <div>
                            <input type="text" wire:model.blur="sendLinks.{{ $i }}.name" placeholder="שם (למשל: סרטון הדרכה)" aria-label="שם הקישור">
                            @error("sendLinks.$i.name") <div class="field-error">{{ $message }}</div> @enderror
                        </div>
                        <div>
                            <input type="url" wire:model.blur="sendLinks.{{ $i }}.url" class="ltr-num" dir="ltr" placeholder="https://" aria-label="כתובת הקישור">
                            @error("sendLinks.$i.url") <div class="field-error">{{ $message }}</div> @enderror
                        </div>
                        <button type="button" wire:click="removeSendLink({{ $i }})" class="btn btn-ghost btn-sm" aria-label="הסרת הקישור">×</button>
                    </div>
                @endforeach
                <button type="button" wire:click="addSendLink" class="btn btn-ghost btn-sm">+ הוספת קישור</button>
            </div>

            <div class="full" style="display:flex; gap:var(--sp-sm); flex-wrap:wrap">
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="send, htmlFile, sendFiles, sendTemplateId">שליחה לרשימות</button>
                <button type="button" class="btn btn-secondary" wire:click="preview" wire:loading.attr="disabled" wire:target="preview, htmlFile, sendFiles">תצוגה מקדימה</button>
            </div>
        </form>
    </div>

    <x-email-preview />

    <div class="card" @if ($this->sends->contains('status', \App\Models\MailingListSend::STATUS_QUEUED)) wire:poll.5s @endif>
        <h3>מיילים שנשלחו</h3>
        @if ($this->sends->isEmpty())
            <div class="empty-state">עדיין לא נשלחו מיילים לרשימות.</div>
        @else
            <div class="table-scroll">
            <table>
                <thead><tr><th>תאריך</th><th>רשימות</th><th>נושא</th><th>נמענים</th><th>סטטוס</th><th>נשלח ע"י</th></tr></thead>
                <tbody>
                    @foreach ($this->sends as $send)
                        <tr wire:key="send-{{ $send->id }}">
                            <td class="ltr-num">{{ $send->created_at->format('d/m/Y H:i') }}</td>
                            <td>{{ $send->listNames() }}@if ($label = $send->ownershipLabel())<div class="text-text-secondary" style="font-size:var(--fs-caption)">בעלות: {{ $label }}</div>@endif</td>
                            <td>{{ $send->subject }}</td>
                            <td class="ltr-num">{{ $send->recipient_count }}</td>
                            <td>
                                <span class="badge {{ ['sent' => 'badge-success', 'failed' => 'badge-error'][$send->status] ?? 'badge-warning' }}" @if ($send->error_message) title="{{ $send->error_message }}" @endif>{{ \App\Models\MailingListSend::STATUS_LABELS[$send->status] ?? $send->status }}</span>
                            </td>
                            <td>{{ $send->user?->name ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
        @endif
    </div>
</div>
