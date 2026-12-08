<?php

namespace App\Http\Controllers\Api\V1\Common;

use App\Exceptions\ApiException;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\Profile\UpdateLanguageRequest;
use App\Http\Requests\Api\Profile\UpdateNotificationPreferencesRequest;
use App\Http\Requests\Api\Profile\UpdatePhoneRequest;
use App\Http\Requests\Api\Profile\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Services\Auth\AuthService;
use App\Services\Auth\IdTokenVerifier;
use App\Services\Auth\OtpService;
use App\Services\Media\FileUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Profile management shared by the rider and driver apps. */
class ProfileController extends ApiController
{
    /** The signed-in user's profile, with the driver profile for drivers. */
    public function show(Request $request): JsonResponse
    {
        return $this->success(new UserResource($request->user()->load('driver')));
    }

    /** Also used for "profile completion" right after the first login. */
    public function update(UpdateProfileRequest $request, FileUploadService $files): JsonResponse
    {
        $user = $request->user();
        $user->fill($request->safe()->except('avatar'));

        if ($request->hasFile('avatar')) {
            $user->avatar = $files->storePublic($request->file('avatar'), 'avatars', $user->avatar);
        }

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        return $this->success(new UserResource($user->load('driver')), __('Profile updated.'));
    }

    /** Add a phone (social sign-ups) or change it. Ownership proven by OTP or Firebase token. */
    public function updatePhone(UpdatePhoneRequest $request, AuthService $auth, OtpService $otp, IdTokenVerifier $tokens): JsonResponse
    {
        $countryCode = $request->validated('country_code');
        $phone = $request->validated('phone');

        if ($request->filled('firebase_id_token')) {
            $verified = $tokens->verifyFirebase($request->validated('firebase_id_token'));
            if ($verified['phone'] !== full_phone($countryCode, $phone)) {
                throw new ApiException(__('Phone number does not match the verified number.'), 422, 'phone_mismatch');
            }
        } else {
            $otp->verify($countryCode, $phone, $request->validated('code'), 'change_phone');
        }

        $user = $auth->changePhone($request->user(), $countryCode, $phone);

        return $this->success(new UserResource($user->load('driver')), __('Phone number updated.'));
    }

    /** Saves the user's language (an active language code); notifications sent to them then use it. */
    public function updateLanguage(UpdateLanguageRequest $request): JsonResponse
    {
        $request->user()->update(['language' => $request->validated('language')]);

        return $this->success(['language' => $request->validated('language')], __('Language updated.'));
    }

    /** Switches notification types and channels on or off; keys not sent keep their value, and safety alerts always go out. */
    public function updateNotificationPreferences(UpdateNotificationPreferencesRequest $request): JsonResponse
    {
        $user = $request->user();
        $user->notification_preferences = array_merge($user->notification_preferences ?? [], $request->preferences());
        $user->save();

        return $this->success(['notification_preferences' => $user->notification_preferences], __('Preferences saved.'));
    }
}
