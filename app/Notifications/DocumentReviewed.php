<?php

namespace App\Notifications;

use App\Models\DriverDocument;

class DocumentReviewed extends AppNotification
{
    /** A driver document an admin just approved or rejected; its driver is notified. */
    public function __construct(private readonly DriverDocument $document) {}

    /** Whether the admin approved the document; any other status is reported as a rejection. */
    private function approved(): bool
    {
        return $this->document->status->value === 'approved';
    }

    /** "document.approved" or "document.rejected", following the admin's decision. */
    protected function type(): string
    {
        return $this->approved() ? 'document.approved' : 'document.rejected';
    }

    /** "<Document> approved" or "<Document> rejected", with the document type's translated name. */
    protected function title(object $notifiable): string
    {
        return $this->approved()
            ? __(':document approved', ['document' => __($this->document->document_type->label())])
            : __(':document rejected', ['document' => __($this->document->document_type->label())]);
    }

    /** Confirms the verification, or asks the driver to upload the document again and gives the admin's reason. */
    protected function body(object $notifiable): string
    {
        return $this->approved()
            ? __('Your document has been verified.')
            : __('Please upload it again. Reason: :reason', ['reason' => $this->document->rejection_reason]);
    }

    /** The reviewed document's id and type, kept with the inbox entry and sent as push data. */
    protected function payload(): array
    {
        return ['document_id' => $this->document->id, 'document_type' => $this->document->document_type->value];
    }
}
