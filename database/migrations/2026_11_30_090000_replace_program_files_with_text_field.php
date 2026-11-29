<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "קבצים נלווים" is an open text field, not file uploads (business owner,
 * 2026-11-30) — program_files (2026-11-29, never used) is dropped and
 * programs.accompanying_files takes its place, on the catalog screen and in
 * the catalog import.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('program_files');

        Schema::table('programs', function (Blueprint $table) {
            $table->text('accompanying_files')->nullable()->after('suitable_grades');
        });
    }

    public function down(): void
    {
        Schema::table('programs', function (Blueprint $table) {
            $table->dropColumn('accompanying_files');
        });

        Schema::create('program_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['program_id', 'created_at']);
        });
    }
};
