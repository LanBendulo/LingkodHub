<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Refund;
use App\Services\PlatformStats;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Admin Reports: a summary for a chosen period (shown on the page and as a printable report) and CSV downloads.
 *
 * Bookings are the requests made in the period; completed jobs and money by the job date; payments by the day they
 * were paid or refunded. Providers, services and barangays list everyone, with their figures for the period.
 */
class ReportController extends Controller
{
    public const TYPES = ['bookings', 'payments', 'providers', 'services', 'barangays'];

    private const MAX_DAYS = 366;

    public function summary(Request $request): JsonResponse
    {
        $stats = $this->period($request);

        return response()->json(['data' => [
            'from' => $stats->fromDate,
            'to' => $stats->toDate,
            'days' => $stats->days(),
            'generatedAt' => now()->toIso8601String(),
            'summary' => $stats->summary(),
            'statuses' => $stats->statuses(),
            'money' => $stats->money(),
            'services' => $stats->services(10),
            'barangays' => $stats->barangays(10),
            'providers' => array_values(array_filter($stats->providers(10), fn ($p) => $p['requests'] + $p['completed'] > 0)),
            'rows' => [
                'bookings' => $stats->requested()->count(),
                'payments' => $this->payments($stats)->count(),
                'providers' => count($stats->providers()),
                'services' => count($stats->services(null, true)),
                'barangays' => count($stats->barangays(null, true)),
            ],
        ]]);
    }

    public function download(Request $request, string $type): StreamedResponse
    {
        abort_unless(in_array($type, self::TYPES, true), 404);
        $stats = $this->period($request);
        $name = "lingkodhub-{$type}-{$stats->fromDate}-to-{$stats->toDate}.csv";

        [$header, $rows] = match ($type) {
            'bookings' => $this->bookingRows($stats),
            'payments' => $this->paymentRows($stats),
            'providers' => $this->providerRows($stats),
            'services' => $this->serviceRows($stats),
            'barangays' => $this->barangayRows($stats),
        };

        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 mark, so Excel shows ₱ and ñ correctly
            fputcsv($out, $header);
            foreach ($rows as $row) {
                fputcsv($out, array_map(self::cell(...), $row));
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** The period from ?from=&to= (dates in Davao time); this month so far by default. */
    private function period(Request $request): PlatformStats
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], ['to.after_or_equal' => 'The end date must be on or after the start date.']);

        $today = CarbonImmutable::now(Booking::TIMEZONE)->toDateString();
        $stats = PlatformStats::between(
            $data['from'] ?? CarbonImmutable::now(Booking::TIMEZONE)->startOfMonth()->toDateString(),
            $data['to'] ?? $today,
        );
        if ($stats->days() > self::MAX_DAYS) {
            throw ValidationException::withMessages(['to' => 'Choose a period of one year or less.']);
        }

        return $stats;
    }

    /** Spreadsheet apps run cells that start with these as formulas; text typed by people must not. */
    private static function cell(mixed $value): mixed
    {
        if (is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }

    private static function name(?object $user): string
    {
        return $user ? trim("{$user->first_name} {$user->last_name}") : '';
    }

    private static function manila(?\DateTimeInterface $at): string
    {
        return $at ? CarbonImmutable::instance($at)->setTimezone(Booking::TIMEZONE)->format('Y-m-d H:i') : '';
    }

    private static function label(?string $value): string
    {
        return $value ? ucfirst(str_replace('-', ' ', $value)) : '';
    }

    private function bookingRows(PlatformStats $stats): array
    {
        $header = ['Reference', 'Requested (Davao time)', 'Job date', 'Job time', 'Service', 'Category', 'Barangay', 'Resident',
            'Provider', 'Status', 'Cancelled by', 'Late cancellation', 'Quantity', 'Service price', 'Platform fee', 'Total', 'Payment method', 'Payment'];

        $rows = $stats->requested()
            ->with(['providerService.service.category', 'providerService.provider', 'resident.user', 'barangay', 'payment'])
            ->orderBy('created_at')->orderBy('id')->lazy(200)
            ->map(fn (Booking $b) => [
                $b->reference(),
                self::manila($b->created_at),
                $b->booking_date->format('Y-m-d'),
                substr((string) $b->booking_time, 0, 5),
                $b->providerService?->service?->name,
                $b->providerService?->service?->category?->name,
                $b->barangay?->name,
                self::name($b->resident?->user),
                $b->providerService?->provider?->business_name,
                self::label($b->status),
                $b->status === Booking::STATUS_CANCELLED ? self::label($b->cancelled_by) : '',
                $b->status === Booking::STATUS_CANCELLED ? ($b->late_cancellation ? 'Yes' : 'No') : '',
                $b->quantityLabel() ?? '1 job',
                round((float) $b->total_amount - (float) $b->platform_fee, 2),
                (float) $b->platform_fee,
                (float) $b->total_amount,
                $b->payment ? $b->payment->methodLabel() : '',
                $b->payment ? self::label($b->payment->stage($b)) : '',
            ]);

        return [$header, $rows];
    }

    /** Payments paid, sent for checking, created or refunded in the period. */
    private function payments(PlatformStats $stats)
    {
        $in = fn ($q, string $column) => $q->where($column, '>=', $stats->fromUtc)->where($column, '<', $stats->untilUtc);

        return Payment::query()->where(fn ($q) => $q
            ->where(fn ($q) => $in($q, 'paid_at'))
            ->orWhere(fn ($q) => $in($q, 'refunded_at'))
            ->orWhere(fn ($q) => $in($q, 'submitted_at'))
            ->orWhere(fn ($q) => $in($q, 'created_at')));
    }

    private function paymentRows(PlatformStats $stats): array
    {
        $header = ['Receipt', 'Booking', 'For', 'Method', 'Amount', 'Status', 'Reference number', 'Created', 'Sent for checking',
            'Paid', 'Refunded', 'Refund reference', 'Resident', 'Provider'];

        $rows = $this->payments($stats)
            ->with(['booking.resident.user', 'booking.providerService.provider'])
            ->orderBy('created_at')->orderBy('id')->lazy(200)
            ->map(fn (Payment $p) => [
                $p->receiptNumber(),
                $p->booking?->reference(),
                $p->isExtra() ? 'Price increase' : 'Booking',
                $p->methodLabel(),
                (float) $p->amount,
                self::label($p->stage()),
                $p->reference_number,
                self::manila($p->created_at),
                self::manila($p->submitted_at),
                self::manila($p->paid_at),
                self::manila($p->refunded_at),
                $p->refund_reference,
                self::name($p->booking?->resident?->user),
                $p->booking?->providerService?->provider?->business_name,
            ]);

        // Partial refunds decided or sent in the period, after the payments (the job still counted as done).
        $in = fn ($q, string $column) => $q->where($column, '>=', $stats->fromUtc)->where($column, '<', $stats->untilUtc);
        $refunds = Refund::query()->where(fn ($q) => $q->where(fn ($q) => $in($q, 'created_at'))->orWhere(fn ($q) => $in($q, 'refunded_at')))
            ->with(['booking.payment', 'booking.resident.user', 'booking.providerService.provider'])
            ->orderBy('created_at')->orderBy('id')->lazy(200)
            ->map(fn (Refund $r) => [
                '',
                $r->booking?->reference(),
                'Partial refund: '.$r->sourceLabel(),
                $r->booking?->payment?->methodLabel(),
                (float) $r->amount,
                self::label($r->stage()),
                '',
                self::manila($r->created_at),
                '',
                '',
                self::manila($r->refunded_at),
                $r->refund_reference,
                self::name($r->booking?->resident?->user),
                $r->booking?->providerService?->provider?->business_name,
            ]);

        return [$header, $rows->concat($refunds)];
    }

    private function providerRows(PlatformStats $stats): array
    {
        $header = ['Business', 'Owner', 'Email', 'Barangay', 'Account', 'Application', 'Requests received', 'Declined or expired',
            'Cancelled by provider', 'Late cancellations', 'No-shows', 'Jobs completed', 'Earnings', 'Rating', 'Reviews'];

        return [$header, array_map(fn ($p) => [
            $p['businessName'], $p['owner'], $p['email'], $p['barangay'], self::label($p['account']), self::label($p['verification']),
            $p['requests'], $p['unanswered'], $p['cancelledByProvider'], $p['lateCancellations'], $p['noShows'],
            $p['completed'], $p['earnings'], $p['rating'] ?? '', $p['reviews'],
        ], $stats->providers())];
    }

    private function serviceRows(PlatformStats $stats): array
    {
        $header = ['Service', 'Category', 'Requests', 'Completed', 'Declined or expired', 'Unanswered %', 'Cancelled', 'Providers offering it'];

        return [$header, array_map(fn ($s) => [
            $s['name'], $s['category'], $s['requests'], $s['completed'], $s['unanswered'], $s['unansweredRate'] ?? '',
            $s['cancelled'], $s['providers'],
        ], $stats->services(null, true))];
    }

    private function barangayRows(PlatformStats $stats): array
    {
        $header = ['Barangay', 'District', 'Requests', 'Completed', 'Declined or expired', 'Unanswered %', 'Providers serving it'];

        return [$header, array_map(fn ($b) => [
            $b['name'], $b['district'], $b['requests'], $b['completed'], $b['unanswered'], $b['unansweredRate'] ?? '', $b['providers'],
        ], $stats->barangays(null, true))];
    }
}
