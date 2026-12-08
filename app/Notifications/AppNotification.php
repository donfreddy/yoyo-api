<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Channels\FcmChannel;
use App\Notifications\Channels\MailChannel;
use App\Services\Notification\PushMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Base for app notifications: stored in the in-app inbox (the `notifications` table, same
 * { type, title, body, data } shape for every kind) and pushed through FCM when the device is known.
 */
abstract class AppNotification extends Notification
{
    use Queueable;

    /** Machine-readable type the apps switch on, e.g. "driver.approved". */
    abstract protected function type(): string;

    abstract protected function title(object $notifiable): string;

    abstract protected function body(object $notifiable): string;

    /** Extra payload (ids for deep links). */
    protected function payload(): array
    {
        return [];
    }

    /** Preference the user can switch off for pushes; null = always sent (safety, account, money). */
    protected function preference(): ?string
    {
        return null;
    }

    /** Transient updates (driver arriving...) are push-only and would only clutter the inbox. */
    protected function storeInInbox(): bool
    {
        return true;
    }

    /** Android channel of the push ("general" here); the ride channels pop up on screen and are queued ahead of bulk pushes. */
    protected function pushChannel(): string
    {
        return PushMessage::CHANNEL_GENERAL;
    }

    /** Also emailed (receipts, account and money decisions) to users with an email who did not switch emails off. */
    protected function mailable(): bool
    {
        return false;
    }

    /** Public URL of a picture shown in the push. */
    protected function image(): ?string
    {
        return null;
    }

    /** Time-critical pushes (ride offers, driver arrival) wake the device immediately. */
    protected function urgent(): bool
    {
        return false;
    }

    /**
     * Channels: the inbox unless the kind is push-only, an FCM push when the user has a device token and allows this kind,
     * and an email for mailable kinds when the user has an email address and has not switched emails off.
     */
    public function via(object $notifiable): array
    {
        $channels = $this->storeInInbox() ? ['database'] : [];

        $preference = $this->preference();
        if ($notifiable instanceof User && $notifiable->fcm_token && ($preference === null || $notifiable->wantsNotification($preference))) {
            $channels[] = FcmChannel::class;
        }

        if ($this->mailable() && $notifiable instanceof User && filled($notifiable->email) && $notifiable->wantsNotification('email')) {
            $channels[] = MailChannel::class;
        }

        return $channels;
    }

    /** The stored inbox entry: { type, title, body, data }, the same shape for every notification kind. */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => $this->type(),
            'title' => $this->title($notifiable),
            'body' => $this->body($notifiable),
            'data' => $this->payload(),
        ];
    }

    /** The email: the title as subject, a greeting by name, the body and a pointer to the app, signed with the branding app name. */
    public function toMail(object $notifiable): MailMessage
    {
        $app = setting('branding.app_name');

        return (new MailMessage)
            ->subject($this->title($notifiable))
            ->greeting(filled($notifiable->name) ? __('Hi :name,', ['name' => $notifiable->name]) : __('Hi,'))
            ->line($this->body($notifiable))
            ->line(__('Open the :app app for the details.', ['app' => $app]))
            ->salutation(__('The :app team', ['app' => $app]));
    }

    /** The provider-neutral push: title, body, the type plus payload as data (nulls dropped), channel, urgency and image. */
    public function toPush(object $notifiable): PushMessage
    {
        return new PushMessage(
            $this->title($notifiable),
            $this->body($notifiable),
            array_filter(['type' => $this->type()] + $this->payload(), fn ($value) => $value !== null),
            $this->pushChannel(),
            $this->urgent(),
            $this->image(),
        );
    }
}
