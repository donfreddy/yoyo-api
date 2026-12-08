<?php

namespace App\Services\Support;

use App\Enums\TicketCategory;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Exceptions\ApiException;
use App\Models\ActivityLog;
use App\Models\Admin;
use App\Models\Ride;
use App\Models\SupportTicket;
use App\Models\SupportTicketReply;
use App\Models\User;
use App\Notifications\SupportTicketReplied;
use Illuminate\Support\Facades\DB;

/**
 * Help requests from riders and drivers (incl. fare disputes and safety reports). A user reply puts the
 * ticket back in the support queue; a support reply waits for the user. Closed tickets take no replies.
 */
class SupportTicketService
{
    private const FINISHED = [TicketStatus::Resolved, TicketStatus::Closed];

    /** @param  array{category: string, subject: string, description: string, disputed_amount?: ?float}  $data */
    public function open(User $user, array $data, ?Ride $ride = null): SupportTicket
    {
        $category = TicketCategory::from($data['category']);

        return $user->supportTickets()->create([
            'ride_id' => $ride?->id,
            'category' => $category,
            'priority' => $category->defaultPriority(),
            'status' => TicketStatus::Open,
            'subject' => $data['subject'],
            'description' => $data['description'],
            'disputed_amount' => $category === TicketCategory::FareDispute ? ($data['disputed_amount'] ?? null) : null,
        ]);
    }

    /**
     * Adds a reply. A support reply notifies the user, waits for their answer and claims an unassigned ticket; a user reply reopens it.
     * Throws a 409 ApiException when the ticket is closed.
     */
    public function reply(SupportTicket $ticket, User|Admin $sender, string $message): SupportTicketReply
    {
        if ($ticket->status->isClosed()) {
            throw new ApiException(__('This ticket is closed. Please open a new one.'), 409, 'ticket_closed');
        }

        $byAdmin = $sender instanceof Admin;

        $reply = DB::transaction(function () use ($ticket, $sender, $message, $byAdmin) {
            $reply = $ticket->replies()->create(['sender_type' => $sender->getMorphClass(), 'sender_id' => $sender->id, 'message' => $message]);
            $ticket->update([
                'status' => $byAdmin ? TicketStatus::AwaitingReply : TicketStatus::Open,
                'assigned_to' => $byAdmin ? ($ticket->assigned_to ?? $sender->id) : $ticket->assigned_to,
                'resolved_at' => null,
            ]);

            return $reply;
        });

        if ($byAdmin) {
            ActivityLog::record('ticket_replied', "Replied to ticket {$ticket->ticket_number}", $ticket, [], $sender);
            $ticket->user?->notify(new SupportTicketReplied($ticket));
        }

        return $reply;
    }

    /** Priority and owner (support_tickets.assign). */
    public function assign(SupportTicket $ticket, Admin $admin, TicketPriority $priority, ?int $assigneeId): SupportTicket
    {
        $ticket->update(['priority' => $priority, 'assigned_to' => $assigneeId]);
        ActivityLog::record('ticket_assigned', "Assigned ticket {$ticket->ticket_number}", $ticket, ['priority' => $priority->value, 'assigned_to' => $assigneeId], $admin);

        return $ticket;
    }

    /** Workflow status (support_tickets.close). The user is told when the ticket becomes resolved or closed. */
    public function changeStatus(SupportTicket $ticket, Admin $admin, TicketStatus $status): SupportTicket
    {
        $wasFinished = in_array($ticket->status, self::FINISHED, true);
        $finished = in_array($status, self::FINISHED, true);

        $ticket->update(['status' => $status, 'resolved_at' => $finished ? ($ticket->resolved_at ?? now()) : null]);
        ActivityLog::record('ticket_status_changed', "Set ticket {$ticket->ticket_number} to {$status->value}", $ticket, [], $admin);

        if ($finished && ! $wasFinished) {
            $ticket->user?->notify(new SupportTicketReplied($ticket));
        }

        return $ticket;
    }
}
