<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Program details asked for by the business owner (2026-11-29): סוג תכנית,
 * אורך and הברה — optional free text, on the catalog screen and in the
 * catalog import.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('programs', function (Blueprint $table) {
            $table->string('program_type')->nullable()->after('description');
            $table->string('duration')->nullable()->after('program_type');
            $table->string('havara')->nullable()->after('duration');
        });
    }

    public function down(): void
    {
        Schema::table('programs', function (Blueprint $table) {
            $table->dropColumn(['program_type', 'duration', 'havara']);
        });
    }
};
