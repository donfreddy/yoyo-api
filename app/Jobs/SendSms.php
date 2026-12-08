<?php

namespace App\Jobs;

use App\Services\Sms\SmsService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Queued so an SOS or a trip start never waits on the SMS provider. */
class SendSms implements ShouldQueue
{
    use Queueable;

    /** Full international number and text; queued only once the surrounding transaction commits. */
    public function __construct(public readonly string $phone, public readonly string $message)
    {
        $this->afterCommit();
    }

    /** Sends the text through SmsService, which logs a failure instead of throwing, so the job is not retried. */
    public function handle(SmsService $sms): void
    {
        $sms->send($this->phone, $this->message);
    }
}
