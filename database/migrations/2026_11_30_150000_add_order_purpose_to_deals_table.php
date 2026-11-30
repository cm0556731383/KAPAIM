<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The purpose of the order (2026-11-30): optional free text on every deal,
 * e.g. "קיטנת חנוכה". Edited on the deal card, imported with deals, and
 * available to documents as {deal.order_purpose}.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->text('order_purpose')->nullable()->after('special_request');
        });
    }

    public function down(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->dropColumn('order_purpose');
        });
    }
};
