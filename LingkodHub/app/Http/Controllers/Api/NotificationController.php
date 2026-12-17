<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/**
 * The logged-in user's in-app notifications (any role).
 * GET ?filter=unread|all&per_page=..; meta.unreadCount is always the full unread total.
 */
class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'filter' => ['nullable', 'in:all,unread'],
            'per_page' => ['nullable', 'integer', 'between:1,50'],
        ]);
        $user = $request->user();

        $page = $user->notifications()
            ->when(($filters['filter'] ?? 'all') === 'unread', fn ($q) => $q->whereNull('read_at'))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 20)
            ->withQueryString();

        return response()->json([
            'data' => $page->getCollection()->map(fn (DatabaseNotification $n) => $this->present($n))->values(),
            'meta' => [
                'currentPage' => $page->currentPage(),
                'lastPage' => $page->lastPage(),
                'total' => $page->total(),
                'unreadCount' => $user->unreadNotifications()->count(),
            ],
        ]);
    }

    public function read(Request $request, string $id): JsonResponse
    {
        $notification = $request->user()->notifications()->whereKey($id)->first();
        abort_unless($notification, 404, 'Notification not found.');
        $notification->markAsRead();

        return response()->json([
            'data' => $this->present($notification),
            'meta' => ['unreadCount' => $request->user()->unreadNotifications()->count()],
        ]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $marked = $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json([
            'message' => $marked ? 'All notifications marked as read.' : 'You have no unread notifications.',
            'meta' => ['unreadCount' => 0],
        ]);
    }

    private function present(DatabaseNotification $notification): array
    {
        $data = $notification->data;

        return [
            'id' => $notification->id,
            'kind' => $data['kind'] ?? 'general',
            'title' => $data['title'] ?? 'Notification',
            'message' => $data['message'] ?? '',
            'link' => $data['link'] ?? null,
            'icon' => $data['icon'] ?? 'bi-bell',
            'tone' => $data['tone'] ?? 'primary',
            'read' => $notification->read_at !== null,
            'createdAt' => $notification->created_at?->toIso8601String(),
        ];
    }
}
