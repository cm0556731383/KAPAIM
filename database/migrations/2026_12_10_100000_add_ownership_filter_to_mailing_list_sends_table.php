<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A mailing-list send may be narrowed to schools of some בעלות (2026-12-10):
 * the chosen School::OWNERSHIP_OPTIONS ('' = none set), null = everyone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mailing_list_sends', function (Blueprint $table) {
            $table->json('ownership_filter')->nullable()->after('recipient_count');
        });
    }

    public function down(): void
    {
        Schema::table('mailing_list_sends', function (Blueprint $table) {
            $table->dropColumn('ownership_filter');
        });
    }
};
