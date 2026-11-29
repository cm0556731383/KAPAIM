<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * More program details (2026-11-29): "מתאים לכיתות" (optional free text,
 * also in the catalog import) and "קבצים נלווים" — files uploaded per program
 * on the catalog screen, kept on the private 'local' disk under
 * ProgramFile::DIRECTORY.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('programs', function (Blueprint $table) {
            $table->string('suitable_grades')->nullable()->after('havara');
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

    public function down(): void
    {
        Schema::dropIfExists('program_files');

        Schema::table('programs', function (Blueprint $table) {
            $table->dropColumn('suitable_grades');
        });
    }
};
