<?php

namespace App\Jobs;

use App\Models\PushCampaign;
use App\Models\User;
use App\Notifications\CampaignMessage;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/** Delivers a campaign to one slice of its audience (inbox rows now, pushes queued per device). */
class SendPushCampaignChunk implements ShouldQueue
{
    use Batchable, Queueable;

    /** A retry could notify the same users twice. */
    public int $tries = 1;

    /** @param  array<int, int>  $userIds */
    public function __construct(public readonly PushCampaign $campaign, public readonly array $userIds) {}

    /** Notifies these users and adds them to the campaign's recipient count; does nothing once the batch is cancelled. */
    public function handle(): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $users = User::whereKey($this->userIds)->get();
        Notification::send($users, new CampaignMessage($this->campaign));
        $this->campaign->increment('recipients_count', $users->count());
    }
}
