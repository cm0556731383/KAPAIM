<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 2026-12-22: when a customer came in from an Excel import (null = opened in
 * the system), so the dashboard can leave imported customers out of its
 * figures, at the business owner's request.
 *
 * Customers imported until now are found through the activity log: each
 * import logs how many customers it created right after creating them, one
 * after the other, so they are the last ones opened before that entry.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->timestamp('imported_at')->nullable()->after('converted_at');
        });

        $manual = DB::table('activity_logs')->where('activity_type', 'customer.created_manually')
            ->whereNotNull('customer_id')->pluck('customer_id');

        foreach (DB::table('activity_logs')->where('activity_type', 'customers.imported')->orderBy('id')->get() as $log) {
            $count = (int) (json_decode((string) $log->metadata, true)['created'] ?? 0);

            if ($count < 1) {
                continue;
            }

            $ids = DB::table('customers')->where('created_at', '<=', $log->created_at)
                ->whereNull('imported_at')->whereNotIn('id', $manual)
                ->orderByDesc('id')->limit($count)->pluck('id');

            DB::table('customers')->whereIn('id', $ids)->update(['imported_at' => $log->created_at]);
        }
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('imported_at');
        });
    }
};
