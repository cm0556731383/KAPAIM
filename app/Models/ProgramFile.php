<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * A "קובץ נלווה" of a program (2026-11-29) — uploaded on the catalog screen,
 * viewed or downloaded through the 'programs.files.show' route. Added only
 * by attachTo(), removed by remove().
 */
#[Fillable(['program_id', 'path', 'original_name', 'mime_type', 'size', 'uploaded_by'])]
class ProgramFile extends Model
{
    /** Where program files live on the private 'local' disk. */
    public const DIRECTORY = 'program-files';

    /** What may be uploaded: documents, presentations, sheets and images. */
    public const MIMES = 'pdf,doc,docx,ppt,pptx,pps,ppsx,xls,xlsx,jpg,jpeg,png,webp,gif,heic,heif';

    /** Max size per file, in KB (20MB). */
    public const MAX_KB = 20480;

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** Stores $file with $program's files. */
    public static function attachTo(Program $program, UploadedFile $file, ?User $user = null): self
    {
        return $program->files()->create([
            'path' => $file->store(self::DIRECTORY."/{$program->id}", 'local'),
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType(),
            'size' => $file->getSize() ?: 0,
            'uploaded_by' => $user?->id,
        ]);
    }

    /** Deletes the row and the stored file. */
    public function remove(): void
    {
        $path = $this->path;
        $this->delete();
        Storage::disk('local')->delete($path);
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime_type, 'image/');
    }

    /** PDFs and images open in the browser; Office files download. */
    public function opensInBrowser(): bool
    {
        return $this->isImage() || $this->mime_type === 'application/pdf';
    }

    /** "1.2MB" / "340KB". */
    public function sizeLabel(): string
    {
        return $this->size >= 1048576
            ? round($this->size / 1048576, 1).'MB'
            : max(1, (int) round($this->size / 1024)).'KB';
    }
}
