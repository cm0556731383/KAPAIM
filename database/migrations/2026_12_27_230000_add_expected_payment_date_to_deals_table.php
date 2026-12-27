<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "תאריך צפי תשלום" (business owner, 2026-12-27): the deal's collection task
 * shows on the lists only from this date. Existing deals get the default —
 * the day the deal was opened — so nothing changes for them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->date('expected_payment_date')->nullable()->after('purchased_at');
        });

        DB::table('deals')->update(['expected_payment_date' => DB::raw('DATE(purchased_at)')]);
    }

    public function down(): void
    {
        Schema::table('deals', fn (Blueprint $table) => $table->dropColumn('expected_payment_date'));
    }
};
