<?php

namespace App\Notifications;

use App\Models\DriverDocument;

/** Warns before a KYC document expires, and again once it has (the driver cannot go online then). */
class DocumentExpiring extends AppNotification
{
    /** A driver's document that is about to expire or has expired, picked by the daily reminder command. */
    public function __construct(private readonly DriverDocument $document) {}

    /** True once the expiry date has passed, which turns the warning into an "expired" notice. */
    private function expired(): bool
    {
        return $this->document->expires_at->isPast();
    }

    /** "document.expired" once the date has passed, otherwise "document.expiring". */
    protected function type(): string
    {
        return $this->expired() ? 'document.expired' : 'document.expiring';
    }

    /** "<Document> expires soon", or "<Document> expired" once the date has passed. */
    protected function title(object $notifiable): string
    {
        $name = __($this->document->document_type->label());

        return $this->expired() ? __(':document expired', ['document' => $name]) : __(':document expires soon', ['document' => $name]);
    }

    /** The expiry date and a request for the renewed document; once expired, says a valid upload is needed to go online. */
    protected function body(object $notifiable): string
    {
        return $this->expired()
            ? __('Upload a valid document to go online again.')
            : __('It expires on :date. Upload the renewed document to keep driving.', ['date' => $this->document->expires_at->toFormattedDateString()]);
    }

    /** The document id and its type, kept with the inbox entry and sent as push data. */
    protected function payload(): array
    {
        return ['document_id' => $this->document->id, 'document_type' => $this->document->document_type->value];
    }
}
