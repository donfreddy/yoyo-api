<?php

namespace App\Services\Media;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Public disk for shareable files (avatars, vehicle photos), private for KYC (signed URLs only).
 * Random file names keep originals (which may contain a person's name) out of the path.
 */
class FileUploadService
{
    /** Saves the file on the public upload disk and returns its path; the file at $replacePath is deleted afterwards. */
    public function storePublic(UploadedFile $file, string $directory, ?string $replacePath = null): string
    {
        return $this->store($file, $directory, config('ridex.uploads.disk'), $replacePath);
    }

    /** Saves the file on the private disk (KYC documents) and returns its path; the file at $replacePath is deleted afterwards. */
    public function storePrivate(UploadedFile $file, string $directory, ?string $replacePath = null): string
    {
        return $this->store($file, $directory, config('ridex.uploads.private_disk'), $replacePath);
    }

    /** Deletes a file from the public upload disk; null and external URLs are ignored. */
    public function deletePublic(?string $path): void
    {
        $this->delete(config('ridex.uploads.disk'), $path);
    }

    /** Deletes a file from the private disk; null and external URLs are ignored. */
    public function deletePrivate(?string $path): void
    {
        $this->delete(config('ridex.uploads.private_disk'), $path);
    }

    /** Stores the file under a random name with its detected extension (else the uploaded one), then removes the replaced file. */
    private function store(UploadedFile $file, string $directory, string $disk, ?string $replacePath): string
    {
        $name = Str::random(40).'.'.($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin');
        $path = Storage::disk($disk)->putFileAs(trim($directory, '/'), $file, $name);

        if ($replacePath) {
            $this->delete($disk, $replacePath);
        }

        return $path;
    }

    /** Deletes the path from the disk, skipping empty paths and full URLs (such as a Google profile photo). */
    private function delete(string $disk, ?string $path): void
    {
        if ($path && ! str_starts_with($path, 'http')) {
            Storage::disk($disk)->delete($path);
        }
    }
}
