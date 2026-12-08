<?php

namespace App\Http\Requests\Api\Driver;

use App\Enums\DocumentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Upload (or replace) a KYC document. Vehicle documents must reference one
 * of the driver's own vehicles; expiring documents need a future expiry date.
 */
class StoreDocumentRequest extends FormRequest
{
    /** Driver document upload, open before approval: type, own vehicle for vehicle documents (refused for others), files, number, expiry. */
    public function rules(): array
    {
        $type = DocumentType::tryFrom((string) $this->input('document_type'));
        $isVehicleDoc = $type && in_array($type, DocumentType::requiredForVehicle(), true);

        return [
            'document_type' => ['required', Rule::enum(DocumentType::class)],
            'vehicle_id' => $isVehicleDoc
                ? ['required', 'integer', Rule::exists('vehicles', 'id')->where('driver_id', $this->user()->driver?->id)->whereNull('deleted_at')]
                : ['prohibited'],
        ] + self::fileRules($type);
    }

    /** Shared with ReuploadDocumentRequest. */
    public static function fileRules(?DocumentType $type): array
    {
        $file = ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:'.config('ridex.uploads.max_size_kb')];

        return [
            'file_front' => ['required', ...$file],
            'file_back' => [$type?->hasBackSide() ? 'required' : 'nullable', ...$file],
            'document_number' => ['nullable', 'string', 'max:100'],
            'expires_at' => [$type?->expires() ? 'required' : 'nullable', 'date', 'after:today'],
        ];
    }

    /** The validated document type as a DocumentType. */
    public function documentType(): DocumentType
    {
        return DocumentType::from($this->validated('document_type'));
    }
}
