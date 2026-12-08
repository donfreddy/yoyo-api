<?php

namespace App\Services\Admin;

use App\Enums\UserStatus;
use App\Exceptions\ApiException;
use App\Models\ActivityLog;
use App\Models\User;
use App\Notifications\AccountStatusChanged;
use Illuminate\Support\Facades\DB;

/**
 * A non-active status takes effect immediately (tokens revoked, driver forced offline).
 * Users with a ride in progress cannot be blocked until it is ended or cancelled.
 */
class AccountStatusService
{
    /**
     * Sets the account status, logs the change and notifies the user; a non-active status revokes their tokens and takes a driver offline.
     * Does nothing when the status is unchanged; throws ApiException (409) when deactivating a user with a ride in progress.
     */
    public function change(User $user, UserStatus $status, ?string $reason = null): User
    {
        if ($user->status === $status) {
            return $user;
        }

        if ($status !== UserStatus::Active) {
            $activeRide = $user->isDriver() ? $user->driver?->activeRide() : $user->activeRide();
            if ($activeRide) {
                throw new ApiException(__('This user has a ride in progress (:booking). End or cancel it first.', ['booking' => $activeRide->booking_number]), 409, 'active_ride');
            }
        }

        DB::transaction(function () use ($user, $status, $reason) {
            $old = $user->status;
            $user->forceFill(['status' => $status])->save();

            if ($status !== UserStatus::Active) {
                $user->tokens()->delete();
                $user->driver?->update(['is_online' => false]);
            }

            ActivityLog::record('status_changed', "Changed {$user->user_type->value} #{$user->id} status from {$old->value} to {$status->value}", $user, [
                'old' => $old->value, 'new' => $status->value, 'reason' => $reason,
            ]);
        });

        $user->notify(new AccountStatusChanged($status, $reason));

        return $user;
    }
}
