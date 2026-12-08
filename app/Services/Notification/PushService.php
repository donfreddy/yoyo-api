<?php

namespace App\Services\Notification;

use App\Models\User;
use App\Services\Realtime\FirebaseService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Firebase Cloud Messaging (HTTP v1) with the server's service account. */
class PushService
{
    private const SEND_URL = 'https://fcm.googleapis.com/v1/projects/%s/messages:send';

    private const HTTP_TIMEOUT_SECONDS = 5;

    /** Firebase supplies the service account's access token and project id. */
    public function __construct(private readonly FirebaseService $firebase) {}

    /** Whether a service account with a project id is set; without one, pushes are skipped silently. */
    public function isConfigured(): bool
    {
        return $this->firebase->hasCredentials() && filled($this->firebase->projectId());
    }

    /** A token FCM no longer knows (app uninstalled / reinstalled) is removed so it is not retried. */
    public function send(User $user, PushMessage $message): void
    {
        if (! $user->fcm_token || ! $this->isConfigured()) {
            return;
        }

        $response = Http::timeout(self::HTTP_TIMEOUT_SECONDS)
            ->withToken($this->firebase->accessToken())
            ->post(sprintf(self::SEND_URL, $this->firebase->projectId()), ['message' => $message->toFcm($user->fcm_token)]);

        if ($response->successful()) {
            return;
        }

        if (collect($response->json('error.details', []))->contains('errorCode', 'UNREGISTERED')) {
            $user->forceFill(['fcm_token' => null])->save();

            return;
        }

        Log::warning("Push to user #{$user->id} failed", ['status' => $response->status(), 'error' => $response->json('error.message')]);
    }
}
