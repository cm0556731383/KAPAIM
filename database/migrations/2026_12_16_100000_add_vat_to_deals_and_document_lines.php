<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 2026-12-16: a deal may include VAT (מע"מ). deals.vat_percent is the rate
 * frozen on the deal when it's ticked (null = no VAT); the deal's
 * agreed_amount is then the final price including VAT. An invoice of such a
 * deal carries one automatic "מע"מ" line (document_lines.is_vat).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->decimal('vat_percent', 5, 2)->nullable()->after('discount_percent');
        });

        Schema::table('document_lines', function (Blueprint $table) {
            $table->boolean('is_vat')->default(false)->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('deals', fn (Blueprint $table) => $table->dropColumn('vat_percent'));
        Schema::table('document_lines', fn (Blueprint $table) => $table->dropColumn('is_vat'));
    }
};
