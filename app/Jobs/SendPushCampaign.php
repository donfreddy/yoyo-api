<?php

namespace App\Jobs;

use App\Enums\PushCampaignStatus;
use App\Models\PushCampaign;
use Illuminate\Bus\Batch;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Bus;
use Throwable;

/**
 * Splits a campaign's audience into small batched jobs, so a large audience never outlives a worker timeout.
 * The batch marks the campaign sent when every chunk is done, or failed at the first error.
 */
class SendPushCampaign implements ShouldQueue
{
    use Queueable;

    private const CHUNK_SIZE = 500;

    /** A retry could notify the same users twice. */
    public int $tries = 1;

    /** The campaign, already claimed as "sending" by PushCampaign::startSending(). */
    public function __construct(public readonly PushCampaign $campaign) {}

    /** Queues one batched chunk job per slice of recipient ids, or marks the campaign sent at once when nobody matches. */
    public function handle(): void
    {
        $chunks = [];
        $this->campaign->recipients()->select('users.id')->chunkById(self::CHUNK_SIZE, function ($users) use (&$chunks) {
            $chunks[] = new SendPushCampaignChunk($this->campaign, $users->modelKeys());
        });

        if ($chunks === []) {
            $this->campaign->update(['status' => PushCampaignStatus::Sent, 'sent_at' => now()]);

            return;
        }

        $campaignId = $this->campaign->id;
        Bus::batch($chunks)
            ->name("Push campaign #{$campaignId}")
            ->then(fn () => PushCampaign::whereKey($campaignId)->update(['status' => PushCampaignStatus::Sent, 'sent_at' => now()]))
            ->catch(fn (Batch $batch, Throwable $e) => PushCampaign::whereKey($campaignId)->update(['status' => PushCampaignStatus::Failed]))
            ->dispatch();
    }

    /** Marks the campaign failed when splitting the audience throws; it is not retried, so nobody gets it twice. */
    public function failed(Throwable $exception): void
    {
        $this->campaign->update(['status' => PushCampaignStatus::Failed]);
    }
}
