<?php

namespace App\Console\Commands;

use App\Models\PushCampaign;
use Illuminate\Console\Command;

/** Every minute: queue the push campaigns whose scheduled time has come. */
class SendPushCampaigns extends Command
{
    protected $signature = 'ridex:send-push-campaigns';

    protected $description = 'Queue scheduled push campaigns that are due';

    /** Starts every due campaign; startSending() lets only one caller claim each, so none is queued twice. */
    public function handle(): int
    {
        $queued = PushCampaign::due()->get()->filter(fn (PushCampaign $campaign) => $campaign->startSending())->count();

        $this->info("Queued {$queued} push campaign(s).");

        return self::SUCCESS;
    }
}
