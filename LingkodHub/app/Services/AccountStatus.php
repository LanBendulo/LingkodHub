<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Admins suspending, reactivating, archiving and restoring resident and provider accounts.
 *
 * Suspending or archiving signs the person out everywhere and cancels their requests and accepted jobs that haven't
 * started (the other side is notified; paid e-wallet bookings become refund-due). Jobs already under way stay open:
 * an admin finishes or cancels them from Booking Monitoring. A suspended provider disappears from search at once,
 * because only providers whose account is active are listed.
 */
class AccountStatus
{
    /** Bookings closed when an account is suspended or archived. */
    public const CANCELLABLE = [Booking::STATUS_PENDING, ...Booking::UPCOMING_STATUSES];

    /** Bookings that are under way and need an admin to finish or cancel them. */
    public const UNDER_WAY = [Booking::STATUS_IN_PROGRESS, Booking::STATUS_FOR_CONFIRMATION, Booking::STATUS_DISPUTED];

    public function __construct(private BookingCompletion $completion) {}

    /** All bookings the user is part of, as resident or as provider (an account can be both). */
    public static function bookingsOf(User $user): Builder
    {
        if ($user->role === 'admin') {
            return Booking::query()->whereRaw('1 = 0');
        }

        return Booking::query()->where(fn (Builder $q) => $q
            ->where(fn (Builder $q) => $q->onSide($user, 'resident'))
            ->orWhere(fn (Builder $q) => $q->onSide($user, 'provider')));
    }

    /** @return array{cancelled: int, underWay: int} */
    public function suspend(User $user, User $admin, string $reason): array
    {
        $this->guard($user, $admin);
        abort_if($user->trashed(), 409, 'This account is archived. Restore it first.');
        abort_if($user->status === 'suspended', 409, 'This account is already suspended.');

        $this->setStatus($user, $admin, 'suspended', $reason);

        return $this->closeBookings($user, $admin);
    }

    public function reactivate(User $user, User $admin): void
    {
        $this->guard($user, $admin);
        abort_if($user->trashed(), 409, 'This account is archived. Restore it first.');
        abort_if($user->status === 'active', 409, 'This account is already active.');

        $this->setStatus($user, $admin, 'active', null);
    }

    /**
     * Archives (soft-deletes) the account: it can't log in and its email stays taken. Not allowed while one of their
     * jobs is under way, since nobody could then finish it from their side.
     *
     * @return array{cancelled: int, underWay: int}
     */
    public function archive(User $user, User $admin, string $reason): array
    {
        $this->guard($user, $admin);
        abort_if($user->trashed(), 409, 'This account is already archived.');
        $underWay = self::bookingsOf($user)->whereIn('status', self::UNDER_WAY)->count();
        abort_if($underWay > 0, 409, $underWay === 1
            ? 'One of their jobs is still under way. Finish or cancel it in Booking Monitoring first.'
            : "{$underWay} of their jobs are still under way. Finish or cancel them in Booking Monitoring first.");

        // Stays "inactive" if it is ever restored, so restoring alone never lets anyone log in.
        $this->setStatus($user, $admin, 'inactive', $reason);
        $result = $this->closeBookings($user, $admin);
        $user->delete();

        return $result;
    }

    /** Brings an archived account back as inactive: an admin still has to reactivate it before it can log in. */
    public function restore(User $user, User $admin): void
    {
        $this->guard($user, $admin);
        abort_unless($user->trashed(), 409, 'This account is not archived.');

        $user->restore();
        $this->setStatus($user, $admin, 'inactive', 'Restored from the archive. Reactivate it to let them log in again.');
    }

    private function guard(User $user, User $admin): void
    {
        abort_if($user->is($admin), 403, "You can't change your own account here.");
        abort_if($user->role === 'admin', 403, "Admin accounts can't be suspended or archived here.");
    }

    private function setStatus(User $user, User $admin, string $status, ?string $reason): void
    {
        DB::transaction(function () use ($user, $admin, $status, $reason) {
            $user->forceFill([
                'status' => $status,
                'status_reason' => $reason,
                'status_changed_at' => now(),
                'status_changed_by' => $admin->id,
            ])->save();

            if ($status !== 'active') {
                $user->tokens()->delete(); // signed out on every device
            }
        });
    }

    /** @return array{cancelled: int, underWay: int} */
    private function closeBookings(User $user, User $admin): array
    {
        // The other party sees a plain reason; the admin's own reason stays on the account.
        // Suspending an account closes the bookings of both its sides.
        $cancelled = 0;
        foreach (self::bookingsOf($user)->whereIn('status', self::CANCELLABLE)->get() as $booking) {
            $reason = $booking->participantRole($user) === 'provider'
                ? 'The provider is no longer available on LingkodHub.'
                : "The resident's account is no longer active on LingkodHub.";
            // Only while it still hasn't started (it may have moved on since the list was read).
            try {
                $this->completion->adminCancel($booking, $admin, $reason, self::CANCELLABLE);
                $cancelled++;
            } catch (HttpException $e) {
                if ($e->getStatusCode() !== 409) {
                    throw $e;
                }
            }
        }

        return ['cancelled' => $cancelled, 'underWay' => self::bookingsOf($user)->whereIn('status', self::UNDER_WAY)->count()];
    }
}
