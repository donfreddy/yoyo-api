<?php

namespace App\Events;

use App\Models\ChatMessage;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** A rider or driver sent an in-ride chat message; the recipient is pushed and listening apps refresh. */
class ChatMessageSent implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    /** The message just saved; listeners run only after the surrounding transaction commits. */
    public function __construct(public readonly ChatMessage $message) {}
}
