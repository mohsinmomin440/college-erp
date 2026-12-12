<?php

declare(strict_types=1);

namespace App\Reports\Classes;

use App\Enums\ReportCategory;
use App\Models\User;
use App\Services\Fees\FeeReportService;
use App\Support\Money;

final class FeeDefaultersReport extends AbstractReport
{
    public function __construct(private readonly FeeReportService $fees) {}

    public function key(): string
    {
        return 'fees.defaulters';
    }

    public function title(): string
    {
        return 'Fee Defaulters';
    }

    public function description(): string
    {
        return 'Students with overdue fee installments, outstanding balance, and ageing bucket.';
    }

    public function category(): ReportCategory
    {
        return ReportCategory::Fees;
    }

    public function legacyRoute(): string
    {
        return 'fees.reports';
    }

    protected function permits(User $user): bool
    {
        return $user->can('fees.view');
    }

    public function filterSchema(User $actor): array
    {
        return [
            'course_id' => ['type' => 'select', 'label' => 'Course', 'options' => $this->courseOptions(), 'placeholder' => 'All courses'],
        ];
    }

    public function build(array $filters, User $actor): array
    {
        $courseId = $this->intFilter($filters['course_id'] ?? null);
        $list = $this->fees->defaulters($courseId);
        $rows = [];
        $totalOverdue = 0;

        foreach ($list as $item) {
            $invoice = $item['invoice'];
            $student = $invoice->student;
            $totalOverdue += $item['overdue'];

            $rows[] = [
                $student->enrollment_no,
                $student->user->name,
                $student->course->code,
                $invoice->invoice_no,
                Money::ofPaise($item['overdue'])->format(),
                Money::ofPaise($item['outstanding'])->format(),
                $item['since']->format('d-m-Y'),
                $item['days'].'d',
                $item['bucket'],
            ];
        }

        return [
            'headings' => ['Enrollment', 'Student', 'Course', 'Invoice', 'Overdue', 'Total Due', 'Since', 'Days', 'Bucket'],
            'rows' => $rows,
            'summary' => [
                'Defaulters' => (string) count($rows),
                'Total Overdue' => Money::ofPaise($totalOverdue)->format(),
            ],
        ];
    }
}
