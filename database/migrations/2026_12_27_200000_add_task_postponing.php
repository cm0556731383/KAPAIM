<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 2026-12-27: every task can be put off to a later date (App\Services\TaskPostponer).
 * tasks.snoozed_until hides a task from the lists until that date. The work
 * screen's items that aren't Task rows (a receipt to issue, materials awaiting
 * confirmation) keep theirs in postponed_items.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->date('snoozed_until')->nullable()->after('due_at');
        });

        Schema::create('postponed_items', function (Blueprint $table) {
            $table->id();
            $table->string('item')->unique();
            $table->date('snoozed_until');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('postponed_items');
        Schema::table('tasks', fn (Blueprint $table) => $table->dropColumn('snoozed_until'));
    }
};
