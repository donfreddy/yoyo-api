<?php

namespace App\Http\Controllers\Api\V1\Rider;

use App\Exceptions\ApiException;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\Rider\EmergencyContactRequest;
use App\Http\Resources\EmergencyContactResource;
use App\Models\EmergencyContact;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Trusted contacts: texted on SOS, and sent the live trip link when `auto_share_trips` is on. */
class EmergencyContactController extends ApiController
{
    /** The rider's emergency contacts, by name. */
    public function index(Request $request): JsonResponse
    {
        return $this->success(EmergencyContactResource::collection($request->user()->emergencyContacts()->orderBy('name')->get()));
    }

    /** Adds an emergency contact; refused once the rider has the maximum allowed in the safety settings. */
    public function store(EmergencyContactRequest $request): JsonResponse
    {
        $contacts = $request->user()->emergencyContacts();
        $max = (int) setting('safety.max_emergency_contacts');
        if ($contacts->count() >= $max) {
            throw new ApiException(__('You can add up to :count emergency contacts.', ['count' => $max]), 422, 'contacts_limit');
        }

        return $this->created(new EmergencyContactResource($contacts->create($request->validated())), __('Emergency contact added.'));
    }

    /** Edits one of the rider's own contacts; 404 for anyone else's. */
    public function update(EmergencyContactRequest $request, EmergencyContact $emergencyContact): JsonResponse
    {
        $this->abortUnlessOwner($emergencyContact, 'user_id', $request->user()->id);
        $emergencyContact->update($request->validated());

        return $this->success(new EmergencyContactResource($emergencyContact), __('Emergency contact updated.'));
    }

    /** Removes one of the rider's own contacts; 404 for anyone else's. */
    public function destroy(Request $request, EmergencyContact $emergencyContact): JsonResponse
    {
        $this->abortUnlessOwner($emergencyContact, 'user_id', $request->user()->id);
        $emergencyContact->delete();

        return $this->success(message: __('Emergency contact removed.'));
    }
}
