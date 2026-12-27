<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 2026-12-27: a new lead not handled within 24 hours shows as a task on the
 * work screen (DashboardSummary::untouchedLeadItems()). Leads already older
 * than that when the feature arrives are marked handled, so the list isn't
 * flooded with old ones.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('leads')->whereNull('converted_at')->where('created_at', '<=', now()->subDay())->orderBy('id')->pluck('id')
            ->chunk(500)
            ->each(fn ($ids) => DB::table('postponed_items')->insertOrIgnore($ids->map(fn ($id) => [
                'item' => 'lead:'.$id, 'snoozed_until' => today()->toDateString(), 'handled_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ])->values()->all()));
    }

    public function down(): void
    {
        DB::table('postponed_items')->where('item', 'like', 'lead:%')->delete();
    }
};
