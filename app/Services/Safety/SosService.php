<?php

namespace App\Services\Safety;

use App\Enums\SosStatus;
use App\Exceptions\ApiException;
use App\Jobs\SendSms;
use App\Models\ActivityLog;
use App\Models\Admin;
use App\Models\Ride;
use App\Models\SosAlert;
use App\Models\User;

/**
 * SOS: opens an alert for the support team and texts the user's emergency contacts a live trip link
 * (or the position). Pressing again within `safety.sos_repeat_minutes` updates the open alert instead.
 */
class SosService
{
    /** Opens an alert (linked to the given or current ride) and texts the contacts; a repeat press only updates the open alert's position. */
    public function raise(User $user, ?Ride $ride, ?float $lat, ?float $lng): SosAlert
    {
        $ride ??= $user->isDriver() ? $user->driver?->activeRide() : $user->activeRide();

        $open = $user->sosAlerts()
            ->whereIn('status', SosStatus::open())
            ->where('created_at', '>=', now()->subMinutes((int) setting('safety.sos_repeat_minutes')))
            ->latest('id')
            ->first();

        if ($open) {
            $open->update(array_filter(['lat' => $lat, 'lng' => $lng], fn ($value) => $value !== null));

            return $open;
        }

        $alert = $user->sosAlerts()->create(['ride_id' => $ride?->id, 'lat' => $lat, 'lng' => $lng, 'status' => SosStatus::Active]);
        $this->alertContacts($user, $ride, $alert->map_url);

        return $alert;
    }

    /** Marks the alert acknowledged by this admin and logs it; 409 when it is already closed. */
    public function acknowledge(SosAlert $alert, Admin $admin): SosAlert
    {
        $this->assertOpen($alert);
        $alert->update(['status' => SosStatus::Acknowledged, 'handled_by' => $admin->id]);
        ActivityLog::record('sos_acknowledged', "Acknowledged SOS #{$alert->id}", $alert, [], $admin);

        return $alert;
    }

    /** Closes the alert as resolved or a false alarm, with notes, and logs it; 409 when already closed, 422 for any other outcome. */
    public function close(SosAlert $alert, Admin $admin, SosStatus $outcome, ?string $notes): SosAlert
    {
        $this->assertOpen($alert);
        if (in_array($outcome, SosStatus::open(), true)) {
            throw new ApiException(__('Choose how the alert ended.'), 422, 'invalid_outcome');
        }

        $alert->update(['status' => $outcome, 'admin_notes' => $notes, 'handled_by' => $admin->id, 'resolved_at' => now()]);
        ActivityLog::record('sos_closed', "Closed SOS #{$alert->id} as {$outcome->value}", $alert, ['notes' => $notes], $admin);

        return $alert;
    }

    /** Queues an SMS to every emergency contact with the live trip link during a ride, else the map link of the position. */
    private function alertContacts(User $user, ?Ride $ride, ?string $mapUrl): void
    {
        $contacts = $user->emergencyContacts()->get();
        if ($contacts->isEmpty()) {
            return;
        }

        $link = $ride !== null && ! $ride->status->isFinal() ? route('trip-share', $ride->ensureShareToken()) : $mapUrl;
        $message = __(':name pressed SOS in :app and may need help.', ['name' => $user->name, 'app' => setting('branding.app_name')])
            .($link ? ' '.__('Live location: :link', ['link' => $link]) : '');

        foreach ($contacts as $contact) {
            SendSms::dispatch(full_phone($contact->country_code, $contact->phone), $message);
        }
    }

    /** Throws a 409 when the alert is no longer active or acknowledged. */
    private function assertOpen(SosAlert $alert): void
    {
        if (! in_array($alert->status, SosStatus::open(), true)) {
            throw new ApiException(__('This alert is already closed.'), 409, 'sos_closed');
        }
    }
}
