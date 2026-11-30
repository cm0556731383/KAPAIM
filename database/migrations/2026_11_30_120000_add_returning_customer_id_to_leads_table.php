<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A returning customer's new inquiry (2026-11-30): a lead opened again for a
 * school that is already a customer — e.g. a camp coordinator buying a new
 * program. It is tracked as a lead and joins the existing customer card only
 * when its quote is confirmed or it is converted by hand (Lead::convertToCustomer()).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->foreignId('returning_customer_id')->nullable()->after('school_id')->constrained('customers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('returning_customer_id');
        });
    }
};
