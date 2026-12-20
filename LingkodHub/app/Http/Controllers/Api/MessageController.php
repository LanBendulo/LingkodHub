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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Chat between a booking's resident and its provider (resident and provider roles).
 * Anyone else gets 404, as if the booking didn't exist. Messages can carry up to Message::MAX_PHOTOS photos
 * (private disk, signed links), which stay viewable after the chat closes.
 * Admins read chats through ChatTranscript (read only, logged).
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
            ? $booking->messages()->with('images')->where('id', '>', $after)->get()
            : $booking->messages()->with('images')->reorder()->orderByDesc('id')->limit(self::FIRST_LOAD)->get()->reverse()->values();

        return response()->json([
            'data' => $messages->map(fn (Message $message) => $this->present($message, $user))->values(),
            'meta' => $this->threadMeta($booking, $user) + ['markedRead' => $markedRead],
        ]);
    }

    public function store(Request $request, Booking $booking): JsonResponse
    {
        $user = $request->user();
        $this->ensureParticipant($booking, $user);

        $max = Message::MAX_PHOTOS;
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:'.Message::MAX_LENGTH],
            'images' => ['nullable', 'array', "max:{$max}"],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'body.max' => 'Messages can be up to '.Message::MAX_LENGTH.' characters.',
            'images.max' => "You can send up to {$max} photos in one message.",
            'images.*.max' => 'Each photo must be 5 MB or smaller.',
            'images.*.image' => 'Photos must be images (JPG, PNG or WebP).',
            'images.*.mimes' => 'Photos must be images (JPG, PNG or WebP).',
        ]);
        $body = trim((string) ($data['body'] ?? ''));
        $images = $request->file('images', []);
        if ($body === '' && $images === []) {
            throw ValidationException::withMessages(['body' => 'Type a message or add a photo.']);
        }

        if ($reason = $booking->messagingClosedReason()) {
            abort(409, $reason);
        }

        $stored = [];
        try {
            $message = DB::transaction(function () use ($booking, $user, $body, $images, &$stored) {
                $message = $booking->messages()->create(['sender_id' => $user->id, 'body' => $body === '' ? null : $body]);
                foreach ($images as $image) {
                    $path = $image->store('message-images', 'local'); // private disk
                    $stored[] = $path;
                    $message->images()->create(['image_path' => $path]);
                }

                return $message->load('images');
            });
        } catch (Throwable $e) {
            Storage::disk('local')->delete($stored);
            throw $e;
        }

        $recipient = $booking->otherParticipant($user);
        if ($recipient) {
            MessageNotification::send($booking, $message, $user, $recipient);
        }

        return response()->json(['data' => $this->present($message, $user)], 201);
    }

    /**
     * The user's conversations (bookings with at least one message), latest message first,
     * with each one's unread count. meta.unreadTotal counts every unread message.
     * ?as=resident|provider picks the side of the account (default: the sign-up role);
     * someone with both sides sees each side's chats separately.
     */
    public function conversations(Request $request): JsonResponse
    {
        $user = $request->user();
        $input = $request->validate([
            'per_page' => ['nullable', 'integer', 'between:1,50'],
            'as' => ['nullable', 'in:resident,provider'],
        ]);
        $perPage = (int) ($input['per_page'] ?? 20);
        $side = $input['as'] ?? $user->role;
        abort_unless($user->hasSide($side), 403, 'This account has no '.$side.' side.');

        $scope = Booking::query()->onSide($user, $side);

        $unread = fn (Builder $q) => $q->where('sender_id', '!=', $user->id)->whereNull('read_at');

        $page = (clone $scope)
            ->whereHas('messages')
            ->with(['latestMessage.images', 'providerService.service', 'providerService.provider.user', 'resident.user'])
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
                        'body' => $latest->preview(),
                        'photos' => $latest->images->count(),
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
            'maxPhotos' => Message::MAX_PHOTOS,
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
            'images' => $message->images->map->toData()->values(),
            'mine' => $mine,
            // For my own messages: has the other person seen it?
            'read' => $mine ? $message->read_at !== null : true,
            'createdAt' => $message->created_at?->toIso8601String(),
        ];
    }
}
