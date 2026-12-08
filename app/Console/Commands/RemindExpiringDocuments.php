<?php

namespace App\Console\Commands;

use App\Enums\DocumentStatus;
use App\Models\DriverDocument;
use App\Notifications\DocumentExpiring;
use Illuminate\Console\Command;

/**
 * Daily: one reminder when a driver's current document enters the warning window, and one more
 * once it has expired. Superseded documents (a newer upload of the same type) are skipped.
 */
class RemindExpiringDocuments extends Command
{
    private const CHUNK_SIZE = 100;

    protected $signature = 'ridex:remind-expiring-documents';

    protected $description = 'Notify drivers whose KYC documents expire soon or have expired';

    /** Notifies each driver whose approved or pending document is due a reminder, then stamps it so the same reminder is not repeated. */
    public function handle(): int
    {
        $sent = 0;

        DriverDocument::query()
            ->with('driver.user')
            ->whereIn('status', [DocumentStatus::Approved, DocumentStatus::Pending])
            ->whereNotNull('expires_at')
            ->whereDate('expires_at', '<=', today()->addDays((int) setting('documents.expiry_warning_days')))
            ->where(fn ($q) => $q->whereNull('expiry_reminder_sent_at')
                ->orWhere(fn ($q) => $q->whereDate('expires_at', '<', today())->whereColumn('expiry_reminder_sent_at', '<', 'expires_at')))
            ->chunkById(self::CHUNK_SIZE, function ($documents) use (&$sent) {
                foreach ($documents as $document) {
                    if ($this->isSuperseded($document) || ! $document->driver?->user) {
                        continue;
                    }

                    $document->driver->user->notify(new DocumentExpiring($document));
                    $document->update(['expiry_reminder_sent_at' => now()]);
                    $sent++;
                }
            });

        $this->info("Sent {$sent} document expiry reminder(s).");

        return self::SUCCESS;
    }

    /** Whether the driver uploaded a newer document of the same type for the same vehicle (or for themselves). */
    private function isSuperseded(DriverDocument $document): bool
    {
        return DriverDocument::where('driver_id', $document->driver_id)
            ->where('document_type', $document->document_type)
            ->where('vehicle_id', $document->vehicle_id)
            ->where('id', '>', $document->id)
            ->exists();
    }
}
