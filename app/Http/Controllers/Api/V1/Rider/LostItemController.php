<?php

namespace App\Http\Controllers\Api\V1\Rider;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\LostItemResource;
use App\Models\LostItem;
use App\Models\Ride;
use App\Services\Support\LostItemService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Lost & Found: the rider reports an item left in the car; the driver answers from the driver app. */
class LostItemController extends ApiController
{
    /** The rider's lost-item reports, newest first and paginated, each with its ride. */
    public function index(Request $request): JsonResponse
    {
        $items = LostItem::where('rider_id', $request->user()->id)->with('ride')->latest()->paginate((int) setting('support.per_page'));

        return $this->success(LostItemResource::collection($items));
    }

    /** Reports an item left on the rider's own completed ride and tells the driver; refused before completion or after the reporting window. */
    public function store(Request $request, Ride $ride, LostItemService $lostItems): JsonResponse
    {
        $this->abortUnlessOwner($ride, 'rider_id', $request->user()->id);
        $data = $request->validate([
            'item_name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'contact_phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[\d\s-]{5,20}$/'],
        ]);

        $item = $lostItems->report($ride, $request->user(), $data);

        return $this->created(new LostItemResource($item->setRelation('ride', $ride)), __('We have told your driver. You will be notified when they reply.'));
    }
}
