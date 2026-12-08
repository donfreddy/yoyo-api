<?php

namespace App\Notifications;

use App\Models\PushCampaign;

/** An admin push campaign (Admin → Push Notifications): inbox entry plus push for users who allow promotions. */
class CampaignMessage extends AppNotification
{
    /** The campaign being delivered; SendPushCampaignChunk sends it to one slice of the audience at a time. */
    public function __construct(private readonly PushCampaign $campaign) {}

    /** "campaign.message" for every campaign; the campaign id in the payload tells them apart. */
    protected function type(): string
    {
        return 'campaign.message';
    }

    /** The campaign title exactly as the admin wrote it (not translated per user). */
    protected function title(object $notifiable): string
    {
        return $this->campaign->title;
    }

    /** The campaign message as the admin wrote it, the same text for every recipient. */
    protected function body(object $notifiable): string
    {
        return $this->campaign->body;
    }

    /** The campaign id and its image URL (null when the campaign has no picture). */
    protected function payload(): array
    {
        return ['campaign_id' => $this->campaign->id, 'image_url' => $this->campaign->image_url];
    }

    /** The campaign picture shown in the push; Android shows it, iOS needs a notification service extension. */
    protected function image(): ?string
    {
        return $this->campaign->image_url;
    }

    /** Pushed only to users who kept "promotions" on; everyone in the audience still gets the inbox entry. */
    protected function preference(): ?string
    {
        return 'promotions';
    }
}
