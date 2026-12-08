<?php

namespace App\Http\Controllers\Admin;

use App\Enums\TicketCategory;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\SupportTicket;
use App\Services\Support\SupportTicketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Help desk: ticket queue (urgent first), conversation thread, assignment and status. */
class SupportTicketController extends Controller
{
    private const TAB_NEEDS_SUPPORT = 'needs_support';

    private const TAB_ALL = 'all';

    /** The ticket service moves tickets between the support queue and "awaiting user" and notifies the user. */
    public function __construct(private readonly SupportTicketService $tickets) {}

    /**
     * Tickets most urgent first, then most recently active; opens on those waiting for support.
     * Filters by status tab, category, priority and "assigned to me"; searches number, subject, user name or phone.
     */
    public function index(Request $request): View
    {
        $tab = $request->string('status', self::TAB_NEEDS_SUPPORT)->toString();
        $tickets = SupportTicket::query()
            ->with(['user:id,name,country_code,phone,user_type', 'user.driver:id,user_id', 'assignee:id,name'])
            ->when($tab === self::TAB_NEEDS_SUPPORT, fn ($q) => $q->needsSupport())
            ->when(! in_array($tab, [self::TAB_NEEDS_SUPPORT, self::TAB_ALL], true), fn ($q) => $q->where('status', $tab))
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->string('category')))
            ->when($request->filled('priority'), fn ($q) => $q->where('priority', $request->string('priority')))
            ->when($request->boolean('mine'), fn ($q) => $q->where('assigned_to', $request->user('admin')->id))
            ->when($request->filled('search'), function ($query) use ($request) {
                $term = '%'.trim($request->string('search')).'%';
                $query->where(fn ($q) => $q->where('ticket_number', 'like', $term)->orWhere('subject', 'like', $term)
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $term)->orWhere('phone', 'like', $term)));
            })
            ->mostUrgentFirst()
            ->latest('updated_at')
            ->paginate((int) setting('admin.per_page'))
            ->withQueryString();

        return view('admin.tickets.index', [
            'tickets' => $tickets,
            'tab' => $tab,
            'tabs' => [self::TAB_NEEDS_SUPPORT => __('Needs support'), TicketStatus::AwaitingReply->value => __('Awaiting user'),
                TicketStatus::Resolved->value => __('Resolved'), TicketStatus::Closed->value => __('Closed'), self::TAB_ALL => __('All')],
            'categories' => TicketCategory::options(),
            'priorities' => TicketPriority::options(),
        ]);
    }

    /** One ticket with its user, linked ride and whole conversation, plus the active admins it can be assigned to. */
    public function show(SupportTicket $ticket): View
    {
        $ticket->load(['user.driver:id,user_id', 'ride:id,uuid,booking_number,status,total_fare,created_at', 'assignee:id,name', 'replies.sender']);

        return view('admin.tickets.show', [
            'ticket' => $ticket,
            'statuses' => TicketStatus::options(),
            'priorities' => TicketPriority::options(),
            'admins' => Admin::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    /**
     * Sends the reply and notifies the user; the ticket then waits on the user and goes to this admin if unassigned.
     * Refuses closed tickets.
     */
    public function reply(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $message = $request->validate(['message' => ['required', 'string', 'max:'.(int) setting('support.message_max_length')]])['message'];
        $this->tickets->reply($ticket, $request->user('admin'), $message);

        return back()->with('success', __('Reply sent. The user has been notified.'));
    }

    /** Sets the priority and the owner (an active admin, or nobody) and logs the change. */
    public function assign(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'priority' => ['required', Rule::enum(TicketPriority::class)],
            'assigned_to' => ['nullable', Rule::exists('admins', 'id')->where('is_active', true)],
        ]);
        $this->tickets->assign($ticket, $request->user('admin'), TicketPriority::from($data['priority']), isset($data['assigned_to']) ? (int) $data['assigned_to'] : null);

        return back()->with('success', __('Ticket updated.'));
    }

    /** Moves the ticket to any status and logs it; the user is notified when it becomes resolved or closed. */
    public function updateStatus(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $status = $request->validate(['status' => ['required', Rule::enum(TicketStatus::class)]])['status'];
        $this->tickets->changeStatus($ticket, $request->user('admin'), TicketStatus::from($status));

        return back()->with('success', __('Ticket status updated.'));
    }
}
