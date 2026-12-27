<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 2026-12-27: joins/removals that couldn't reach Smove (server down, blocked,
 * quota), kept until smove:sync-pending gets them through. One row per email —
 * Smove keeps one contact per email, so only the latest action matters.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('smove_pending_syncs', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('action', 10);
            $table->string('name')->nullable();
            $table->string('external_id')->nullable();
            // Added while Smove couldn't be asked whether the contact is already there.
            $table->boolean('unchecked')->default(false);
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('external_operation_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('smove_pending_syncs');
    }
};
