<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A failed external operation the business owner marked as no longer
 * relevant (2026-12-04) — it stays in the activity log, but leaves the home
 * page's "משימות ופריטי טיפול" list (DashboardSummary::failedIntegrationItems()).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('external_operations', function (Blueprint $table) {
            $table->timestamp('dismissed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('external_operations', function (Blueprint $table) {
            $table->dropColumn('dismissed_at');
        });
    }
};
