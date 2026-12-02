<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which deals each contact belongs to (2026-12-02). Every contact of the
 * customer belongs to every one of its deals — a new deal included — unless
 * unticked on the contact's edit form; only those exceptions are stored
 * here. A contact unticked from a deal gets none of that deal's mail
 * (documents, SUMIT invoices/receipts, payment links, study materials).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_deal_exclusions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('deal_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['contact_id', 'deal_id']);
            $table->index('deal_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_deal_exclusions');
    }
};
