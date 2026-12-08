<?php

namespace App\Enums;

/**
 * To require a new document, add a case and list it in requiredForDriver()/requiredForVehicle();
 * the driver app's onboarding checklist is built from these lists, so no app update is needed.
 */
enum DocumentType: string
{
    use HasEnumHelpers;

    case ProfilePhoto = 'profile_photo';
    case NationalId = 'national_id';
    case DrivingLicense = 'driving_license';
    case VehicleRegistration = 'vehicle_registration';
    case Insurance = 'insurance';
    case FitnessCertificate = 'fitness_certificate';
    case Other = 'other';

    /** Display name (overrides the generic "snake_case → Title Case" helper). */
    public function label(): string
    {
        return match ($this) {
            self::ProfilePhoto => 'Profile Photo',
            self::NationalId => 'National ID',
            self::DrivingLicense => 'Driving License',
            self::VehicleRegistration => 'Vehicle Registration',
            self::Insurance => 'Insurance',
            self::FitnessCertificate => 'Fitness Certificate',
            self::Other => 'Other Document',
        };
    }

    /** Documents tied to the person (driver_documents.vehicle_id = null). */
    public static function requiredForDriver(): array
    {
        return [self::ProfilePhoto, self::NationalId, self::DrivingLicense];
    }

    /** Documents tied to a specific vehicle (driver_documents.vehicle_id set). */
    public static function requiredForVehicle(): array
    {
        return [self::VehicleRegistration, self::Insurance, self::FitnessCertificate];
    }

    /** Whether the document carries an expiry date that must be tracked. */
    public function expires(): bool
    {
        return in_array($this, [self::DrivingLicense, self::Insurance, self::FitnessCertificate, self::VehicleRegistration], true);
    }

    /** Whether a back side image is expected. */
    public function hasBackSide(): bool
    {
        return in_array($this, [self::NationalId, self::DrivingLicense], true);
    }
}
