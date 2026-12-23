<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Contacts entered on a returning customer's lead belong to that lead
 * (2026-12-23): its card shows only them, never the customer card's, and they
 * join the customer when the lead does. Null for every other contact.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->foreignId('lead_id')->nullable()->after('customer_id')->constrained('leads')->nullOnDelete();
        });

        // Until now they were told apart only by having no customer yet.
        DB::table('leads')->whereNotNull('returning_customer_id')->whereNull('converted_at')->whereNotNull('school_id')
            ->orderBy('id')->get(['id', 'school_id'])
            ->each(fn ($lead) => DB::table('contacts')->where('school_id', $lead->school_id)->whereNull('customer_id')
                ->update(['lead_id' => $lead->id]));
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lead_id');
        });
    }
};
