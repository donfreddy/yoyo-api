<?php

namespace App\Http\Controllers\Api\V1\Common;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\SosAlertResource;
use App\Services\Safety\SosService;
use App\Services\Sms\SmsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** SOS button (riders and drivers): alerts the safety team and texts the user's emergency contacts. */
class SosController extends ApiController
{
    /** Raises an SOS on the given or current ride and texts the emergency contacts; pressing again soon after updates the open alert. */
    public function store(Request $request, SosService $sos): JsonResponse
    {
        $data = $request->validate([
            'ride_uuid' => ['nullable', 'uuid'],
            'lat' => ['nullable', 'required_with:lng', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:-180,180'],
        ]);
        $user = $request->user();

        $alert = $sos->raise($user, $this->involvedRide($data['ride_uuid'] ?? null), $request->filled('lat') ? $request->float('lat') : null, $request->filled('lng') ? $request->float('lng') : null);

        return $this->created(new SosAlertResource($alert), $user->emergencyContacts()->exists() && SmsService::canSend()
            ? __('Our safety team and your emergency contacts have been alerted.')
            : __('Our safety team has been alerted.'));
    }
}
