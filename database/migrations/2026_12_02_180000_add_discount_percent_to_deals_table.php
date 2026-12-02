<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Discount percent per deal (2026-12-02). The deal's lines keep the price
 * before the discount; agreed_amount is after it. The invoice shows the
 * lines plus a negative "הנחה X%" line.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->decimal('discount_percent', 5, 2)->nullable()->after('price_per_student');
        });
    }

    public function down(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->dropColumn('discount_percent');
        });
    }
};
