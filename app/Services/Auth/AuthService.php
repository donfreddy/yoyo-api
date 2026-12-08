<?php

namespace App\Services\Auth;

use App\Enums\DriverApprovalStatus;
use App\Enums\ReferralStatus;
use App\Enums\UserStatus;
use App\Enums\UserType;
use App\Exceptions\ApiException;
use App\Models\ActivityLog;
use App\Models\Referral;
use App\Models\User;
use App\Support\PhoneCountries;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Account lifecycle shared by every login method (OTP, Firebase, Google, Apple): find-or-create
 * the user, attach referral, create the driver profile and issue a Sanctum token.
 */
class AuthService
{
    /**
     * The phone must ALREADY be verified by OtpService or Firebase.
     *
     * @param  array{fcm_token?: ?string, device_type?: ?string, device_name?: ?string, app_version?: ?string}  $device
     */
    public function loginWithVerifiedPhone(UserType $type, string $countryCode, string $phone, array $device = [], ?string $referralCode = null): array
    {
        return DB::transaction(function () use ($type, $countryCode, $phone, $device, $referralCode) {
            $user = User::where(['user_type' => $type, 'country_code' => $countryCode, 'phone' => $phone])->first();
            $isNew = $user === null;

            if ($isNew) {
                $user = $this->createAccount($type, [
                    'country_code' => $countryCode,
                    'phone' => $phone,
                    'phone_verified_at' => now(),
                ], $referralCode);
            } elseif (! $user->phone_verified_at) {
                $user->phone_verified_at = now();
            }

            return $this->completeLogin($user, $device, $isNew);
        });
    }

    /**
     * Existing accounts are matched by provider id first, then by verified email.
     *
     * @param  array{id: string, email: ?string, name: ?string, avatar: ?string}  $profile
     */
    public function loginWithSocial(UserType $type, string $provider, array $profile, array $device = [], ?string $referralCode = null): array
    {
        return DB::transaction(function () use ($type, $provider, $profile, $device, $referralCode) {
            $user = User::where(['user_type' => $type, 'social_provider' => $provider, 'social_id' => $profile['id']])->first();

            // Link a social identity to an existing account with the same verified email.
            if (! $user && $profile['email']) {
                $user = User::where(['user_type' => $type, 'email' => $profile['email']])->first();
                $user?->fill(['social_provider' => $provider, 'social_id' => $profile['id']]);
            }

            $isNew = $user === null;

            if ($isNew) {
                $user = $this->createAccount($type, [
                    'name' => $profile['name'],
                    'email' => $profile['email'],
                    'email_verified_at' => $profile['email'] ? now() : null,
                    'avatar' => $profile['avatar'],
                    'social_provider' => $provider,
                    'social_id' => $profile['id'],
                ], $referralCode);
            }

            return $this->completeLogin($user, $device, $isNew);
        });
    }

    /** Attach / change the phone number of a logged-in user after it was verified. */
    public function changePhone(User $user, string $countryCode, string $phone): User
    {
        $taken = User::where(['user_type' => $user->user_type, 'country_code' => $countryCode, 'phone' => $phone])
            ->whereKeyNot($user->id)
            ->exists();

        if ($taken) {
            throw new ApiException(__('This phone number is already linked to another account.'), 422, 'phone_taken');
        }

        $user->fill(['country_code' => $countryCode, 'phone' => $phone, 'phone_verified_at' => now()])->save();

        return $user;
    }

    /**
     * Store-required account deletion: the row is soft-deleted (rides/payments kept for accounting and disputes)
     * but personal data is scrubbed and phone/email are freed so the person can register again.
     */
    public function deleteAccount(User $user, ?Model $deletedBy = null): void
    {
        if ($user->isRider() && $user->activeRide()) {
            throw new ApiException(__('Please finish or cancel your current ride before deleting your account.'), 409, 'active_ride');
        }
        if ($user->isDriver() && $user->driver?->activeRide()) {
            throw new ApiException(__('Please finish your current trip before deleting your account.'), 409, 'active_ride');
        }

        DB::transaction(function () use ($user, $deletedBy) {
            $user->tokens()->delete();

            $user->forceFill([
                'name' => 'Deleted User',
                'email' => null,
                'phone' => 'deleted-'.$user->id,
                'avatar' => null,
                'address' => null,
                'fcm_token' => null,
                'social_provider' => null,
                'social_id' => null,
                'status' => UserStatus::Inactive,
            ])->save();

            $user->driver?->update(['is_online' => false]);
            $user->savedPlaces()->delete();
            $user->emergencyContacts()->delete();
            $user->savedCards()->delete();

            ActivityLog::record('account_deleted', $deletedBy
                ? "Deleted {$user->user_type->value} account #{$user->id}"
                : "User #{$user->id} deleted their account", $user, causer: $deletedBy ?? $user);

            $user->delete();
        });
    }

    /** Creates an active account in the default language, plus a pending driver profile for drivers, and links any referral code. */
    private function createAccount(UserType $type, array $attributes, ?string $referralCode): User
    {
        // Google and Apple sign-ups have no phone yet: the default phone country's code, else the column's default.
        $countryCode = array_filter(['country_code' => $attributes['country_code'] ?? PhoneCountries::callingCode(setting('localization.default_country'))]);
        $user = User::create($attributes + $countryCode + [
            'user_type' => $type,
            'status' => UserStatus::Active,
            'language' => setting('localization.default_language'),
        ]);

        if ($type === UserType::Driver) {
            $user->driver()->create(['approval_status' => DriverApprovalStatus::Pending]);
        }

        if ($referralCode) {
            $this->attachReferral($user, $referralCode);
        }

        return $user;
    }

    /** Rewards are paid by ReferralService only after the referred user's first completed ride (prevents fake-signup farming). */
    private function attachReferral(User $user, string $code): void
    {
        if (! setting('referral.enabled')) {
            return;
        }

        $referrer = User::where('referral_code', strtoupper($code))
            ->where('user_type', $user->user_type)
            ->whereKeyNot($user->id)
            ->first();

        if (! $referrer) {
            return;
        }

        $user->forceFill(['referred_by' => $referrer->id])->save();

        Referral::create([
            'referrer_id' => $referrer->id,
            'referred_id' => $user->id,
            'referral_code' => $referrer->referral_code,
            'referrer_reward' => (float) setting('referral.referrer_reward'),
            'referred_reward' => (float) setting('referral.referred_reward'),
            'status' => ReferralStatus::Pending,
        ]);
    }

    /**
     * Saves the device details and returns the user, a new Sanctum token and whether the account is new.
     * Refuses accounts that are not active (403); drivers lose older sessions when single-device login is on.
     */
    private function completeLogin(User $user, array $device, bool $isNew): array
    {
        if ($user->status !== UserStatus::Active) {
            throw new ApiException(
                __('Your account is :status. Please contact support.', ['status' => strtolower($user->status->label())]),
                403,
                'account_'.$user->status->value
            );
        }

        $user->fill(array_filter([
            'fcm_token' => $device['fcm_token'] ?? null,
            'device_type' => $device['device_type'] ?? null,
            'app_version' => $device['app_version'] ?? null,
        ]));
        $user->last_login_at = now();
        $user->save();

        // Drivers: one active session, so dispatch offers reach exactly one phone.
        if ($user->isDriver() && config('ridex.auth.driver_single_device')) {
            $user->tokens()->delete();
        }

        $token = $user->createToken(
            $device['device_name'] ?? ($device['device_type'] ?? 'mobile'),
            [$user->user_type->value]
        )->plainTextToken;

        return ['user' => $user->fresh(['driver']), 'token' => $token, 'is_new_user' => $isNew];
    }
}
