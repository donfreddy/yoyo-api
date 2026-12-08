<?php

namespace App\Services\Driver;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\DriverApprovalStatus;
use App\Enums\VehicleStatus;
use App\Exceptions\ApiException;
use App\Models\ActivityLog;
use App\Models\Admin;
use App\Models\Driver;
use App\Models\DriverDocument;
use App\Models\Vehicle;
use App\Notifications\DocumentReviewed;
use App\Notifications\DriverApplicationReviewed;
use App\Notifications\VehicleReviewed;
use Illuminate\Support\Facades\DB;

/**
 * Admin KYC decisions. Approval requires approved, unexpired driver documents plus an approved default
 * vehicle with its documents; approvalBlockers() lists what is missing. Decisions are logged and notified.
 */
class DriverReviewService
{
    /** @return array<int, string> Human-readable reasons approval is blocked (empty = can approve). */
    public function approvalBlockers(Driver $driver): array
    {
        $driver->load(['user', 'documents', 'vehicles']);
        $blockers = [];

        if (! $driver->user->name || ! $driver->city_id) {
            $blockers[] = __('Profile is incomplete (name / city).');
        }

        foreach (DocumentType::requiredForDriver() as $type) {
            if (! $this->hasApprovedDocument($driver, $type, null)) {
                $blockers[] = __(':document is not approved.', ['document' => __($type->label())]);
            }
        }

        $vehicle = $driver->vehicles->firstWhere('is_default', true);
        if (! $vehicle) {
            $blockers[] = __('No default vehicle.');
        } else {
            if (! $vehicle->isApproved()) {
                $blockers[] = __('Vehicle :plate is not approved.', ['plate' => $vehicle->plate_number]);
            }
            foreach (DocumentType::requiredForVehicle() as $type) {
                if (! $this->hasApprovedDocument($driver, $type, $vehicle->id)) {
                    $blockers[] = __(':document for :plate is not approved.', ['document' => __($type->label()), 'plate' => $vehicle->plate_number]);
                }
            }
        }

        return $blockers;
    }

    /**
     * Approves the driver on behalf of the admin, logs it and notifies them; an already approved driver is returned unchanged.
     * Throws ApiException (422) with the approvalBlockers() list while anything required is missing.
     */
    public function approve(Driver $driver, Admin $admin): Driver
    {
        if ($driver->isApproved()) {
            return $driver;
        }

        if ($blockers = $this->approvalBlockers($driver)) {
            throw new ApiException(__('The driver cannot be approved yet.'), 422, 'approval_blocked', errors: ['blockers' => $blockers]);
        }

        DB::transaction(function () use ($driver, $admin) {
            $driver->update([
                'approval_status' => DriverApprovalStatus::Approved,
                'approved_at' => now(),
                'approved_by' => $admin->id,
                'rejection_reason' => null,
            ]);
            ActivityLog::record('approved', "Approved driver #{$driver->id}", $driver, causer: $admin);
        });

        $driver->user->notify(new DriverApplicationReviewed($driver, true));

        return $driver;
    }

    /** Rejects the application with the reason, takes the driver offline, logs it and notifies them; approved drivers can be rejected too. */
    public function reject(Driver $driver, string $reason, Admin $admin): Driver
    {
        DB::transaction(function () use ($driver, $reason, $admin) {
            $driver->update([
                'approval_status' => DriverApprovalStatus::Rejected,
                'rejection_reason' => $reason,
                'is_online' => false,
            ]);
            ActivityLog::record('rejected', "Rejected driver #{$driver->id}", $driver, ['reason' => $reason], $admin);
        });

        $driver->user->notify(new DriverApplicationReviewed($driver, false, $reason));

        return $driver;
    }

    /**
     * Approves or rejects one document, logs it and notifies the driver; an approval soft-deletes the older copies it replaces.
     * Throws ApiException (422) when asked to approve an expired document.
     */
    public function reviewDocument(DriverDocument $document, bool $approve, ?string $reason, Admin $admin): DriverDocument
    {
        if ($approve && $document->isExpired()) {
            throw new ApiException(__('An expired document cannot be approved.'), 422, 'document_expired');
        }

        DB::transaction(function () use ($document, $approve, $reason, $admin) {
            $document->update([
                'status' => $approve ? DocumentStatus::Approved : DocumentStatus::Rejected,
                'rejection_reason' => $approve ? null : $reason,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ]);

            // An approved renewal replaces the copy that stayed in force while it was reviewed.
            if ($approve) {
                $document->driver->documents()
                    ->where('document_type', $document->document_type)
                    ->where('vehicle_id', $document->vehicle_id)
                    ->where('id', '<', $document->id)
                    ->get()
                    ->each->delete();
            }
        });

        ActivityLog::record($approve ? 'document_approved' : 'document_rejected',
            "{$document->document_type->label()} of driver #{$document->driver_id} ".($approve ? 'approved' : 'rejected'),
            $document->driver, ['document_id' => $document->id, 'reason' => $reason], $admin);

        $document->driver->user->notify(new DocumentReviewed($document));

        return $document;
    }

    /**
     * Approves or rejects a vehicle, logs it and notifies the driver.
     * Throws ApiException (422) when approving a vehicle whose required documents are not all approved and unexpired.
     */
    public function reviewVehicle(Vehicle $vehicle, bool $approve, ?string $reason, Admin $admin): Vehicle
    {
        if ($approve) {
            $missing = array_filter(DocumentType::requiredForVehicle(), fn (DocumentType $type) => ! $this->hasApprovedDocument($vehicle->driver, $type, $vehicle->id));
            if ($missing) {
                throw new ApiException(__('Approve the vehicle documents first: :docs.', [
                    'docs' => implode(', ', array_map(fn ($t) => __($t->label()), $missing)),
                ]), 422, 'vehicle_documents_pending');
            }
        }

        $vehicle->update([
            'status' => $approve ? VehicleStatus::Approved : VehicleStatus::Rejected,
            'rejection_reason' => $approve ? null : $reason,
        ]);

        ActivityLog::record($approve ? 'vehicle_approved' : 'vehicle_rejected',
            "Vehicle {$vehicle->plate_number} ".($approve ? 'approved' : 'rejected'),
            $vehicle->driver, ['vehicle_id' => $vehicle->id, 'reason' => $reason], $admin);

        $vehicle->driver->user->notify(new VehicleReviewed($vehicle));

        return $vehicle;
    }

    /** Whether an approved copy of this document type, unexpired as of today, exists for the vehicle (null = the driver's own). */
    private function hasApprovedDocument(Driver $driver, DocumentType $type, ?int $vehicleId): bool
    {
        return $driver->documents()
            ->where('document_type', $type)
            ->where('vehicle_id', $vehicleId)
            ->where('status', DocumentStatus::Approved)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhereDate('expires_at', '>=', today()))
            ->exists();
    }
}
