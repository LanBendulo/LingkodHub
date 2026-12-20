<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Message;
use App\Models\User;
use Illuminate\Contracts\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/**
 * The logged-in user's in-app notifications (any role).
 * GET ?filter=unread|all&per_page=..; meta.unreadCount is always the full unread total.
 *
 * An account with both a resident and a provider side passes ?side=resident|provider:
 * each side then sees only its own notifications (a notification belongs to the side its
 * link opens; ones without a side, like account notices, show on both), and
 * meta.unreadBySide tells the side switch whether the other side has anything new.
 */
class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'filter' => ['nullable', 'in:all,unread'],
            'per_page' => ['nullable', 'integer', 'between:1,50'],
            'side' => ['nullable', 'in:resident,provider'],
        ]);
        $user = $request->user();
        $side = $this->side($request);

        $page = $user->notifications()
            ->where(fn ($q) => $this->onSide($q, $side))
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
                'unreadCount' => $this->unreadCount($user, $side),
                'unreadBySide' => $user->hasBothSides() ? $this->unreadBySide($user) : null,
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
            'meta' => ['unreadCount' => $this->unreadCount($request->user(), $this->side($request))],
        ]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $side = $this->side($request);
        $marked = $request->user()->unreadNotifications()->where(fn ($q) => $this->onSide($q, $side))->update(['read_at' => now()]);

        return response()->json([
            'message' => $marked ? 'All notifications marked as read.' : 'You have no unread notifications.',
            'meta' => ['unreadCount' => 0],
        ]);
    }

    /** The side asked for, or null when there is nothing to split (one side, or an admin). */
    private function side(Request $request): ?string
    {
        $side = $request->validate(['side' => ['nullable', 'in:resident,provider']])['side'] ?? null;

        return $side && $request->user()->hasBothSides() ? $side : null;
    }

    /** Leave out what belongs to the other side: notifications whose link opens its pages. */
    private function onSide(QueryBuilder $query, ?string $side): void
    {
        if ($side === null) {
            return;
        }
        $other = $side === 'provider' ? '/resident' : '/provider';
        $query->whereNull('data->link')->orWhere('data->link', 'not like', $other.'%');
    }

    private function unreadCount(User $user, ?string $side): int
    {
        return $user->unreadNotifications()->where(fn ($q) => $this->onSide($q, $side))->count();
    }

    /**
     * Unread notifications plus unread chat messages for each side, so the side switch can
     * show a dot when the side you are not on has something new.
     *
     * @return array{resident: int, provider: int}
     */
    public function unreadBySide(User $user): array
    {
        $counts = [];
        foreach (['resident', 'provider'] as $side) {
            $messages = Message::query()
                ->whereIn('booking_id', Booking::query()->onSide($user, $side)->select('bookings.id'))
                ->where('sender_id', '!=', $user->id)
                ->whereNull('read_at')
                ->count();
            $counts[$side] = $this->unreadCount($user, $side) + $messages;
        }

        return $counts;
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
