<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Message;
use App\Models\User;
use App\Notifications\MessageNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Chat between a booking's resident and its provider (resident and provider roles).
 * Anyone else gets 404, as if the booking didn't exist.
 */
class MessageController extends Controller
{
    private const FIRST_LOAD = 100;

    /**
     * Messages oldest first. ?after=<id> returns only newer ones (for polling).
     * Opening the chat marks the other person's messages (and their notifications) as read.
     */
    public function index(Request $request, Booking $booking): JsonResponse
    {
        $user = $request->user();
        $this->ensureParticipant($booking, $user);
        $after = (int) ($request->validate(['after' => ['nullable', 'integer', 'min:0']])['after'] ?? 0);

        $markedRead = $booking->messages()
            ->where('sender_id', '!=', $user->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
        if ($markedRead) {
            MessageNotification::markReadFor($user, $booking->id);
        }

        $messages = $after
            ? $booking->messages()->where('id', '>', $after)->get()
            : $booking->messages()->reorder()->orderByDesc('id')->limit(self::FIRST_LOAD)->get()->reverse()->values();

        return response()->json([
            'data' => $messages->map(fn (Message $message) => $this->present($message, $user))->values(),
            'meta' => $this->threadMeta($booking, $user) + ['markedRead' => $markedRead],
        ]);
    }

    public function store(Request $request, Booking $booking): JsonResponse
    {
        $user = $request->user();
        $this->ensureParticipant($booking, $user);

        $body = trim((string) $request->validate([
            'body' => ['required', 'string', 'max:'.Message::MAX_LENGTH],
        ], [
            'body.required' => 'Type a message first.',
            'body.max' => 'Messages can be up to '.Message::MAX_LENGTH.' characters.',
        ])['body']);
        abort_if($body === '', 422, 'Type a message first.');

        if ($reason = $booking->messagingClosedReason()) {
            abort(409, $reason);
        }

        $message = $booking->messages()->create(['sender_id' => $user->id, 'body' => $body]);

        $recipient = $booking->otherParticipant($user);
        if ($recipient) {
            MessageNotification::send($booking, $message, $user, $recipient);
        }

        return response()->json(['data' => $this->present($message, $user)], 201);
    }

    /**
     * The user's conversations (bookings with at least one message), latest message first,
     * with each one's unread count. meta.unreadTotal counts every unread message.
     */
    public function conversations(Request $request): JsonResponse
    {
        $user = $request->user();
        $perPage = (int) ($request->validate(['per_page' => ['nullable', 'integer', 'between:1,50']])['per_page'] ?? 20);

        $scope = $user->role === 'provider'
            ? Booking::query()->forProvider($user->providerProfile?->id ?? 0)
            : Booking::query()->where('resident_id', $user->residentProfile?->id ?? 0);

        $unread = fn (Builder $q) => $q->where('sender_id', '!=', $user->id)->whereNull('read_at');

        $page = (clone $scope)
            ->whereHas('messages')
            ->with(['latestMessage', 'providerService.service', 'providerService.provider.user', 'resident.user'])
            ->withCount(['messages as unread_count' => $unread])
            ->addSelect(['last_message_id' => Message::select('id')->whereColumn('booking_id', 'bookings.id')->latest('id')->limit(1)])
            ->orderByDesc('last_message_id')
            ->paginate($perPage);

        $unreadTotal = Message::query()
            ->whereIn('booking_id', (clone $scope)->select('bookings.id'))
            ->where($unread)
            ->count();

        return response()->json([
            'data' => $page->getCollection()->map(function (Booking $booking) use ($user) {
                $latest = $booking->latestMessage;

                return [
                    'bookingId' => $booking->id,
                    'reference' => $booking->reference(),
                    'status' => $booking->status,
                    'service' => $booking->providerService->service->name,
                    'date' => $booking->booking_date->format('Y-m-d'),
                    'otherParty' => $this->otherParty($booking, $user),
                    'unreadCount' => (int) $booking->unread_count,
                    'lastMessage' => $latest ? [
                        'body' => Str::limit($latest->body, 120),
                        'mine' => $latest->sender_id === $user->id,
                        'createdAt' => $latest->created_at?->toIso8601String(),
                    ] : null,
                ];
            })->values(),
            'meta' => [
                'currentPage' => $page->currentPage(),
                'lastPage' => $page->lastPage(),
                'total' => $page->total(),
                'unreadTotal' => $unreadTotal,
            ],
        ]);
    }

    private function ensureParticipant(Booking $booking, User $user): void
    {
        $booking->loadMissing(['providerService.provider.user', 'providerService.service', 'resident.user']);
        abort_unless($booking->participantRole($user), 404);
    }

    private function threadMeta(Booking $booking, User $user): array
    {
        $closedReason = $booking->messagingClosedReason();

        return [
            'canSend' => $closedReason === null,
            'closedReason' => $closedReason,
            'maxLength' => Message::MAX_LENGTH,
            'otherParty' => $this->otherParty($booking, $user),
        ];
    }

    /** The other person, named the way the booking pages name them (full name once the provider accepts). */
    private function otherParty(Booking $booking, User $user): array
    {
        if ($booking->participantRole($user) === 'resident') {
            $provider = $booking->providerService->provider;

            return ['role' => 'provider', 'name' => $provider->business_name];
        }

        $resident = $booking->resident->user;
        $name = $booking->contactVisible()
            ? trim("{$resident->first_name} {$resident->last_name}")
            : trim($resident->first_name.' '.mb_substr($resident->last_name, 0, 1).'.');

        return ['role' => 'resident', 'name' => $name];
    }

    private function present(Message $message, User $viewer): array
    {
        $mine = $message->sender_id === $viewer->id;

        return [
            'id' => $message->id,
            'body' => $message->body,
            'mine' => $mine,
            // For my own messages: has the other person seen it?
            'read' => $mine ? $message->read_at !== null : true,
            'createdAt' => $message->created_at?->toIso8601String(),
        ];
    }
}
