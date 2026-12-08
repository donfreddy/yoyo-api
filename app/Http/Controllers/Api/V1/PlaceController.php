<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\Maps\GeoPoint;
use App\Services\Maps\PlacesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlaceController extends ApiController
{
    private const SESSION_TOKEN_RULES = ['nullable', 'string', 'regex:'.PlacesService::SESSION_TOKEN_PATTERN];

    /** PlacesService calls Google Places and Geocoding with the server key, so the key never ships in the apps. */
    public function __construct(private readonly PlacesService $places) {}

    /** Google Places suggestions for the typed text (2+ characters), biased towards ?lat&lng; an empty list when Google is not set up or fails. */
    public function autocomplete(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:200'],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
            'session_token' => self::SESSION_TOKEN_RULES,
        ]);

        $near = isset($data['lat']) ? new GeoPoint($data['lat'], $data['lng']) : null;

        return $this->success($this->places->autocomplete($data['q'], $near, $data['session_token'] ?? null));
    }

    /** A suggestion's name, address and coordinates in the request language, cached; 404 when Google returns no such place. */
    public function show(Request $request, string $placeId): JsonResponse
    {
        $sessionToken = $request->validate(['session_token' => self::SESSION_TOKEN_RULES])['session_token'] ?? null;

        $place = $this->places->details($placeId, $sessionToken);

        return $place ? $this->success($place) : $this->error(__('Place not found.'), 404, 'place_not_found');
    }

    /** The readable address at a GPS point (e.g. for "Current location"); the coordinates themselves when Google gives none. */
    public function reverse(Request $request): JsonResponse
    {
        $data = $request->validate(['lat' => ['required', 'numeric', 'between:-90,90'], 'lng' => ['required', 'numeric', 'between:-180,180']]);

        return $this->success(['address' => $this->places->reverse(new GeoPoint($data['lat'], $data['lng']))]);
    }
}
