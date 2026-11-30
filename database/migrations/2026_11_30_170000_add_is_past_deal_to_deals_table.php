<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A past deal (2026-11-30): one from before the system — imported from Excel,
 * or marked so by hand on the deal card. It stays on the customer card and in
 * reports, but no collection task opens for it and it never shows in the
 * home page's "משימות ופריטי טיפול".
 *
 * Every deal imported until now is marked past, and its open collection
 * tasks are closed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->boolean('is_past_deal')->default(false)->after('order_purpose');
        });

        $imported = DB::table('activity_logs')
            ->where('activity_type', 'deal.created')
            ->where('description', 'like', '%מיבוא אקסל%')
            ->whereNotNull('deal_id')
            ->pluck('deal_id');

        if ($imported->isEmpty()) {
            return;
        }

        DB::table('deals')->whereIn('id', $imported)->update(['is_past_deal' => true]);

        DB::table('tasks')
            ->where('task_type', 'collection')
            ->where('status', 'open')
            ->whereIn('deal_id', $imported)
            ->update(['status' => 'done', 'completed_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->dropColumn('is_past_deal');
        });
    }
};
