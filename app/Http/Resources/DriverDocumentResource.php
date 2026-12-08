<?php

namespace App\Http\Resources;

use App\Models\DriverDocument;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DriverDocument */
class DriverDocumentResource extends JsonResource
{
    /** A driver's document: type, vehicle, number, short-lived signed file links, expiry with expired and expiring-soon flags, review status and reason. */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'document_type' => $this->document_type->value,
            'document_type_label' => __($this->document_type->label()),
            'vehicle_id' => $this->vehicle_id,
            'document_number' => $this->document_number,
            'file_front_url' => $this->file_front_url, // signed, expires after RIDEX_PRIVATE_URL_TTL minutes
            'file_back_url' => $this->file_back_url,
            'expires_at' => $this->expires_at?->toDateString(),
            'is_expired' => $this->isExpired(),
            // Within the reminder window: time to upload a renewal.
            'expiring_soon' => $this->isExpiringWithin((int) setting('documents.expiry_warning_days')),
            'status' => $this->status->value,
            'rejection_reason' => $this->rejection_reason,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'uploaded_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
