<?php

namespace App\Http\Resources;

use App\Enums\DocumentType;
use App\Models\Vehicle;
use App\Services\Driver\OnboardingService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Vehicle */
class VehicleResource extends JsonResource
{
    /** A driver's vehicle: type, details, plate, photo, default flag and review status; with documents loaded, also what is left to upload. */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'vehicle_type' => new VehicleTypeResource($this->whenLoaded('vehicleType')),
            'vehicle_type_id' => $this->vehicle_type_id,
            'make' => $this->make,
            'model' => $this->model,
            'year' => $this->year,
            'color' => $this->color,
            'plate_number' => $this->plate_number,
            'seats' => $this->seats,
            'display_name' => $this->display_name,
            'image_url' => $this->image_url,
            'is_default' => $this->is_default,
            'status' => $this->status->value,
            'rejection_reason' => $this->rejection_reason,
            'documents' => DriverDocumentResource::collection($this->whenLoaded('documents')),
            // What the driver still has to upload for this vehicle (the vehicle manager shows it).
            'required_documents' => $this->whenLoaded('documents', fn () => app(OnboardingService::class)->checklist($this->documents, DocumentType::requiredForVehicle())),
        ];
    }
}
