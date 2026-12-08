<?php

namespace App\Http\Controllers\Api\V1\Common;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\NotificationResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** In-app notification inbox (pushes are sent separately through FCM). */
class NotificationController extends ApiController
{
    /** The user's notifications, newest first and paginated, with the unread count in meta. */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $notifications = $user->notifications()->latest()->paginate((int) setting('notifications.per_page'));

        return $this->success(NotificationResource::collection($notifications), meta: ['unread_count' => $user->unreadNotifications()->count()]);
    }

    /** For the app's badge. */
    public function unreadCount(Request $request): JsonResponse
    {
        return $this->success(['unread_count' => $request->user()->unreadNotifications()->count()]);
    }

    /** Marks one of the user's own notifications as read and returns the new unread count; 404 for any other id. */
    public function markRead(Request $request, string $id): JsonResponse
    {
        $request->user()->notifications()->findOrFail($id)->markAsRead();

        return $this->success(['unread_count' => $request->user()->unreadNotifications()->count()]);
    }

    /** Marks every unread notification as read; the unread count comes back as 0. */
    public function markAllRead(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return $this->success(['unread_count' => 0]);
    }
}
