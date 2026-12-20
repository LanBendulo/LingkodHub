<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Api\Concerns\ListsBookings;
use App\Http\Controllers\Controller;
use App\Http\Resources\BookingResource;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\User;
use App\Services\AccountStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** User Management: every account, with suspend / reactivate / archive / restore for residents and providers. */
class UserController extends Controller
{
    use ListsBookings;

    private const STATUSES = ['active', 'suspended', 'inactive', 'archived'];

    /** ?role=resident|provider|admin, ?status=active|suspended|inactive|archived, ?q=name, email or business, ?page= */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'role' => ['nullable', Rule::in(['resident', 'provider', 'admin'])],
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'between:1,50'],
        ]);

        $search = function (Builder $q) use ($filters) {
            if (! empty($filters['q'])) {
                $like = '%'.mb_strtolower(trim($filters['q'])).'%';
                $q->where(fn (Builder $w) => $w
                    ->whereRaw("lower(first_name || ' ' || last_name) like ?", [$like])
                    ->orWhereRaw('lower(email) like ?', [$like])
                    ->orWhereHas('providerProfile', fn ($p) => $p->whereRaw('lower(business_name) like ?', [$like])));
            }
        };

        $status = $filters['status'] ?? null;
        $page = User::query()
            ->when($status === 'archived', fn ($q) => $q->onlyTrashed())
            ->when($status && $status !== 'archived', fn ($q) => $q->where('status', $status))
            ->when($filters['role'] ?? null, fn ($q, $role) => self::withSide($q, $role))
            ->tap($search)
            ->with(['residentProfile.barangay', 'providerProfile.barangay'])
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 20)
            ->withQueryString();

        // Counts for the tabs follow the role and search, not the status.
        $scope = fn () => User::query()->when($filters['role'] ?? null, fn ($q, $role) => self::withSide($q, $role))->tap($search);
        $byStatus = $scope()->toBase()->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status');

        return response()->json([
            'data' => $this->summaries($page->getCollection()),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
                'counts' => [
                    'all' => (int) $byStatus->sum(),
                    'active' => (int) ($byStatus['active'] ?? 0),
                    'suspended' => (int) ($byStatus['suspended'] ?? 0),
                    'inactive' => (int) ($byStatus['inactive'] ?? 0),
                    'archived' => $scope()->onlyTrashed()->count(),
                ],
                // An account with both sides counts once under each.
                'roles' => collect(['resident', 'provider', 'admin'])
                    ->mapWithKeys(fn (string $side) => [$side => self::withSide(User::query(), $side)->count()])
                    ->filter(),
            ],
        ]);
    }

    /** Accounts that have this side: residents and providers by their profile, admins by role. */
    private static function withSide(Builder $query, string $side): Builder
    {
        return match ($side) {
            'admin' => $query->where('role', 'admin'),
            'provider' => $query->where('role', '!=', 'admin')->whereHas('providerProfile'),
            default => $query->where('role', '!=', 'admin')->whereHas('residentProfile'),
        };
    }

    /** One account: the list row plus address, who changed its status, what suspending would affect, recent bookings. */
    public function show(User $user): JsonResponse
    {
        return response()->json(['data' => $this->detail($user)]);
    }

    private function detail(User $user): array
    {
        $user->load(['residentProfile.barangay', 'providerProfile.barangay', 'statusChangedBy']);
        $bookings = AccountStatus::bookingsOf($user);

        return [
            ...$this->summaries(collect([$user]))[0],
            'statusChangedBy' => $user->statusChangedBy ? trim("{$user->statusChangedBy->first_name} {$user->statusChangedBy->last_name}") : null,
            'address' => $this->address($user),
            'affected' => [
                'cancellable' => (clone $bookings)->whereIn('status', AccountStatus::CANCELLABLE)->count(),
                'underWay' => (clone $bookings)->whereIn('status', AccountStatus::UNDER_WAY)->count(),
            ],
            'recentBookings' => BookingResource::collection(
                (clone $bookings)->with(self::LIST_RELATIONS)->orderByDesc('booking_date')->orderByDesc('id')->limit(5)->get()
            )->resolve(),
        ];
    }

    public function suspend(Request $request, User $user, AccountStatus $accounts): JsonResponse
    {
        $result = $accounts->suspend($user, $request->user(), $reason = $this->reason($request));
        $this->log($request, $user, 'suspended', $reason);

        return $this->changed($user, 'Account suspended. They were signed out.', $result);
    }

    public function reactivate(Request $request, User $user, AccountStatus $accounts): JsonResponse
    {
        $accounts->reactivate($user, $request->user());
        $this->log($request, $user, 'reactivated');

        return $this->changed($user, $user->hasSide('provider')
            ? 'Account reactivated. The provider can log in and appears in search again.'
            : 'Account reactivated. They can log in again.');
    }

    public function archive(Request $request, User $user, AccountStatus $accounts): JsonResponse
    {
        $result = $accounts->archive($user, $request->user(), $reason = $this->reason($request));
        $this->log($request, $user, 'archived', $reason);

        return $this->changed($user, 'Account archived. It can be restored from the Archived tab.', $result);
    }

    public function restore(Request $request, User $user, AccountStatus $accounts): JsonResponse
    {
        $accounts->restore($user, $request->user());
        $this->log($request, $user, 'restored');

        return $this->changed($user, 'Account restored. It stays inactive until you reactivate it.');
    }

    private function log(Request $request, User $user, string $action, ?string $reason = null): void
    {
        $who = $user->providerProfile?->business_name ?? trim("{$user->first_name} {$user->last_name}");
        ActivityLog::record($request, "user.{$action}", ucfirst($user->role)." {$who} (#{$user->id}) {$action}".($reason ? ": {$reason}" : '.'));
    }

    private function reason(Request $request): string
    {
        return trim($request->validate(
            ['reason' => ['required', 'string', 'min:5', 'max:500']],
            [
                'reason.required' => 'Please give a reason. It is kept with the account for other admins.',
                'reason.min' => 'Please give a reason (at least 5 characters).',
            ],
        )['reason']);
    }

    /** @param array{cancelled: int, underWay: int}|null $result */
    private function changed(User $user, string $message, ?array $result = null): JsonResponse
    {
        if ($result && $result['cancelled'] > 0) {
            $message .= $result['cancelled'] === 1
                ? ' 1 booking was cancelled and the other side was notified.'
                : " {$result['cancelled']} bookings were cancelled and the other side was notified.";
        }
        if ($result && $result['underWay'] > 0) {
            $message .= $result['underWay'] === 1
                ? ' 1 job is still under way: finish or cancel it in Booking Monitoring.'
                : " {$result['underWay']} jobs are still under way: finish or cancel them in Booking Monitoring.";
        }

        return response()->json(['data' => $this->detail(User::withTrashed()->findOrFail($user->id)), 'message' => $message]);
    }

    private function address(User $user): ?string
    {
        $profile = $user->residentProfile ?? $user->providerProfile;
        if (! $profile) {
            return null;
        }

        return collect([$profile->address, $profile->barangay?->name, 'Davao City', $profile->postal_code])->filter()->implode(', ');
    }

    /**
     * List rows, with booking numbers counted in a few grouped queries for the whole page.
     *
     * @param  Collection<int, User>  $users
     */
    private function summaries(Collection $users): array
    {
        $residentIds = $users->pluck('residentProfile.id')->filter()->values();
        $providerIds = $users->pluck('providerProfile.id')->filter()->values();
        $done = Booking::STATUS_COMPLETED;

        $residentStats = Booking::query()->toBase()->whereIn('resident_id', $residentIds)->groupBy('resident_id')
            ->selectRaw("resident_id as id, count(*) as bookings, sum(case when status = ? then 1 else 0 end) as completed,
                sum(case when status = ? then total_amount else 0 end) as spent,
                sum(case when late_cancellation = ? and cancelled_by = 'resident' then 1 else 0 end) as late", [$done, $done, true])
            ->get()->keyBy('id');

        $providerStats = Booking::query()->toBase()
            ->join('provider_services', 'provider_services.id', '=', 'bookings.provider_service_id')
            ->whereIn('provider_services.provider_id', $providerIds)->groupBy('provider_services.provider_id')
            ->selectRaw('provider_services.provider_id as id, sum(case when bookings.status = ? then 1 else 0 end) as completed,
                sum(case when bookings.status = ? then bookings.total_amount - bookings.platform_fee else 0 end) as earnings,
                sum(case when bookings.status in (?, ?, ?) then 1 else 0 end) as open', [$done, $done, ...AccountStatus::CANCELLABLE])
            ->get()->keyBy('id');

        $lastActive = DB::table('personal_access_tokens')->where('tokenable_type', User::class)
            ->whereIn('tokenable_id', $users->pluck('id'))->groupBy('tokenable_id')
            ->selectRaw('tokenable_id as id, max(coalesce(last_used_at, created_at)) as at')->pluck('at', 'id');

        return $users->map(function (User $user) use ($residentStats, $providerStats, $lastActive) {
            $resident = $user->residentProfile;
            $provider = $user->providerProfile;
            $r = $resident ? $residentStats->get($resident->id) : null;
            $p = $provider ? $providerStats->get($provider->id) : null;

            return [
                'id' => $user->id,
                'name' => trim("{$user->first_name} {$user->last_name}"),
                'email' => $user->email,
                'phone' => $user->phone,
                'role' => $user->role,
                'sides' => $user->sides(),
                'status' => $user->trashed() ? 'archived' : $user->status,
                'statusReason' => $user->status_reason,
                'statusChangedAt' => $user->status_changed_at?->toIso8601String(),
                'profilePhoto' => $user->profile_photo ? '/storage/'.$user->profile_photo : null,
                'joinedAt' => $user->created_at?->toIso8601String(),
                'lastActiveAt' => isset($lastActive[$user->id]) ? Carbon::parse($lastActive[$user->id])->toIso8601String() : null,
                'resident' => $resident ? [
                    'barangay' => $resident->barangay?->name,
                    'bookings' => (int) ($r->bookings ?? 0),
                    'completed' => (int) ($r->completed ?? 0),
                    'spent' => (float) ($r->spent ?? 0),
                    'lateCancellations' => (int) ($r->late ?? 0),
                ] : null,
                'provider' => $provider ? [
                    'id' => $provider->id,
                    'businessName' => $provider->business_name,
                    'barangay' => $provider->barangay?->name,
                    'verificationStatus' => $provider->verification_status,
                    'completedJobs' => (int) ($p->completed ?? 0),
                    'earnings' => (float) ($p->earnings ?? 0),
                    'openBookings' => (int) ($p->open ?? 0),
                ] : null,
                'can' => [
                    'suspend' => $user->role !== 'admin' && ! $user->trashed() && $user->status === 'active',
                    'reactivate' => $user->role !== 'admin' && ! $user->trashed() && $user->status !== 'active',
                    'archive' => $user->role !== 'admin' && ! $user->trashed(),
                    'restore' => $user->role !== 'admin' && $user->trashed(),
                ],
            ];
        })->values()->all();
    }
}
