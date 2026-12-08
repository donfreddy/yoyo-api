<?php

namespace App\Listeners;

use App\Enums\RideStatus;
use App\Events\RideStatusChanged;
use App\Jobs\SendSms;
use Illuminate\Contracts\Queue\ShouldQueue;

/** When a trip starts, contacts marked "auto-share trips" get the live trip link by SMS. */
class ShareTripWithContacts implements ShouldQueue
{
    /** On a trip start, queues one SMS with the vehicle, plate and live link per auto-share contact; other changes are ignored. */
    public function handle(RideStatusChanged $event): void
    {
        $ride = $event->ride;
        if ($ride->status !== RideStatus::Started) {
            return;
        }

        $ride->loadMissing(['rider', 'vehicle']);
        $contacts = $ride->rider?->emergencyContacts()->where('auto_share_trips', true)->get() ?? collect();
        if ($contacts->isEmpty()) {
            return;
        }

        $message = __(':name started a :app trip in a :vehicle (:plate). Follow it live: :link', [
            'name' => $ride->rider->name,
            'app' => setting('branding.app_name'),
            'vehicle' => $ride->vehicle?->display_name,
            'plate' => $ride->vehicle?->plate_number,
            'link' => route('trip-share', $ride->ensureShareToken()),
        ]);

        foreach ($contacts as $contact) {
            SendSms::dispatch(full_phone($contact->country_code, $contact->phone), $message);
        }
    }
}
