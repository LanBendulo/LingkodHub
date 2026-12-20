<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Models\BookingDispute;
use App\Models\User;
use InvalidArgumentException;

/**
 * A booking changed. Providers hear about new requests and resident cancellations;
 * residents hear about everything the provider does.
 */
class BookingNotification extends AppNotification
{
    // To the provider
    public const REQUESTED = 'requested';

    public const CANCELLED_BY_RESIDENT = 'cancelled-by-resident';

    // To the resident
    public const ACCEPTED = 'accepted';

    public const DECLINED = 'declined';

    public const STARTED = 'started';

    public const COMPLETED = 'completed';

    public const CANCELLED_BY_PROVIDER = 'cancelled-by-provider';

    // From the scheduled job (bookings:sweep)
    public const RESPONSE_REMINDER = 'response-reminder'; // to the provider

    public const EXPIRED = 'expired';                     // to both

    public const REMINDER = 'reminder';                   // to both

    public const OVERDUE = 'overdue';                     // to both

    public const NO_SHOW = 'no-show';                     // to both

    // Confirming the job (and problems with it)
    public const CONFIRMED = 'confirmed';                 // to the provider

    public const DISPUTED = 'disputed';                   // to the provider

    public const DISPUTED_LATE = 'disputed-late';         // to the provider: reported after the job was completed

    public const DISPUTE_ANSWERED = 'dispute-answered';   // to the resident

    public const RESOLVED_LATE = 'resolved-late';         // to both: a report made after completion was closed

    public const AUTO_CONFIRMED = 'auto-confirmed';       // to both

    public const RESOLVED_COMPLETED = 'resolved-completed'; // to both

    public const RESOLVED_CANCELLED = 'resolved-cancelled'; // to both

    public const CANCELLED_BY_ADMIN = 'cancelled-by-admin'; // to both

    // Price changes for extra work agreed on site ($reason holds "₱old → ₱new (why)")
    public const PRICE_PROPOSED = 'price-proposed';       // to the resident

    public const PRICE_WITHDRAWN = 'price-withdrawn';     // to the resident

    public const PRICE_APPROVED = 'price-approved';       // to the provider

    public const PRICE_DECLINED = 'price-declined';       // to the provider

    // Quotes after an inspection ($reason holds "₱1,200.00 for the repair (why)")
    public const QUOTE_SENT = 'quote-sent';               // to the resident

    public const QUOTE_WITHDRAWN = 'quote-withdrawn';     // to the resident

    public const QUOTE_APPROVED = 'quote-approved';       // to the provider

    public const QUOTE_DECLINED = 'quote-declined';       // to the provider

    // New date/time ($reason holds "old → new"); sent with sendTo() to the side that needs to know
    public const RESCHEDULED = 'rescheduled';             // the resident moved a request not yet accepted (to the provider)

    public const RESCHEDULE_REQUESTED = 'reschedule-requested'; // to the side that must answer

    public const RESCHEDULE_ACCEPTED = 'reschedule-accepted';   // to the side that asked

    public const RESCHEDULE_DECLINED = 'reschedule-declined';   // to the side that asked

    public const RESCHEDULE_WITHDRAWN = 'reschedule-withdrawn'; // to the side that was asked

    public const RESCHEDULE_EXPIRED = 'reschedule-expired';     // to the side that asked

    public function __construct(public Booking $booking, public string $event, public ?string $reason = null)
    {
        $this->booking->loadMissing(['providerService.service', 'providerService.provider', 'resident.user']);
    }

    /** Emailed: the steps people must act on or must know about. Not emailed: small updates seen in the app anyway. */
    private const EMAILED = [
        self::REQUESTED, self::RESPONSE_REMINDER, self::ACCEPTED, self::DECLINED, self::EXPIRED, self::REMINDER,
        self::COMPLETED, self::NO_SHOW,
        self::CANCELLED_BY_RESIDENT, self::CANCELLED_BY_PROVIDER, self::CANCELLED_BY_ADMIN,
        self::DISPUTED, self::DISPUTED_LATE, self::DISPUTE_ANSWERED,
        self::RESOLVED_LATE, self::RESOLVED_COMPLETED, self::RESOLVED_CANCELLED,
        self::PRICE_PROPOSED, self::QUOTE_SENT, self::QUOTE_APPROVED, self::QUOTE_DECLINED,
        self::RESCHEDULED, self::RESCHEDULE_REQUESTED, self::RESCHEDULE_ACCEPTED, self::RESCHEDULE_DECLINED,
    ];

    protected function emailed(): bool
    {
        return in_array($this->event, self::EMAILED, true);
    }

    /** Sends the notification for $event to whoever needs it (the provider or the resident). */
    public static function send(Booking $booking, string $event, ?string $reason = null): void
    {
        $notification = new self($booking, $event, $reason);
        $recipient = in_array($event, [
            self::REQUESTED, self::CANCELLED_BY_RESIDENT, self::RESPONSE_REMINDER, self::CONFIRMED, self::DISPUTED, self::DISPUTED_LATE,
            self::PRICE_APPROVED, self::PRICE_DECLINED, self::QUOTE_APPROVED, self::QUOTE_DECLINED,
        ], true)
            ? $booking->providerService->provider->user
            : $booking->resident->user;

        $recipient?->notify($notification);
    }

    /** Sends $event to one side of the booking: 'resident' or 'provider'. */
    public static function sendTo(Booking $booking, string $role, string $event, ?string $reason = null): void
    {
        $booking->loadMissing(['providerService.provider.user', 'resident.user']);
        $recipient = $role === 'provider' ? $booking->providerService->provider->user : $booking->resident->user;
        $recipient?->notify(new self($booking, $event, $reason));
    }

    /** Sends $event to the resident and the provider (each gets their own wording). */
    public static function sendToBoth(Booking $booking, string $event, ?string $reason = null): void
    {
        $notification = new self($booking, $event, $reason);
        $booking->resident->user?->notify($notification);
        $booking->providerService->provider->user?->notify($notification);
    }

    protected function payload(User $notifiable): array
    {
        $booking = $this->booking;
        $toProvider = $notifiable->id === $booking->providerService->provider->user_id;
        $service = $booking->providerService->service->name;
        $business = $booking->providerService->provider->business_name;
        $resident = self::shortName($booking->resident->user);
        $when = self::when($booking);
        $time = date('g:i A', strtotime($booking->booking_time));
        $day = match ($booking->booking_date->format('Y-m-d')) {
            now(Booking::TIMEZONE)->toDateString() => 'today',
            now(Booking::TIMEZONE)->addDay()->toDateString() => 'tomorrow',
            default => 'on '.$booking->booking_date->format('M j'),
        };
        $reason = $this->reason ? " Reason: {$this->reason}" : '';
        $providerLink = "/provider/booking/{$booking->id}";
        $residentLink = "/resident/bookings/{$booking->id}";

        [$title, $message, $link, $icon, $tone] = match ($this->event) {
            self::REQUESTED => ['New booking request',
                "{$resident} requested {$service}".($booking->quantityLabel() ? " for {$booking->quantityLabel()}" : '')." on {$when}.", $providerLink, 'bi-inbox', 'warning'],
            self::CANCELLED_BY_RESIDENT => ['Booking cancelled',
                "{$resident} cancelled {$service} on {$when}.{$reason}", $providerLink, 'bi-x-circle', 'danger'],
            self::ACCEPTED => ['Booking accepted',
                "{$business} accepted your {$service} booking on {$when}.", $residentLink, 'bi-check-circle', 'success'],
            self::DECLINED => ['Booking declined',
                "{$business} declined your {$service} request.{$reason}", $residentLink, 'bi-x-circle', 'danger'],
            self::STARTED => ['Service started',
                "{$business} has started your {$service}.", $residentLink, 'bi-play-circle', 'primary'],
            self::COMPLETED => $booking->quote_based && $booking->loadMissing('priceAdjustments')->isInspectionOnly()
                ? ['Please confirm the inspection', "{$business} finished the inspection for your {$service} without a repair, "
                    .'so you pay the inspection fee only. Confirm it, or report a problem if something is wrong. '
                    .'It will be confirmed automatically on '.$booking->autoConfirmAt()?->tz(Booking::TIMEZONE)->format('M j \a\t g:i A').'.',
                    $residentLink, 'bi-clipboard-check', 'primary']
                : ['Please confirm the job is done',
                "{$business} marked your {$service} as done. Confirm it, or report a problem if something is wrong. "
                    .'It will be confirmed automatically on '.$booking->autoConfirmAt()?->tz(Booking::TIMEZONE)->format('M j \a\t g:i A').'.',
                $residentLink, 'bi-clipboard-check', 'primary'],
            self::CONFIRMED => ['Job confirmed',
                "{$resident} confirmed that {$service} on {$when} is done.", $providerLink, 'bi-check2-all', 'success'],
            self::DISPUTED => ['Problem reported',
                "{$resident} reported a problem with {$service} on {$when}: {$this->reason}. Send your side of the story within "
                    .BookingDispute::ANSWER_HOURS.' hours; LingkodHub will look into it and may contact you.',
                $providerLink, 'bi-flag', 'warning'],
            self::DISPUTED_LATE => ['Problem reported after the job',
                "{$resident} reported a problem with {$service} on {$when}, after it was completed: {$this->reason}. Send your side of "
                    .'the story within '.BookingDispute::ANSWER_HOURS.' hours. LingkodHub may send part of the price back from your earnings.',
                $providerLink, 'bi-flag', 'warning'],
            self::DISPUTE_ANSWERED => ['Provider answered your report',
                "{$business} answered the problem you reported on {$service}. LingkodHub will read both sides before deciding.",
                $residentLink, 'bi-chat-left-text', 'info'],
            self::RESOLVED_LATE => $toProvider
                ? ['Report closed', "LingkodHub reviewed the problem reported on {$service} for {$resident} after the job."
                    .($booking->dispute?->price_reduction ? ' Part of the price was sent back from your earnings.' : ' Nothing changes.').$reason,
                    $providerLink, 'bi-check2-all', $booking->dispute?->price_reduction ? 'warning' : 'success']
                : ['Report closed', "LingkodHub reviewed your report on {$service}."
                    .($booking->dispute?->price_reduction ? ' Part of the price is being sent back to you.' : '').$reason,
                    $residentLink, 'bi-shield-check', 'primary'],
            self::AUTO_CONFIRMED => $toProvider
                ? ['Job confirmed', "{$service} for {$resident} on {$when} was confirmed automatically.", $providerLink, 'bi-check2-all', 'success']
                : ['Service confirmed', "Your {$service} with {$business} was confirmed as done automatically. How did it go? Leave a review.",
                    "{$residentLink}?review=1", 'bi-star', 'success'],
            self::RESOLVED_COMPLETED => $toProvider
                ? ['Report resolved', "LingkodHub reviewed the problem reported on {$service} for {$resident} and counted the job as done.{$reason}", $providerLink, 'bi-check2-all', 'success']
                : ['Report resolved', "LingkodHub reviewed your report on {$service} and counted the job as done.{$reason}", "{$residentLink}?review=1", 'bi-shield-check', 'primary'],
            self::RESOLVED_CANCELLED => $toProvider
                ? ['Report resolved: booking cancelled', "LingkodHub reviewed the problem reported on {$service} for {$resident} and cancelled the booking.{$reason}", $providerLink, 'bi-x-circle', 'danger']
                : ['Report resolved: booking cancelled', "LingkodHub reviewed your report on {$service} and cancelled the booking.{$reason}"
                    .($booking->payment?->status === 'paid' ? ' Your payment will be refunded.' : ''), $residentLink, 'bi-shield-check', 'primary'],
            self::PRICE_PROPOSED => ['New price to approve',
                "{$business} proposed a new price for your {$service}: {$this->reason}. Please approve or decline it.",
                $residentLink, 'bi-tag', 'warning'],
            self::PRICE_WITHDRAWN => ['Price change withdrawn',
                "{$business} withdrew the price change for your {$service}: {$this->reason}.", $residentLink, 'bi-tag', 'secondary'],
            self::PRICE_APPROVED => ['Price change approved',
                "{$resident} approved the new price for {$service}: {$this->reason}.", $providerLink, 'bi-tag', 'success'],
            self::PRICE_DECLINED => ['Price change declined',
                "{$resident} declined the new price for {$service}: {$this->reason}. The price stays the same.", $providerLink, 'bi-tag', 'danger'],
            self::QUOTE_SENT => ['Quote to review',
                "{$business} checked your {$service} and sent a quote: {$this->reason}. The inspection fee is already part of it. "
                    .'Accept it to go ahead with the repair, or decline it and pay the inspection fee only.',
                $residentLink, 'bi-clipboard2-check', 'warning'],
            self::QUOTE_WITHDRAWN => ['Quote withdrawn',
                "{$business} withdrew the quote for your {$service}: {$this->reason}.", $residentLink, 'bi-clipboard2-check', 'secondary'],
            self::QUOTE_APPROVED => ['Quote accepted',
                "{$resident} accepted your quote for {$service}: {$this->reason}. You can go ahead with the repair.",
                $providerLink, 'bi-clipboard2-check', 'success'],
            self::QUOTE_DECLINED => ['Quote declined',
                "{$resident} declined your quote for {$service}: {$this->reason}. Send a new quote, or finish the visit as inspection only.",
                $providerLink, 'bi-clipboard2-x', 'danger'],
            self::RESCHEDULED => ['Request moved',
                "{$resident} moved their {$service} request: {$this->reason}. Please accept or decline it for the new time.",
                $providerLink, 'bi-calendar-event', 'warning'],
            self::RESCHEDULE_REQUESTED => $toProvider
                ? ['New time requested', "{$resident} asked to move {$service}: {$this->reason}. Please accept or decline.", $providerLink, 'bi-calendar-event', 'warning']
                : ['New time requested', "{$business} asked to move your {$service}: {$this->reason}. Please accept or decline.", $residentLink, 'bi-calendar-event', 'warning'],
            self::RESCHEDULE_ACCEPTED => $toProvider
                ? ['New time accepted', "{$resident} accepted the new time for {$service}: {$this->reason}.", $providerLink, 'bi-calendar-check', 'success']
                : ['New time accepted', "{$business} accepted the new time for your {$service}: {$this->reason}.", $residentLink, 'bi-calendar-check', 'success'],
            self::RESCHEDULE_DECLINED => $toProvider
                ? ['New time declined', "{$resident} declined moving {$service} ({$this->reason}). It stays on {$when}.", $providerLink, 'bi-calendar-x', 'danger']
                : ['New time declined', "{$business} declined moving your {$service} ({$this->reason}). It stays on {$when}.", $residentLink, 'bi-calendar-x', 'danger'],
            self::RESCHEDULE_WITHDRAWN => $toProvider
                ? ['Request withdrawn', "{$resident} no longer wants to move {$service} ({$this->reason}).", $providerLink, 'bi-calendar', 'secondary']
                : ['Request withdrawn', "{$business} no longer wants to move your {$service} ({$this->reason}).", $residentLink, 'bi-calendar', 'secondary'],
            self::RESCHEDULE_EXPIRED => ['New time not answered',
                "Your request to move {$service} ({$this->reason}) lapsed because it was not answered in time. It stays on {$when}.",
                $toProvider ? $providerLink : $residentLink, 'bi-hourglass-bottom', 'secondary'],
            self::CANCELLED_BY_ADMIN => ['Booking cancelled by LingkodHub',
                ($toProvider ? "{$service} for {$resident}" : "Your {$service} with {$business}")." on {$when} was cancelled by LingkodHub.{$reason}"
                    .(! $toProvider && $booking->payment?->status === 'paid' ? ' Your payment will be refunded.' : ''),
                $toProvider ? $providerLink : $residentLink, 'bi-x-circle', 'danger'],
            self::CANCELLED_BY_PROVIDER => ['Booking cancelled by provider',
                "{$business} cancelled your {$service} on {$when}.{$reason}", $residentLink, 'bi-x-circle', 'danger'],
            self::RESPONSE_REMINDER => ['Request waiting for your answer',
                "{$resident} is waiting for you to accept or decline {$service} {$day} at {$time}. It expires at that time.",
                $providerLink, 'bi-hourglass-split', 'warning'],
            self::EXPIRED => $toProvider
                ? ['Request expired', "{$resident}'s request for {$service} on {$when} expired because it was not answered in time.",
                    $providerLink, 'bi-hourglass-bottom', 'secondary']
                : ['Request expired', "{$business} did not respond to your {$service} request for {$when}. You can book another provider.",
                    $residentLink, 'bi-hourglass-bottom', 'secondary'],
            self::REMINDER => $toProvider
                ? ['Upcoming job', "Reminder: {$service} for {$resident} {$day} at {$time}.", $providerLink, 'bi-alarm', 'primary']
                : ['Upcoming service', "Reminder: {$business} is coming for your {$service} {$day} at {$time}.", $residentLink, 'bi-alarm', 'primary'],
            self::OVERDUE => $toProvider
                ? ['Job not started yet', "{$service} for {$resident} was due at {$time}. Tap Start when you begin, or cancel if you can't make it. It will be marked as a no-show after a day.",
                    $providerLink, 'bi-exclamation-triangle', 'warning']
                : ['Service not started yet', "{$business} has not started your {$service} that was due at {$time}. Message them, or cancel the booking if they did not come.",
                    $residentLink, 'bi-exclamation-triangle', 'warning'],
            self::NO_SHOW => $toProvider
                ? ['Job marked as no-show', "{$service} for {$resident} on {$when} was never started, so it was closed.", $providerLink, 'bi-calendar-x', 'danger']
                : ['Booking closed', "Your {$service} with {$business} on {$when} was never started, so it was closed.".($booking->payment?->status === 'paid' ? ' Your payment will be refunded.' : ''),
                    $residentLink, 'bi-calendar-x', 'danger'],
            default => throw new InvalidArgumentException("Unknown booking event {$this->event}."),
        };

        return [
            'kind' => "booking.{$this->event}",
            'title' => $title,
            'message' => $message,
            'link' => $link,
            'icon' => $icon,
            'tone' => $tone,
            'bookingId' => $booking->id,
        ];
    }
}
