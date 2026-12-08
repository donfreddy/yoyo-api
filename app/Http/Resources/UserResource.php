<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
{
    /**
     * The signed-in user's own profile: contact details, verified flags, photo, language, status, referral code, wallet and rating.
     * Also notification preferences, profile-complete and identity-locked flags, and for a driver the driver record when loaded.
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'user_type' => $this->user_type->value,
            'name' => $this->name,
            'email' => $this->email,
            'country_code' => $this->country_code,
            'phone' => $this->phone,
            'full_phone' => $this->full_phone,
            'phone_verified' => $this->phone_verified_at !== null,
            'email_verified' => $this->email_verified_at !== null,
            'avatar_url' => $this->avatar_url,
            'gender' => $this->gender,
            'date_of_birth' => $this->date_of_birth?->toDateString(),
            'address' => $this->address,
            'language' => $this->language,
            'status' => $this->status->value,
            'referral_code' => $this->referral_code,
            'wallet_balance' => (float) $this->wallet_balance,
            'rating' => (float) $this->rating,
            'total_ratings' => $this->total_ratings,
            'social_provider' => $this->social_provider,
            'notification_preferences' => $this->notification_preferences ?? (object) [],
            'is_profile_complete' => $this->isProfileComplete(),
            // Name, date of birth and photo can't be edited in the app (a driver's were checked with their documents).
            'identity_locked' => $this->identityLocked(),
            'driver' => $this->when($this->isDriver() && $this->relationLoaded('driver') && $this->driver, fn () => new DriverResource($this->driver)),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
