<?php

namespace App\Services\Driver;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Models\Driver;
use App\Models\DriverDocument;
use App\Services\Media\FileUploadService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * One current document per (driver, type, vehicle): a new upload soft-deletes the previous one so the admin keeps
 * an audit trail. An approved copy still in force stays until its renewal is approved, so renewing early keeps the driver working.
 */
class DocumentService
{
    /** Takes the upload service that keeps document scans on the private disk. */
    public function __construct(private readonly FileUploadService $files) {}

    /**
     * @param  array{document_number?: ?string, expires_at?: ?string}  $meta
     */
    public function upload(Driver $driver, DocumentType $type, UploadedFile $front, ?UploadedFile $back = null, ?int $vehicleId = null, array $meta = []): DriverDocument
    {
        $directory = "driver-documents/{$driver->id}";

        // Store files first; if the DB write fails we remove them again.
        $frontPath = $this->files->storePrivate($front, $directory);
        $backPath = $back ? $this->files->storePrivate($back, $directory) : null;

        try {
            return DB::transaction(function () use ($driver, $type, $vehicleId, $frontPath, $backPath, $meta) {
                $driver->documents()
                    ->where('document_type', $type)
                    ->where('vehicle_id', $vehicleId)
                    ->get()
                    ->reject->isInForce()
                    ->each->delete(); // soft delete – history kept

                return $driver->documents()->create([
                    'document_type' => $type,
                    'vehicle_id' => $vehicleId,
                    'document_number' => $meta['document_number'] ?? null,
                    'expires_at' => $meta['expires_at'] ?? null,
                    'file_front' => $frontPath,
                    'file_back' => $backPath,
                    'status' => DocumentStatus::Pending,
                ]);
            });
        } catch (\Throwable $e) {
            $this->files->deletePrivate($frontPath);
            $this->files->deletePrivate($backPath);

            throw $e;
        }
    }

    /** Replace an existing document, keeping its type and vehicle. */
    public function reupload(DriverDocument $document, UploadedFile $front, ?UploadedFile $back, array $meta): DriverDocument
    {
        return $this->upload($document->driver, $document->document_type, $front, $back, $document->vehicle_id, $meta);
    }
}
