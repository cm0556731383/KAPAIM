<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Central sink every module streams events into (build-plan 01). Call via
 * app(ActivityLogger::class)->log(...) — see docs/build-plan/01-core-users-roles-activity-log.md.
 */
class ActivityLogger
{
    private const RELATED_ENTITY_KEYS = [
        'school_id', 'lead_id', 'customer_id', 'deal_id', 'subscription_id',
        'material_delivery_id', 'task_id', 'document_id', 'expense_id', 'external_operation_id',
    ];

    /**
     * @param  array<string, mixed>  $context  Optional keys: metadata (array), occurred_at
     *                                         (Carbon|string), user (User|null — defaults to
     *                                         the authenticated user; pass null explicitly for
     *                                         a system/integration-triggered event), plus any of
     *                                         self::RELATED_ENTITY_KEYS to link the entry.
     */
    public function log(string $activityType, string $description, array $context = []): ActivityLog
    {
        $user = array_key_exists('user', $context)
            ? $context['user']
            : auth()->user();

        $related = Arr::only($context, self::RELATED_ENTITY_KEYS);
        $related['customer_id'] ??= self::customerIdFor($related);

        return ActivityLog::create(array_merge(
            [
                'activity_type' => $activityType,
                'description' => $description,
                'metadata' => $context['metadata'] ?? null,
                'occurred_at' => $context['occurred_at'] ?? Carbon::now(),
                'user_id' => $user instanceof User ? $user->id : null,
            ],
            array_filter($related, fn ($v) => $v !== null),
        ));
    }

    /**
     * The customer an entry belongs to when the caller linked only a deal,
     * document, subscription etc. — so the activity log can show and filter by
     * customer. Lead entries count only for a lead of an existing customer
     * (returning customer); a new lead has no customer yet.
     *
     * @param  array<string, mixed>  $related
     */
    public static function customerIdFor(array $related): ?int
    {
        $id = fn (string $table, string $column, $key) => $key
            ? DB::table($table)->where('id', $key)->value($column)
            : null;

        $dealCustomer = fn ($dealId) => $id('deals', 'customer_id', $dealId);

        $customerId = $related['customer_id'] ?? null
            ?: $dealCustomer($related['deal_id'] ?? null)
            ?: $id('subscriptions', 'customer_id', $related['subscription_id'] ?? null)
            ?: $id('material_deliveries', 'customer_id', $related['material_delivery_id'] ?? null)
            ?: $id('tasks', 'customer_id', $related['task_id'] ?? null)
            ?: $dealCustomer($id('tasks', 'deal_id', $related['task_id'] ?? null))
            ?: $dealCustomer($id('documents', 'deal_id', $related['document_id'] ?? null))
            ?: (($related['school_id'] ?? null) ? DB::table('customers')->where('school_id', $related['school_id'])->value('id') : null)
            ?: $id('leads', 'returning_customer_id', $related['lead_id'] ?? null);

        return $customerId ? (int) $customerId : null;
    }
}
