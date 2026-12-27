<?php

namespace App\Services;

use App\Models\Bundle;
use App\Models\Deal;
use App\Models\Document;
use App\Models\MaterialDelivery;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * A deal's handling tasks (business owner, 2026-12-02). Each is a plain Task
 * row on the deal, open while its step is due and closed (done) once it isn't:
 *
 *  - send_contract: a quote was confirmed but no contract has been sent yet.
 *  - collection: the order form and contract are both signed, or an invoice
 *    was issued, and the deal is not paid (or covered by checks received).
 *    ProcessCollectionTasks renews it weekly. Before the deal's expected
 *    payment date (תאריך צפי תשלום) it waits, put off to that date: the money
 *    counts in the balance, but the task isn't on the lists yet.
 *  - send_materials: an invoice was issued (or the deal is paid) and a
 *    program in the deal has no materials delivery to the customer yet.
 *
 * A past deal (is_past_deal) or a cancelled one gets none and its open ones close.
 * sync() runs whenever a deal, its documents, its payments or the customer's
 * material deliveries are saved, and nightly for every deal.
 */
class DealTasks
{
    public const SEND_CONTRACT = 'send_contract';

    public const COLLECTION = 'collection';

    public const SEND_MATERIALS = 'send_materials';

    public const TITLES = [
        self::SEND_CONTRACT => 'לשלוח חוזה',
        self::COLLECTION => 'משימת גבייה',
        self::SEND_MATERIALS => 'לשלוח חומרים',
    ];

    public static function sync(?Deal $deal): void
    {
        if (! $deal || ! $deal->exists) {
            return;
        }

        $deal = Deal::with(['status', 'documents', 'items.bundle', 'customer.lead'])->find($deal->id);

        if (! $deal) {
            return;
        }

        $active = ! $deal->is_past_deal && $deal->status?->name !== Deal::CANCELLED_STATUS_NAME;
        $documents = $deal->documents;

        self::keep($deal, self::SEND_CONTRACT, $active && self::needsContract($documents));
        self::keep($deal, self::COLLECTION, $active && self::needsCollection($deal, $documents));
        self::keep($deal, self::SEND_MATERIALS, $active && self::needsMaterials($deal));
    }

    public static function syncAll(): void
    {
        Deal::query()->orderBy('id')->pluck('id')->each(fn (int $id) => self::sync(Deal::find($id)));
    }

    /** Opens one task of $type for the deal when $needed (unless a user marked it handled), closes every open one otherwise. */
    public static function keep(Deal $deal, string $type, bool $needed): void
    {
        $open = Task::where('deal_id', $deal->id)->where('task_type', $type)->where('status', Task::STATUS_OPEN)->get();

        if (! $needed) {
            $open->each->markDone();
            // The step is behind us: if it's ever due again, that's a new task.
            Task::where('deal_id', $deal->id)->where('task_type', $type)->whereNotNull('handled_at')->update(['handled_at' => null]);

            return;
        }

        // Marked "טופל" by a user: not opened again.
        if ($open->isEmpty() && ! Task::where('deal_id', $deal->id)->where('task_type', $type)->whereNotNull('handled_at')->exists()) {
            self::open($deal, $type);
        }
    }

    public static function open(Deal $deal, string $type): ?Task
    {
        $userId = $deal->customer?->lead?->assigned_user_id ?? User::query()->orderBy('id')->value('id');

        if (! $userId) {
            return null;
        }

        $waitsUntil = $type === self::COLLECTION ? self::collectionWaitsUntil($deal) : null;

        return Task::create([
            'user_id' => $userId,
            'customer_id' => $deal->customer_id,
            'deal_id' => $deal->id,
            'task_type' => $type,
            'status' => Task::STATUS_OPEN,
            'title' => self::TITLES[$type].' — '.$deal->itemsLabel(),
            'due_at' => $waitsUntil ?? ($type === self::COLLECTION ? now()->addDays(7) : now()),
            'snoozed_until' => $waitsUntil,
        ]);
    }

    /** The deal's expected payment date, while it's still ahead. */
    private static function collectionWaitsUntil(Deal $deal): ?Carbon
    {
        return $deal->expected_payment_date?->isAfter(today()) ? $deal->expected_payment_date : null;
    }

    /**
     * The expected payment date was changed on the deal card: the collection
     * task moves to it — also one put off by hand or marked "טופל" before.
     */
    public static function rescheduleCollection(Deal $deal): void
    {
        Task::where('deal_id', $deal->id)->where('task_type', self::COLLECTION)->whereNotNull('handled_at')->update(['handled_at' => null]);
        self::sync($deal);

        $waitsUntil = self::collectionWaitsUntil($deal);

        Task::where('deal_id', $deal->id)->where('task_type', self::COLLECTION)->where('status', Task::STATUS_OPEN)->get()
            ->each(function (Task $task) use ($waitsUntil) {
                if ($waitsUntil) {
                    $task->postponeTo($waitsUntil);
                } elseif ($task->snoozed_until?->isAfter(today())) {
                    // No longer waiting: as if it opened now.
                    $task->update(['due_at' => now()->addDays(7), 'snoozed_until' => null]);
                }
            });
    }

    /** @param Collection<int, Document> $documents */
    private static function needsContract(Collection $documents): bool
    {
        $quoteConfirmed = $documents->contains(fn (Document $d) => $d->document_type === 'quote' && $d->confirmed_at);
        $contractSent = $documents->contains(fn (Document $d) => $d->document_type === 'contract' && $d->sent_at);

        return $quoteConfirmed && ! $contractSent;
    }

    /** @param Collection<int, Document> $documents */
    private static function needsCollection(Deal $deal, Collection $documents): bool
    {
        if ($deal->status?->name === Deal::PAID_STATUS_NAME || $deal->uncoveredBalance() <= 0) {
            return false;
        }

        $orderFormSigned = $documents->contains(fn (Document $d) => $d->document_type === 'order_form' && $d->received_at);
        $contractSigned = $documents->contains(fn (Document $d) => $d->document_type === 'contract' && $d->signed_at);

        return ($orderFormSigned && $contractSigned) || self::invoiced($deal);
    }

    private static function needsMaterials(Deal $deal): bool
    {
        if (! self::invoiced($deal) && $deal->status?->name !== Deal::PAID_STATUS_NAME) {
            return false;
        }

        return self::programIdsToSend($deal)->contains(fn (int $programId) => ! MaterialDelivery::where('customer_id', $deal->customer_id)
            ->where('program_id', $programId)
            ->exists());
    }

    /** An invoice was issued — or the deal carries its status (set by Deal::markInvoiceSent()). */
    private static function invoiced(Deal $deal): bool
    {
        return $deal->status?->name === Deal::INVOICE_SENT_STATUS_NAME || $deal->issuedInvoice() !== null;
    }

    /**
     * Programs sold directly, plus the programs of a plain bundle. A
     * subscription bundle's programs go out month by month through its
     * delivery log, not here.
     *
     * @return Collection<int, int>
     */
    public static function programIdsToSend(Deal $deal): Collection
    {
        $fromBundles = $deal->items->map->bundle->filter()
            ->reject(fn (Bundle $bundle) => $bundle->is_subscription_type)
            ->flatMap(fn (Bundle $bundle) => $bundle->allPrograms()->pluck('id'));

        return $deal->programIds()->merge($fromBundles)->map(fn ($id) => (int) $id)->unique()->values();
    }
}
