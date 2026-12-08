<?php

namespace App\Http\Controllers\Api\V1\Common;

use App\Enums\ChatMessageType;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\ChatMessageResource;
use App\Models\Ride;
use App\Services\Chat\ChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** In-ride chat between rider and driver. The apps fetch new messages with `?after_id=` when the ride's Firebase node changes. */
class ChatController extends ApiController
{
    /** ChatService holds the chat rules: who may read or write, and when. */
    public function __construct(private readonly ChatService $chat) {}

    /** Messages on this ride, oldest first; with after_id only newer ones. Only the ride's rider and driver may read them. */
    public function index(Request $request, Ride $ride): JsonResponse
    {
        $afterId = $request->validate(['after_id' => ['nullable', 'integer', 'min:1']])['after_id'] ?? null;

        return $this->success(ChatMessageResource::collection($this->chat->messages($ride, $request->user(), $afterId)));
    }

    /** Sends a text or quick reply and pushes it to the other person; refused when chat is off, before a driver accepts or after the trip. */
    public function store(Request $request, Ride $ride): JsonResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'max:'.(int) setting('chat.max_length')],
            'type' => ['nullable', Rule::enum(ChatMessageType::class)->only([ChatMessageType::Text, ChatMessageType::QuickReply])],
        ]);

        $message = $this->chat->send($ride, $request->user(), $data['message'], $request->enum('type', ChatMessageType::class) ?? ChatMessageType::Text);

        return $this->created(new ChatMessageResource($message));
    }

    /** Marks the messages sent to the signed-in user on this ride as read; only the ride's rider and driver may call it. */
    public function markRead(Request $request, Ride $ride): JsonResponse
    {
        $this->chat->markRead($ride, $request->user());

        return $this->success();
    }
}
