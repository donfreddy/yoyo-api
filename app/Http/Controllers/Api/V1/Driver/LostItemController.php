<?php

namespace App\Http\Controllers\Api\V1\Driver;

use App\Enums\LostItemStatus;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\LostItemResource;
use App\Models\LostItem;
use App\Services\Support\LostItemService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Lost items reported on the driver's trips: found, returned or not found. */
class LostItemController extends ApiController
{
    /** Lost items reported on the driver's trips, newest first and paginated, each with its ride. */
    public function index(Request $request): JsonResponse
    {
        $items = LostItem::where('driver_id', $this->currentDriver()->id)->with('ride')->latest()->paginate((int) setting('support.per_page'));

        return $this->success(LostItemResource::collection($items));
    }

    /** Answers a report on the driver's own trip as found, returned or not found, and tells the rider; closed reports are refused. */
    public function update(Request $request, LostItem $lostItem, LostItemService $lostItems): JsonResponse
    {
        $this->abortUnlessOwnedByCurrentDriver($lostItem);
        $data = $request->validate([
            'status' => ['required', Rule::enum(LostItemStatus::class)->only(LostItemStatus::driverUpdates())],
            'response' => ['nullable', 'string', 'max:1000'],
        ]);

        $item = $lostItems->answerByDriver($lostItem, LostItemStatus::from($data['status']), $data['response'] ?? null);

        return $this->success(new LostItemResource($item->load('ride')), __('Thanks, the rider has been told.'));
    }
}
