<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 2026-12-27: "טופל" on a task (App\Services\TaskPostponer). Marked by a user,
 * as opposed to closed by the system once its step was done: the system must
 * not open the same task again.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['tasks', 'postponed_items'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->timestamp('handled_at')->nullable()->after('snoozed_until'));
        }
    }

    public function down(): void
    {
        foreach (['tasks', 'postponed_items'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('handled_at'));
        }
    }
};
