<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Enums\ApprovalStatus;
use App\Enums\FeeStatus;
use App\Enums\PaymentMode;
use App\Enums\PaymentStatus;
use App\Models\AcademicYear;
use App\Models\Payment;
use App\Services\Fees\FeeReportService;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Finance & fee-counter Accountant dashboard metrics & charts (Phase 6E §7.2).
 *
 * Included definitions:
 * - collectedTodayPaise / collectedThisMonthPaise: FeeReportService::collection(from, to)['net'].
 * - totalReceivablePaise: SUM((amount_paise - paid_paise) + (fine_paise - fine_paid_paise))
 *   across non-cancelled `student_fees` in current academic year (matches StudentFee::outstanding()).
 * - defaultersCount: FeeReportService::defaulters()->count().
 * - pendingRefundsCount: refunds with status = `requested`.
 *
 * Aggregates are cached 5 minutes per (year, date).
 */
final class AccountantDashboardService
{
    public function __construct(private readonly FeeReportService $feeReports) {}

    public static function cacheKey(int $yearId): string
    {
        return 'dashboard.accountant.v'.DashboardCache::version('accountant').'.y'.$yearId.'.'.today()->toDateString().'.'.app()->getLocale();
    }

    /** @return array<string, mixed> */
    public function metrics(?int $academicYearId = null, bool $useCache = true): array
    {
        $yearId = $academicYearId ?? ($year = AcademicYear::current()) !== null ? ($academicYearId ?? $year->id) : 0;

        if (! $useCache) {
            return $this->compute($yearId);
        }

        return Cache::remember(
            self::cacheKey($yearId),
            now()->addMinutes(5),
            fn (): array => $this->compute($yearId),
        );
    }

    /** @return array<string, mixed> */
    private function compute(int $yearId): array
    {
        $todayCol = $this->feeReports->collection(today(), today());
        $monthCol = $this->feeReports->collection(today()->startOfMonth(), today());

        $totalReceivablePaise = $yearId > 0
            ? (int) DB::table('fee_installments as fi')
                ->join('student_fees as sf', 'sf.id', '=', 'fi.student_fee_id')
                ->where('sf.academic_year_id', $yearId)
                ->where('sf.status', '!=', FeeStatus::Cancelled->value)
                ->selectRaw('COALESCE(SUM(GREATEST(0, CAST(fi.amount_paise AS SIGNED) - CAST(fi.paid_paise AS SIGNED)) + GREATEST(0, CAST(fi.fine_paise AS SIGNED) - CAST(fi.fine_paid_paise AS SIGNED))), 0) as due_total')
                ->value('due_total')
            : 0;

        $defaulters = $this->feeReports->defaulters();
        $pendingRefundsCount = (int) DB::table('refunds')
            ->where('status', ApprovalStatus::Requested->value)
            ->count();

        $topDefaulters = $defaulters->take(5)->map(static fn (array $r): array => [
            'student_id' => $r['invoice']->student_id,
            'enrollment_no' => $r['invoice']->student->enrollment_no,
            'student_name' => $r['invoice']->student->user->name,
            'course_code' => $r['invoice']->student->course->code,
            'overdue_paise' => $r['overdue'],
            'days' => $r['days'],
            'bucket' => $r['bucket'],
        ])->values()->all();

        $recentPayments = Payment::query()
            ->with(['student.user:id,name', 'receipt:id,payment_id,receipt_no'])
            ->whereIn('status', [PaymentStatus::Captured, PaymentStatus::Refunded])
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->map(static fn (Payment $p): array => [
                'id' => $p->id,
                'receipt_id' => $p->receipt?->id,
                'receipt_no' => $p->receipt !== null ? $p->receipt->receipt_no : '—',
                'student_name' => $p->student->user->name,
                'enrollment_no' => $p->student->enrollment_no,
                'mode_label' => $p->mode->label(),
                'amount_formatted' => $p->amount_paise->format(),
                'paid_at' => $p->paid_at?->translatedFormat((string) config('erp.formats.datetime')) ?? '—',
            ])
            ->all();

        return [
            'kpis' => [
                'collectedTodayPaise' => $todayCol['net'],
                'collectedThisMonthPaise' => $monthCol['net'],
                'collectedTodayFormatted' => Money::ofPaise($todayCol['net'])->format(),
                'collectedThisMonthFormatted' => Money::ofPaise($monthCol['net'])->format(),
                'totalReceivablePaise' => $totalReceivablePaise,
                'totalReceivableFormatted' => Money::ofPaise($totalReceivablePaise)->format(),
                'defaultersCount' => $defaulters->count(),
                'pendingRefundsCount' => $pendingRefundsCount,
            ],
            'charts' => [
                'byMode' => $this->byModeChart($monthCol['byMode']),
                'monthlyTrend' => $this->monthlyTrendChart(),
            ],
            'topDefaulters' => $topDefaulters,
            'recentPayments' => $recentPayments,
        ];
    }

    /**
     * @param  list<array{mode: PaymentMode, count: int, paise: int}>  $byMode
     * @return array<string, mixed>
     */
    private function byModeChart(array $byMode): array
    {
        $labels = [];
        $data = [];
        $colors = ['#4f46e5', '#10b981', '#0ea5e9', '#f59e0b', '#ec4899'];

        foreach ($byMode as $row) {
            $labels[] = $row['mode']->label();
            $data[] = round($row['paise'] / 100, 2);
        }

        return [
            'type' => 'doughnut',
            'title' => __('Month collection by payment mode'),
            'legend' => true,
            'labels' => $labels,
            'datasets' => [[
                'label' => __('Collected (₹)'),
                'data' => $data,
                'backgroundColor' => array_slice($colors, 0, max(1, count($data))),
            ]],
        ];
    }

    /** @return array<string, mixed> */
    private function monthlyTrendChart(): array
    {
        $start = today()->subMonths(5)->startOfMonth();

        $rows = DB::table('payments')
            ->whereIn('status', [PaymentStatus::Captured->value, PaymentStatus::Refunded->value])
            ->where('paid_at', '>=', $start)
            ->groupByRaw('YEAR(paid_at), MONTH(paid_at)')
            ->orderByRaw('YEAR(paid_at) ASC, MONTH(paid_at) ASC')
            ->selectRaw('YEAR(paid_at) as yr, MONTH(paid_at) as mo, COALESCE(SUM(amount_paise - refunded_paise), 0) as net_paise')
            ->get();

        $byMonth = [];

        foreach ($rows as $row) {
            $byMonth[sprintf('%04d-%02d', (int) $row->yr, (int) $row->mo)] = round(((int) $row->net_paise) / 100, 2);
        }

        $labels = [];
        $data = [];

        for ($i = 5; $i >= 0; $i--) {
            /** @var Carbon $month */
            $month = today()->subMonths($i)->startOfMonth();
            $key = $month->format('Y-m');
            $labels[] = $month->translatedFormat('M Y');
            $data[] = $byMonth[$key] ?? 0.0;
        }

        return [
            'type' => 'bar',
            'title' => __('Monthly net fee collection (₹)'),
            'labels' => $labels,
            'datasets' => [[
                'label' => __('Net Collected (₹)'),
                'data' => $data,
                'backgroundColor' => '#10b981',
                'borderRadius' => 6,
            ]],
        ];
    }
}
