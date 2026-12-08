<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Exceptions\ApiException;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\Auth\FirebaseLoginRequest;
use App\Http\Requests\Api\Auth\SendOtpRequest;
use App\Http\Requests\Api\Auth\SocialLoginRequest;
use App\Http\Requests\Api\Auth\UpdateFcmTokenRequest;
use App\Http\Requests\Api\Auth\VerifyOtpRequest;
use App\Http\Resources\UserResource;
use App\Services\Auth\AuthService;
use App\Services\Auth\IdTokenVerifier;
use App\Services\Auth\OtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Auth for both apps: OTP, Firebase Phone or Google/Apple, all returning { token, is_new_user, user }.
 * The app then checks user.is_profile_complete (riders) or GET /driver/onboarding (drivers).
 */
class AuthController extends ApiController
{
    /** Account handling, texted codes and the Firebase / Google / Apple token checks, injected by Laravel. */
    public function __construct(
        private readonly AuthService $auth,
        private readonly OtpService $otp,
        private readonly IdTokenVerifier $tokens,
    ) {}

    /** Texts a sign-in or phone-change code and returns its lifetime; refused when sign-in runs on Firebase Phone Auth instead. */
    public function sendOtp(SendOtpRequest $request): JsonResponse
    {
        $result = $this->otp->send(
            $request->validated('country_code'),
            $request->validated('phone'),
            $request->validated('purpose') ?? 'login'
        );

        return $this->success($result, __('Verification code sent.'));
    }

    /** Checks the texted code, then signs in or creates the account; wrong, expired or over-tried codes and blocked accounts are refused. */
    public function verifyOtp(VerifyOtpRequest $request): JsonResponse
    {
        $countryCode = $request->validated('country_code');
        $phone = $request->validated('phone');

        $this->otp->verify($countryCode, $phone, $request->validated('code'));

        return $this->loginResponse($this->auth->loginWithVerifiedPhone(
            $request->userType(), $countryCode, $phone, $request->deviceInfo(), $request->validated('referral_code')
        ));
    }

    /** Signs in or signs up with a Firebase Phone Auth ID token; refuses a phone number that differs from the one Firebase verified. */
    public function firebaseLogin(FirebaseLoginRequest $request): JsonResponse
    {
        $countryCode = $request->validated('country_code');
        $phone = $request->validated('phone');
        $verified = $this->tokens->verifyFirebase($request->validated('id_token'));

        // The client-supplied split must match the number Firebase actually verified.
        if ($verified['phone'] !== full_phone($countryCode, $phone)) {
            throw new ApiException(__('Phone number does not match the verified number.'), 422, 'phone_mismatch');
        }

        return $this->loginResponse($this->auth->loginWithVerifiedPhone(
            $request->userType(), $countryCode, $phone, $request->deviceInfo(), $request->validated('referral_code')
        ));
    }

    /** Google or Apple sign-in: verifies the ID token, then signs in, links by email or creates the account; 403 when that provider is off. */
    public function socialLogin(SocialLoginRequest $request): JsonResponse
    {
        $provider = $request->validated('provider');

        if (! setting("auth.social_{$provider}_enabled")) {
            throw new ApiException(__(':provider sign-in is disabled.', ['provider' => ucfirst($provider)]), 403, 'social_disabled');
        }

        $profile = $provider === 'google'
            ? $this->tokens->verifyGoogle($request->validated('id_token'))
            : $this->tokens->verifyApple($request->validated('id_token'));

        $profile['name'] ??= $request->validated('name');

        return $this->loginResponse($this->auth->loginWithSocial(
            $request->userType(), $provider, $profile, $request->deviceInfo(), $request->validated('referral_code')
        ));
    }

    /** The signed-in user; for drivers, also the driver profile with its current vehicle and vehicle type. */
    public function me(Request $request): JsonResponse
    {
        return $this->success(new UserResource($request->user()->load('driver.currentVehicle.vehicleType')));
    }

    /** Revokes this device's token and clears its push token; drivers also go offline so dispatch skips them. */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->currentAccessToken()->delete();

        // Stop pushes to this device. Drivers also go offline so dispatch skips them.
        $user->forceFill(['fcm_token' => null])->save();
        $user->driver?->update(['is_online' => false]);

        return $this->success(message: __('Logged out.'));
    }

    /** Saves the phone's FCM push token, with the device type and app version when sent. */
    public function updateFcmToken(UpdateFcmTokenRequest $request): JsonResponse
    {
        $request->user()->fill($request->validated())->save();

        return $this->success(message: __('Device updated.'));
    }

    /** Deletes the account as app stores require: personal data is wiped, rides and payments are kept; refused during an active ride. */
    public function deleteAccount(Request $request): JsonResponse
    {
        $this->auth->deleteAccount($request->user());

        return $this->success(message: __('Your account has been deleted.'));
    }

    /** The reply every sign-in method shares: Bearer token, is_new_user and the user, with a welcome message for new accounts. */
    private function loginResponse(array $result): JsonResponse
    {
        return $this->success([
            'token' => $result['token'],
            'token_type' => 'Bearer',
            'is_new_user' => $result['is_new_user'],
            'user' => new UserResource($result['user']),
        ], $result['is_new_user'] ? __('Welcome! Your account has been created.') : __('Logged in successfully.'));
    }
}
