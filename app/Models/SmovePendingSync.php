<?php

namespace App\Models;

use App\Services\Integrations\SmoveUnavailableException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Str;
use Throwable;

/**
 * A join/removal waiting for Smove to work again (business owner's request,
 * 2026-12-27). Written by MailingMembership::pushToSmove(), sent by
 * smove:sync-pending. One row per lower-cased email: the latest action wins.
 */
#[Fillable([
    'email', 'action', 'name', 'external_id', 'unchecked', 'customer_id', 'lead_id',
    'external_operation_id', 'attempts', 'last_error', 'last_attempt_at',
])]
class SmovePendingSync extends Model
{
    protected function casts(): array
    {
        return ['unchecked' => 'boolean', 'last_attempt_at' => 'datetime'];
    }

    public static function normalize(?string $email): string
    {
        return mb_strtolower(trim((string) $email));
    }

    public static function forEmail(?string $email): ?self
    {
        return self::where('email', self::normalize($email))->first();
    }

    /** Which of these contacts' emails (normalized) still wait to join Smove. */
    public static function joiningEmails(iterable $contacts): \Illuminate\Support\Collection
    {
        return self::where('action', 'join')
            ->whereIn('email', collect($contacts)->map(fn (Contact $contact) => self::normalize($contact->email)))
            ->pluck('email');
    }

    /** Whether this failure means "Smove isn't working now" rather than "Smove refused this contact". */
    public static function isOutage(Throwable $e): bool
    {
        return $e instanceof ConnectionException || $e instanceof SmoveUnavailableException;
    }

    /** Smove failed moments ago: don't make every contact wait for its own timeout. */
    public static function smoveJustFailed(): bool
    {
        return self::where('last_attempt_at', '>', now()->subMinutes(2))->exists();
    }

    /** @param  array{email: string, name?: ?string, external_id?: ?string}  $contact */
    public static function queue(string $action, array $contact, array $context, bool $unchecked = false, array $attempt = []): void
    {
        $previous = self::forEmail($contact['email']);

        // The failure notice of the attempt this one replaces is no longer news.
        if (isset($attempt['external_operation_id'])) {
            $previous?->dismissFailure();
        }

        self::updateOrCreate(['email' => self::normalize($contact['email'])], [
            'action' => $action,
            'name' => $contact['name'] ?? null,
            'external_id' => $contact['external_id'] ?? null,
            'unchecked' => $unchecked,
            'customer_id' => $context['customer_id'] ?? null,
            'lead_id' => $context['lead_id'] ?? null,
        ] + $attempt);
    }

    /** Done (or no longer relevant): the row goes, and so does its failure notice on the home page. */
    public function finish(): void
    {
        $this->dismissFailure();

        // Changed meanwhile from the screen → leave the newer request in place.
        self::whereKey($this->id)->where('action', $this->action)->delete();
    }

    public function recordFailure(Throwable $e): void
    {
        $this->update([
            'attempts' => $this->attempts + 1,
            'last_error' => Str::limit($e->getMessage(), 500),
            'last_attempt_at' => now(),
        ]);
    }

    private function dismissFailure(): void
    {
        if ($this->external_operation_id) {
            ExternalOperation::whereKey($this->external_operation_id)->whereNull('dismissed_at')->update(['dismissed_at' => now()]);
        }
    }
}
