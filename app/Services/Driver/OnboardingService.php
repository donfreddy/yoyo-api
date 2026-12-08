<?php

namespace App\Services\Driver;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\DriverApprovalStatus;
use App\Exceptions\ApiException;
use App\Http\Resources\DriverDocumentResource;
use App\Http\Resources\VehicleResource;
use App\Models\ActivityLog;
use App\Models\Driver;
use App\Models\DriverDocument;
use App\Models\Vehicle;
use Illuminate\Support\Collection;

/**
 * KYC checklist: profile (18+, city), documents, vehicle, submit. Pending/approved documents count as provided;
 * the app renders status() directly, so adding a required DocumentType needs no app update.
 */
class OnboardingService
{
    /**
     * The driver app's checklist: approval status, rejection reason, can_submit and the profile, documents and vehicle steps.
     * can_submit is true only when every step is complete and the application is pending or was rejected.
     */
    public function status(Driver $driver): array
    {
        // Always reload: status() is often called right after an upload in the same request.
        $driver->load(['user', 'documents', 'vehicles.vehicleType']);

        $profileComplete = $this->profileComplete($driver);
        $personalDocs = $this->checklist($driver->documents->whereNull('vehicle_id'), DocumentType::requiredForDriver());

        $vehicle = $this->primaryVehicle($driver);
        $vehicleDocs = $vehicle
            ? $this->checklist($driver->documents->where('vehicle_id', $vehicle->id), DocumentType::requiredForVehicle())
            : $this->checklist(collect(), DocumentType::requiredForVehicle());

        $documentsComplete = collect($personalDocs)->every(fn ($item) => $item['provided']);
        $vehicleComplete = $vehicle && collect($vehicleDocs)->every(fn ($item) => $item['provided']);

        $canSubmit = $profileComplete && $documentsComplete && $vehicleComplete
            && in_array($driver->approval_status, [DriverApprovalStatus::Pending, DriverApprovalStatus::Rejected], true);

        return [
            'approval_status' => $driver->approval_status->value,
            'rejection_reason' => $driver->rejection_reason,
            'can_submit' => $canSubmit,
            'steps' => [
                'profile' => ['complete' => $profileComplete, 'city_id' => $driver->city_id],
                'documents' => ['complete' => $documentsComplete, 'items' => $personalDocs],
                'vehicle' => [
                    'complete' => $vehicleComplete,
                    'vehicle' => $vehicle ? new VehicleResource($vehicle) : null,
                    'documents' => $vehicleDocs,
                ],
            ],
        ];
    }

    /** Send the application to the admin review queue. */
    public function submit(Driver $driver): Driver
    {
        $status = $this->status($driver);

        match ($driver->approval_status) {
            DriverApprovalStatus::Approved => throw new ApiException(__('Your account is already approved.'), 409, 'already_approved'),
            DriverApprovalStatus::UnderReview => throw new ApiException(__('Your application is already under review.'), 409, 'already_submitted'),
            default => null,
        };

        if (! $status['can_submit']) {
            throw new ApiException(__('Please complete all onboarding steps before submitting.'), 422, 'onboarding_incomplete', data: ['onboarding' => $status]);
        }

        $driver->update(['approval_status' => DriverApprovalStatus::UnderReview, 'rejection_reason' => null]);

        ActivityLog::record('submitted', "Driver #{$driver->id} submitted documents for review", $driver, causer: $driver->user);

        return $driver;
    }

    /** Whether the profile step is done: the user has a name and a date of birth and the driver has chosen a city. */
    public function profileComplete(Driver $driver): bool
    {
        return filled($driver->user->name) && $driver->user->date_of_birth !== null && $driver->city_id !== null;
    }

    /** Default vehicle, else the most recently added one. */
    private function primaryVehicle(Driver $driver): ?Vehicle
    {
        return $driver->vehicles->firstWhere('is_default', true) ?? $driver->vehicles->sortByDesc('id')->first();
    }

    /**
     * Required documents with the latest upload of each (provided = pending or approved and not expired).
     *
     * @param  Collection<int, DriverDocument>  $documents
     * @param  array<int, DocumentType>  $required
     */
    public function checklist(Collection $documents, array $required): array
    {
        return array_map(function (DocumentType $type) use ($documents) {
            /** @var DriverDocument|null $doc */
            $doc = $documents->where('document_type', $type)->sortByDesc('id')->first();
            $usable = $doc && in_array($doc->status, [DocumentStatus::Pending, DocumentStatus::Approved], true) && ! $doc->isExpired();

            return [
                'type' => $type->value,
                'label' => __($type->label()),
                'has_back_side' => $type->hasBackSide(),
                'requires_expiry' => $type->expires(),
                'provided' => $usable,
                'document' => $doc ? new DriverDocumentResource($doc) : null,
            ];
        }, $required);
    }
}
