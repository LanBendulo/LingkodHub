<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\Message;
use Illuminate\Http\Request;

/**
 * A booking's chat as admins see it: read only, every message with who sent it and its photos. Each time an admin
 * opens a chat it is recorded in the activity log (residents and providers are told chats may be reviewed).
 * Reading doesn't mark anything as read for the resident or provider.
 */
class ChatTranscript
{
    public const LIMIT = 500;

    public static function forAdmin(Request $request, Booking $booking, string $where): array
    {
        $booking->loadMissing(['resident.user', 'providerService.provider.user']);
        $residentUserId = $booking->resident?->user_id;
        $resident = $booking->resident?->user;
        $messages = $booking->messages()->with('images')->limit(self::LIMIT)->get();

        ActivityLog::record($request, 'chat.viewed', "Read the chat of {$booking->reference()} ({$where}).");

        return [
            'data' => $messages->map(fn (Message $m) => [
                'id' => $m->id,
                'from' => $m->sender_id === $residentUserId ? 'resident' : 'provider',
                'body' => $m->body,
                'images' => $m->images->map->toData()->values(),
                'read' => $m->read_at !== null,
                'createdAt' => $m->created_at?->toIso8601String(),
            ])->values(),
            'meta' => [
                'reference' => $booking->reference(),
                'resident' => $resident ? trim("{$resident->first_name} {$resident->last_name}") : null,
                'provider' => $booking->providerName(),
                'total' => $booking->messages()->count(),
                'closedReason' => $booking->messagingClosedReason(),
            ],
        ];
    }
}
