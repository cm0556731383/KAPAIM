<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Price by number of students (2026-12-02): ticked on the deal card, the
 * agreed amount is students_count × price_per_student. Null = a fixed amount.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->decimal('price_per_student', 10, 2)->nullable()->after('students_count');
        });
    }

    public function down(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->dropColumn('price_per_student');
        });
    }
};
