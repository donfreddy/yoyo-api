<?php

namespace App\Listeners\Concerns;

/** Live ride updates share the notifications queue with ride pushes, so a backlog of driver locations never delays them. */
trait OnNotificationsQueue
{
    /** Runs the listener on the configured notifications queue, which the workers take before the default queue. */
    public function viaQueue(): string
    {
        return config('ridex.notifications.queue');
    }
}
