<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 2026-12-22: a subscription delivery row may be a whole bundle included in
 * the subscription bundle, not only one of its own programs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_deliveries', function (Blueprint $table) {
            $table->foreignId('bundle_id')->nullable()->after('program_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('subscription_deliveries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('bundle_id');
        });
    }
};
