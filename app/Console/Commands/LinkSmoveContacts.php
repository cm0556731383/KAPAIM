<?php

namespace App\Console\Commands;

use App\Models\Contact;
use App\Models\Customer;
use App\Models\MailingMembership;
use App\Models\SmovePendingSync;
use App\Models\Task;
use App\Models\User;
use App\Services\CustomerImport;
use App\Services\Integrations\SmoveClient;
use Illuminate\Console\Command;

/**
 * Links every contact to its contact on the system's Smove list
 * (contacts.smove_contact_id, shown as "Smove" on the customer card), by
 * email — the same match the customer import makes. A contact whose email
 * isn't on the list (any more) is unlinked. Nothing is sent to Smove.
 *
 * Joins already link as they happen (MailingMembership::pushToSmove()); this
 * fills in contacts that existed before that, and keeps the mark true when
 * someone is added to or removed from the list in Smove itself. Registered
 * daily in routes/console.php.
 *
 * Business owner, 2026-12-03: a contact that should be on the list but isn't
 * found there opens a task to handle it — one per customer (task_type
 * smove_missing, on the home screen), naming its missing contacts, and closed
 * once they're all found. Beside each, why it's missing
 * (SmoveClient::whyNotOnList(), 2026-12-22). "Should be": a customer's contact with an email,
 * not accounting-only (those are never sent to Smove), of a customer on a
 * mailing list.
 */
class LinkSmoveContacts extends Command
{
    protected $signature = 'smove:link-contacts';

    protected $description = 'Link contacts to their contact on the Smove list, by email';

    public function handle(CustomerImport $import, SmoveClient $client): int
    {
        $smove = $import->smoveList();

        if ($smove['state'] === 'off') {
            $this->info('Smove is not connected — nothing to link.');

            return self::SUCCESS;
        }

        if ($smove['state'] === 'error') {
            $this->error($smove['message']);

            return self::FAILURE;
        }

        $linked = 0;
        $unlinked = 0;

        Contact::query()->select(['id', 'email', 'smove_contact_id'])->chunkById(500, function ($contacts) use ($smove, &$linked, &$unlinked) {
            foreach ($contacts as $contact) {
                $id = $smove['members'][mb_strtolower(trim((string) $contact->email))]['id'] ?? null;

                if ((int) $contact->smove_contact_id === (int) $id) {
                    continue;
                }

                Contact::whereKey($contact->id)->update(['smove_contact_id' => $id]);
                $id ? $linked++ : $unlinked++;
            }
        });

        $missing = $this->missingContacts($smove['members']);
        $this->keepTasks($missing, $client);

        $this->info("Linked {$linked}, unlinked {$unlinked} contact(s). ".$missing->flatten()->count().' contact(s) missing from Smove.');

        return self::SUCCESS;
    }

    public const TASK_TYPE = 'smove_missing';

    /** The missing contacts of a task, each with its reason — the text shown on the bell and the work list. */
    public static function details(Task $task): string
    {
        return collect(explode("\n", (string) $task->description))
            ->filter(fn ($line) => str_starts_with($line, '• '))
            ->map(fn ($line) => substr($line, strlen('• ')))
            ->implode(' · ');
    }

    /** customer id => the contacts that should be on the Smove list but aren't. */
    private function missingContacts(array $members)
    {
        $listed = MailingMembership::where('membership_status', MailingMembership::STATUS_ACTIVE)
            ->whereNotNull('customer_id')
            ->select('customer_id');

        // Waiting for Smove to work again (smove:sync-pending) — a task only if that takes over a day.
        $waiting = SmovePendingSync::where('created_at', '>', now()->subDay())->pluck('email');

        return Contact::whereIn('customer_id', $listed)
            ->whereNotNull('email')->where('email', '!=', '')
            ->orderBy('id')
            ->get()
            ->reject(fn (Contact $contact) => $contact->isAccountingOnly()
                || $waiting->contains(mb_strtolower(trim((string) $contact->email)))
                || isset($members[mb_strtolower(trim((string) $contact->email))]))
            ->groupBy('customer_id');
    }

    /** Opens (or refreshes) one task per customer with missing contacts, closes the rest. */
    private function keepTasks($missing, SmoveClient $client): void
    {
        Task::where('task_type', self::TASK_TYPE)->where('status', Task::STATUS_OPEN)
            ->whereNotIn('customer_id', $missing->keys()->all())
            ->get()->each->markDone();

        // All found: a contact that goes missing later is a new task.
        Task::where('task_type', self::TASK_TYPE)->whereNotNull('handled_at')
            ->whereNotIn('customer_id', $missing->keys()->all())->update(['handled_at' => null]);

        foreach ($missing as $customerId => $contacts) {
            // Marked "טופל" for these very contacts: only a further missing one opens a task.
            $handled = Task::where('task_type', self::TASK_TYPE)->whereNotNull('handled_at')
                ->where('customer_id', $customerId)->pluck('description')->implode("\n");

            if ($handled !== '' && $contacts->every(fn (Contact $c) => str_contains($handled, ' — '.$c->email.': '))) {
                continue;
            }

            $customer = Customer::with('lead', 'school')->find($customerId);
            $description = "אנשי הקשר האלה לא נמצאו ברשימת התפוצה ב-Smove בבדיקה הלילית:\n"
                .$contacts->map(fn (Contact $c) => '• '.($c->name ?: 'ללא שם').' — '.$c->email.': '.$client->whyNotOnList($c->email))->implode("\n");

            $task = Task::where('task_type', self::TASK_TYPE)->where('status', Task::STATUS_OPEN)
                ->where('customer_id', $customerId)->first();

            if ($task) {
                $task->update(['description' => $description]);

                continue;
            }

            $userId = $customer?->lead?->assigned_user_id ?? User::query()->orderBy('id')->value('id');

            if ($userId) {
                Task::create([
                    'user_id' => $userId,
                    'customer_id' => $customerId,
                    'task_type' => self::TASK_TYPE,
                    'status' => Task::STATUS_OPEN,
                    'title' => 'לבדוק סנכרון ל-Smove — '.($customer?->school?->name ?? 'לקוחה #'.$customerId),
                    'description' => $description,
                    'due_at' => now(),
                ]);
            }
        }
    }
}
