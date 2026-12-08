<?php

namespace App\Http\Controllers\Api\V1\Rider;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\Rider\SavedPlaceRequest;
use App\Http\Resources\SavedPlaceResource;
use App\Models\SavedPlace;
use App\Services\Maps\AddressResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SavedPlaceController extends ApiController
{
    /** Looks up an address the app couldn't name (empty or bare coordinates) from the place's point. */
    public function __construct(private readonly AddressResolver $addresses) {}

    /** The rider's saved places, sorted by label and newest first within each label. */
    public function index(Request $request): JsonResponse
    {
        return $this->success(SavedPlaceResource::collection($request->user()->savedPlaces()->orderBy('label')->latest()->get()));
    }

    /** Saves a place for the rider; there can be only one home and one work place. */
    public function store(SavedPlaceRequest $request): JsonResponse
    {
        return $this->created(new SavedPlaceResource($request->user()->savedPlaces()->create($this->attributes($request))));
    }

    /** Edits one of the rider's own places (still one home and one work at most); 404 for anyone else's. */
    public function update(SavedPlaceRequest $request, SavedPlace $savedPlace): JsonResponse
    {
        $this->abortUnlessOwner($savedPlace, 'user_id', $request->user()->id);
        $savedPlace->update($this->attributes($request));

        return $this->success(new SavedPlaceResource($savedPlace), __('Place updated.'));
    }

    /** Removes one of the rider's own places; 404 for anyone else's. */
    public function destroy(Request $request, SavedPlace $savedPlace): JsonResponse
    {
        $this->abortUnlessOwner($savedPlace, 'user_id', $request->user()->id);
        $savedPlace->delete();

        return $this->success(message: __('Place removed.'));
    }

    /** The validated place with a real address, or an empty one when nobody knows it (never the coordinates). */
    private function attributes(SavedPlaceRequest $request): array
    {
        $data = $request->validated();
        $data['address'] = $this->addresses->resolve($data['address'], (float) $data['lat'], (float) $data['lng']) ?? '';

        return $data;
    }
}
