<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "תאריך עדכון" beside the deal's status (business owner, 2026-12-27): when the
 * status last changed. Existing deals: the completion date of a paid/cancelled
 * one, else the logged change to the current status, else the day it was opened.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->timestamp('status_changed_at')->nullable()->after('status_id');
        });

        $names = DB::table('status_definitions')->pluck('name', 'id');

        foreach (DB::table('deals')->get(['id', 'status_id', 'purchased_at', 'completed_at']) as $deal) {
            $logged = DB::table('activity_logs')
                ->where('activity_type', 'deal.status_changed')->where('deal_id', $deal->id)
                ->orderByDesc('occurred_at')->orderByDesc('id')->get(['metadata', 'occurred_at'])
                ->first(fn ($log) => (json_decode((string) $log->metadata, true)['new_status'] ?? null) === ($names[$deal->status_id] ?? ''));

            DB::table('deals')->where('id', $deal->id)
                ->update(['status_changed_at' => $deal->completed_at ?? $logged?->occurred_at ?? $deal->purchased_at]);
        }
    }

    public function down(): void
    {
        Schema::table('deals', fn (Blueprint $table) => $table->dropColumn('status_changed_at'));
    }
};
