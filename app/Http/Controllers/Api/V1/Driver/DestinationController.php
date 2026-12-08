<?php

namespace App\Http\Controllers\Api\V1\Driver;

use App\Http\Controllers\Api\V1\ApiController;
use App\Services\Driver\DestinationService;
use App\Services\Maps\GeoPoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DestinationController extends ApiController
{
    /** DestinationService holds the rules: the admin switch, being online and the daily limit. */
    public function __construct(private readonly DestinationService $destinations) {}

    /** Head somewhere (e.g. home): only trips that end closer to it are offered. Counts against today's limit. */
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'address' => ['required', 'string', 'max:255'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);
        $driver = $this->currentDriver();
        $this->destinations->set($driver, $data['address'], new GeoPoint((float) $data['lat'], (float) $data['lng']));

        return $this->success($this->destinations->state($driver), __('Destination set. You will get trips heading that way.'));
    }

    /** Stop heading to the destination: every trip is offered again. */
    public function destroy(): JsonResponse
    {
        $driver = $this->currentDriver();
        $this->destinations->end($driver);

        return $this->success($this->destinations->state($driver), __('Destination cleared.'));
    }
}
