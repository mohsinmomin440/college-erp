<?php

declare(strict_types=1);

namespace App\Services\Core;

use App\Models\Upload;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Private file storage (roadmap 9.5): random file names on the private
 * `local` disk, metadata in `uploads`. Files are streamed only after the
 * caller has authorized the request.
 */
final class UploadService
{
    public const DISK = 'local';

    public function store(UploadedFile $file, string $directory, ?Model $owner = null, ?int $uploadedBy = null): Upload
    {
        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension());
        $path = $file->storeAs(trim($directory, '/'), Str::random(40).($extension !== '' ? '.'.$extension : ''), self::DISK);

        return Upload::query()->create([
            'uploadable_type' => $owner?->getMorphClass(),
            'uploadable_id' => $owner?->getKey(),
            'disk' => self::DISK,
            'path' => (string) $path,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime' => (string) ($file->getMimeType() ?? 'application/octet-stream'),
            'size' => (int) $file->getSize(),
            'uploaded_by' => $uploadedBy,
        ]);
    }

    /** Delete stored files (e.g. after a failed transaction). */
    public function deleteFiles(Upload ...$uploads): void
    {
        foreach ($uploads as $upload) {
            Storage::disk($upload->disk)->delete($upload->path);
        }
    }

    public function contents(Upload $upload): ?string
    {
        return Storage::disk($upload->disk)->get($upload->path);
    }

    /** "data:image/png;base64,…" for PDFs, or null when the file is missing / not an image. */
    public function dataUri(Upload $upload): ?string
    {
        $contents = $upload->isImage() ? $this->contents($upload) : null;

        return $contents === null ? null : 'data:'.$upload->mime.';base64,'.base64_encode($contents);
    }

    /** Show inline (images, PDF) with a safe file name. */
    public function response(Upload $upload): StreamedResponse
    {
        $inline = $upload->isImage() || $upload->mime === 'application/pdf';

        return Storage::disk($upload->disk)->response($upload->path, $upload->original_name, [
            'Content-Type' => $upload->mime,
            'X-Content-Type-Options' => 'nosniff',
        ], $inline ? 'inline' : 'attachment');
    }
}
