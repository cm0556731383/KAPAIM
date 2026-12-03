<?php

use App\Services\ActivityLogger;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Activity log rows that linked only a deal/document/subscription/etc. get
 * the customer they belong to, so the log can show and filter by customer.
 * Query builder on purpose: the ActivityLog model refuses updates.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('activity_logs')->whereNull('customer_id')->orderBy('id')->each(function ($row) {
            $customerId = ActivityLogger::customerIdFor((array) $row);
            if ($customerId) {
                DB::table('activity_logs')->where('id', $row->id)->update(['customer_id' => $customerId]);
            }
        });
    }

    public function down(): void
    {
        // Nothing to undo safely: the original customer_id values were null only where unknown.
    }
};
