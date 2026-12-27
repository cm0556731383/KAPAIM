<?php

namespace App\Console\Commands;

use App\Models\Contact;
use App\Models\MailingMembership;
use App\Models\SmovePendingSync;
use App\Services\Integrations\ExternalOperationRunner;
use App\Services\Integrations\SmoveClient;
use Illuminate\Console\Command;
use Throwable;

/**
 * Sends Smove the joins/removals that failed while it was down
 * (smove_pending_syncs). Registered every ten minutes in routes/console.php;
 * with nothing waiting it makes no request at all. The first sign that Smove
 * is still down ends the run, so an outage costs one request per run — and
 * one an hour once it has lasted over two hours (her API quota is limited).
 */
class SyncPendingSmove extends Command
{
    protected $signature = 'smove:sync-pending';

    protected $description = 'Send Smove the contacts that could not be sent while it was down';

    /** The system's Smove list, read once per run and only if needed. */
    private ?array $members = null;

    public function handle(SmoveClient $smove, ExternalOperationRunner $runner): int
    {
        $oldest = SmovePendingSync::min('created_at');

        if (! $oldest || ! $smove->isConfigured() || ! $smove->listId()) {
            return self::SUCCESS;
        }

        if (now()->subHours(2)->gt($oldest) && SmovePendingSync::where('last_attempt_at', '>', now()->subMinutes(55))->exists()) {
            return self::SUCCESS;
        }

        // Least recently tried first, so one contact Smove keeps failing on can't hold up the rest.
        $rows = SmovePendingSync::orderByRaw('last_attempt_at IS NOT NULL')->orderBy('last_attempt_at')->orderBy('id')->get();

        foreach ($rows as $row) {
            try {
                $this->process($row, $smove, $runner);
            } catch (Throwable $e) {
                if (SmovePendingSync::isOutage($e)) {
                    $row->recordFailure($e);
                    $this->warn('Smove is still unavailable — will try again.');

                    return self::SUCCESS;
                }

                // Smove answered and refused this contact: trying again won't help. Shown as a failure, like any other.
                $row->finish();
                $this->log($runner, $row, fn () => throw $e);
            }
        }

        return self::SUCCESS;
    }

    private function process(SmovePendingSync $row, SmoveClient $smove, ExternalOperationRunner $runner): void
    {
        // Deleted, changed or taken off the list here while waiting.
        if ($row->action === 'join' && ! MailingMembership::emailShouldBeListed($row->email)) {
            $row->finish();

            return;
        }

        if ($row->action === 'join' && $row->unchecked) {
            $this->members ??= $smove->listContacts($smove->listId());

            // Already on the list: linked, never re-joined (a join may reset its consent).
            if ($member = $this->members[$row->email] ?? null) {
                $this->link($row->email, $member['id']);
                $row->finish();

                return;
            }

            // Someone who unsubscribed is only re-joined with the user's approval, which
            // couldn't be asked. The nightly smove:link-contacts opens a task saying so.
            if ($smove->contactStatus($row->email) === 'Unsubscribed') {
                $row->finish();

                return;
            }
        }

        $reference = $smove->syncMailingListMembership($smove->listId(), $row->action, [
            'email' => $row->email, 'name' => $row->name, 'external_id' => $row->external_id,
        ]);

        if ($row->action === 'join' && $smove->lastContactId) {
            $this->link($row->email, $smove->lastContactId);
        }

        $row->finish();
        $this->log($runner, $row, fn () => $reference);
    }

    private function link(string $email, int $smoveId): void
    {
        Contact::whereRaw('LOWER(TRIM(email)) = ?', [$email])->update(['smove_contact_id' => $smoveId]);
    }

    private function log(ExternalOperationRunner $runner, SmovePendingSync $row, \Closure $outcome): void
    {
        $runner->run('smove', 'mailing_list_'.$row->action, 'scheduled', $outcome, array_filter([
            'customer_id' => $row->customer_id, 'lead_id' => $row->lead_id,
        ]) + [
            'user' => null,
            'description' => ($row->action === 'join' ? 'הצטרפות לרשימת התפוצה' : 'הסרה מרשימת התפוצה')." של {$row->email} (השלמה אחרי תקלה ב-Smove)",
        ]);
    }
}
