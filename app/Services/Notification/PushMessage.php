<?php

namespace App\Services\Notification;

/** A push notification, independent of the provider. Data values are strings (an FCM requirement). */
final class PushMessage
{
    /** Android notification channels the apps create (sound / importance per channel). */
    public const CHANNEL_GENERAL = 'general';

    public const CHANNEL_RIDE_UPDATES = 'ride_updates';

    public const CHANNEL_RIDE_REQUESTS = 'ride_requests';

    /**
     * @param  array<string, string>  $data  deep-link payload the apps read (type, ride_uuid, ...)
     * @param  string|null  $image  public URL of a picture (Android shows it; iOS needs a notification service extension)
     */
    public function __construct(
        public readonly string $title,
        public readonly string $body,
        public readonly array $data = [],
        public readonly string $channel = self::CHANNEL_GENERAL,
        public readonly bool $urgent = false,
        public readonly ?string $image = null,
    ) {}

    /** Offers, trip status and chat: sent ahead of bulk pushes such as campaigns. */
    public function isRideUpdate(): bool
    {
        return $this->channel !== self::CHANNEL_GENERAL;
    }

    /** FCM HTTP v1 "message" object for one device. */
    public function toFcm(string $token): array
    {
        return [
            'token' => $token,
            'notification' => array_filter(['title' => $this->title, 'body' => $this->body, 'image' => $this->image], fn ($value) => $value !== null),
            'data' => array_map('strval', $this->data),
            'android' => [
                'priority' => $this->urgent ? 'high' : 'normal',
                'notification' => ['channel_id' => $this->channel, 'sound' => 'default'],
            ],
            'apns' => [
                'headers' => ['apns-priority' => $this->urgent ? '10' : '5'],
                'payload' => ['aps' => ['sound' => 'default']],
            ],
        ];
    }
}
