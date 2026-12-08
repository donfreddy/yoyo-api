<?php

namespace App\Http\Controllers\Api\V1\Common;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\StoreSupportTicketRequest;
use App\Http\Resources\SupportTicketResource;
use App\Models\SupportTicket;
use App\Services\Support\SupportTicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Help & support (riders and drivers): tickets, fare disputes and safety reports, with a reply thread. */
class SupportTicketController extends ApiController
{
    private const DETAIL_RELATIONS = ['ride', 'replies'];

    /** SupportTicketService opens tickets and keeps their status in step with who replied last. */
    public function __construct(private readonly SupportTicketService $tickets) {}

    /** The user's tickets, most recently updated first and paginated, each with its ride. */
    public function index(Request $request): JsonResponse
    {
        $tickets = $request->user()->supportTickets()->with('ride')->latest('updated_at')->paginate((int) setting('support.per_page'));

        return $this->success(SupportTicketResource::collection($tickets));
    }

    /** Opens a ticket at its category's default priority; a fare dispute must name one of the user's own rides. */
    public function store(StoreSupportTicketRequest $request): JsonResponse
    {
        $ticket = $this->tickets->open($request->user(), $request->validated(), $this->involvedRide($request->validated('ride_uuid')));

        return $this->created(new SupportTicketResource($ticket->load(self::DETAIL_RELATIONS)), __('Thanks, we have received your request. Our team will reply here.'));
    }

    /** One of the user's own tickets with its ride and replies; 404 for anyone else's. */
    public function show(Request $request, SupportTicket $supportTicket): JsonResponse
    {
        $this->abortUnlessOwner($supportTicket, 'user_id', $request->user()->id);

        return $this->success(new SupportTicketResource($supportTicket->load(self::DETAIL_RELATIONS)));
    }

    /** Adds the user's reply to their own ticket (404 otherwise) and puts it back in the support queue; closed tickets are refused. */
    public function reply(Request $request, SupportTicket $supportTicket): JsonResponse
    {
        $this->abortUnlessOwner($supportTicket, 'user_id', $request->user()->id);
        $message = $request->validate(['message' => ['required', 'string', 'max:'.(int) setting('support.message_max_length')]])['message'];

        $this->tickets->reply($supportTicket, $request->user(), $message);

        return $this->success(new SupportTicketResource($supportTicket->load(self::DETAIL_RELATIONS)), __('Reply sent.'));
    }
}
