<?php

namespace App\Notifications;

use App\Enums\TicketStatus;
use App\Models\SupportTicket;

/** Support answered a ticket or closed it. */
class SupportTicketReplied extends AppNotification
{
    /** The ticket support just answered, resolved or closed; the user who opened it is notified. */
    public function __construct(private readonly SupportTicket $ticket) {}

    /** "support.<status>", e.g. "support.awaiting_reply" after a reply, or "support.resolved". */
    protected function type(): string
    {
        return 'support.'.$this->ticket->status->value;
    }

    /** "Ticket <number> resolved" when resolved or closed, otherwise "Support replied to <number>". */
    protected function title(object $notifiable): string
    {
        return in_array($this->ticket->status, [TicketStatus::Resolved, TicketStatus::Closed], true)
            ? __('Ticket :number resolved', ['number' => $this->ticket->ticket_number])
            : __('Support replied to :number', ['number' => $this->ticket->ticket_number]);
    }

    /** The ticket subject; the reply itself is read in the app. */
    protected function body(object $notifiable): string
    {
        return $this->ticket->subject;
    }

    /** The ticket id, which the apps use to open that ticket on a tap. */
    protected function payload(): array
    {
        return ['ticket_id' => $this->ticket->id];
    }

    /** Replies and resolutions are emailed too, when the user has an email address and kept emails on. */
    protected function mailable(): bool
    {
        return true;
    }
}
