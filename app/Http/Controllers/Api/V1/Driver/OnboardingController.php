<?php

namespace App\Http\Controllers\Api\V1\Driver;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\Driver\UpdateDriverProfileRequest;
use App\Services\Driver\OnboardingService;
use App\Services\Media\FileUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Driver onboarding (available before approval): checklist + status, personal
 * details (step 1), and submit for admin review.
 */
class OnboardingController extends ApiController
{
    /** OnboardingService builds the checklist and decides when the application may be submitted. */
    public function __construct(private readonly OnboardingService $onboarding) {}

    /** The driver's checklist: approval status, rejection reason, can_submit and the profile, documents and vehicle steps. */
    public function status(): JsonResponse
    {
        return $this->success($this->onboarding->status($this->currentDriver()));
    }

    /** Step 1: saves the personal details, photo and city and returns the updated checklist; identity fields are locked once verified. */
    public function updateProfile(UpdateDriverProfileRequest $request, FileUploadService $files): JsonResponse
    {
        $driver = $this->currentDriver();
        $user = $request->user();

        DB::transaction(function () use ($request, $files, $driver, $user) {
            $user->fill($request->safe()->only(['name', 'email', 'gender', 'date_of_birth', 'address']));
            if ($request->hasFile('avatar')) {
                $user->avatar = $files->storePublic($request->file('avatar'), 'avatars', $user->avatar);
            }
            if ($user->isDirty('email')) {
                $user->email_verified_at = null;
            }
            $user->save();

            $driver->update(['city_id' => $request->validated('city_id')]);
        });

        return $this->success($this->onboarding->status($driver->refresh()), __('Profile saved.'));
    }

    /** Sends the application to admin review; refused while a step is incomplete, or once it is under review or approved. */
    public function submit(): JsonResponse
    {
        $driver = $this->onboarding->submit($this->currentDriver());

        return $this->success(
            $this->onboarding->status($driver),
            __('Thanks! Your documents were submitted. We will notify you once they are reviewed.')
        );
    }
}
