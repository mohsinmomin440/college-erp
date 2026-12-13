<?php

declare(strict_types=1);

namespace App\Livewire\Fees;

use App\Enums\PaymentStatus;
use App\Exports\ArrayExport;
use App\Models\Course;
use App\Models\Payment;
use App\Services\Fees\FeeReportService;
use App\Support\AcademicContext;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/** Fee reports (Module 9) for Accounts and Admin, with Excel export of collection and defaulters. */
final class FeeReports extends Component
{
    public const TABS = ['collection' => 'Daily collection', 'defaulters' => 'Defaulters', 'heads' => 'Head-wise', 'forecast' => 'Forecast', 'reconciliation' => 'Reconciliation'];

    #[Url]
    public string $tab = 'collection';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url]
    public string $course_id = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->canAny(['fees.collect', 'fees.structure.manage']), 403);
        $this->tab = array_key_exists($this->tab, self::TABS) ? $this->tab : 'collection';
        $this->from = $this->from !== '' ? $this->from : today()->toDateString();
        $this->to = $this->to !== '' ? $this->to : today()->toDateString();
    }

    public function exportCollection(): BinaryFileResponse
    {
        abort_unless(auth()->user()?->canAny(['fees.collect', 'fees.structure.manage']), 403);
        [$from, $to] = $this->range();
        $rows = Payment::query()->with(['student.user:id,name', 'receipt', 'collector:id,name', 'invoice:id,invoice_no'])
            ->whereIn('status', [PaymentStatus::Captured, PaymentStatus::Refunded])
            ->whereBetween('paid_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])->orderBy('paid_at')->get()
            ->map(fn (Payment $p): array => [$p->paid_at?->format('d-m-Y H:i'), $p->receipt?->receipt_no, $p->student->enrollment_no, $p->student->user->name,
                $p->invoice->invoice_no, $p->mode->label(), $p->instrument_no ?? $p->razorpay_payment_id, $p->amount_paise->toDecimal(), $p->refunded_paise->toDecimal(), ($p->collector !== null ? $p->collector->name : 'Online')])
            ->all();

        return Excel::download(new ArrayExport(['Date', 'Receipt', 'Enrollment', 'Student', 'Invoice', 'Mode', 'Reference', 'Amount (₹)', 'Refunded (₹)', 'Collected by'], $rows),
            'collection-'.$from->toDateString().'-'.$to->toDateString().'.xlsx');
    }

    public function exportDefaulters(FeeReportService $reports): BinaryFileResponse
    {
        abort_unless(auth()->user()?->canAny(['fees.collect', 'fees.structure.manage']), 403);
        $rows = $reports->defaulters($this->course_id !== '' ? (int) $this->course_id : null)
            ->map(fn (array $r): array => [$r['invoice']->student->enrollment_no, $r['invoice']->student->user->name, $r['invoice']->student->course->code,
                $r['invoice']->invoice_no, Money::ofPaise($r['overdue'])->toDecimal(), Money::ofPaise($r['outstanding'])->toDecimal(), $r['since']->format('d-m-Y'), $r['days'], $r['bucket']])
            ->all();

        return Excel::download(new ArrayExport(['Enrollment', 'Student', 'Course', 'Invoice', 'Overdue (₹)', 'Total due (₹)', 'Overdue since', 'Days', 'Aging'], $rows),
            'defaulters-'.today()->toDateString().'.xlsx');
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function range(): array
    {
        try {
            $from = Carbon::parse($this->from)->startOfDay();
            $to = Carbon::parse($this->to)->startOfDay();
        } catch (Throwable) {
            $from = $to = today();
        }

        return $from->gt($to) ? [$to, $from] : [$from, $to];
    }

    public function render(FeeReportService $reports): View
    {
        [$from, $to] = $this->range();

        return view('livewire.fees.reports', [
            'tabs' => self::TABS,
            'courses' => Course::query()->orderBy('code')->pluck('code', 'id')->all(),
            'collection' => $this->tab === 'collection' ? $reports->collection($from, $to) : null,
            'defaulters' => $this->tab === 'defaulters' ? $reports->defaulters($this->course_id !== '' ? (int) $this->course_id : null) : null,
            'heads' => $this->tab === 'heads' ? $reports->headWise((int) app(AcademicContext::class)->yearId()) : null,
            'forecast' => $this->tab === 'forecast' ? $reports->forecast() : null,
            'reconciliation' => $this->tab === 'reconciliation' ? $reports->reconciliation($from, $to) : null,
        ])->title('Fee reports');
    }
}
