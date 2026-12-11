<?php

declare(strict_types=1);

namespace App\Livewire\Fees;

use App\Enums\FeeStatus;
use App\Livewire\Base\BaseDataTable;
use App\Livewire\Base\Table\Column;
use App\Livewire\Base\Table\Filter;
use App\Models\AcademicYear;
use App\Models\Course;
use App\Models\StudentFee;
use App\Support\AcademicContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Invoices for Accounts and Admin: search a student by name, enrollment or
 * invoice number and open their ledger to collect.
 *
 * @extends BaseDataTable<StudentFee>
 */
final class InvoiceIndex extends BaseDataTable
{
    public string $sortDirection = 'desc';

    public function mount(): void
    {
        abort_unless(auth()->user()?->canAny(['fees.collect', 'fees.structure.manage']), 403);
        parent::mount();
        $this->filters['academic_year_id'] ??= (string) app(AcademicContext::class)->yearId();
    }

    protected function query(): Builder
    {
        return StudentFee::query()->with(['student.user:id,name', 'student.course:id,code', 'installments']);
    }

    protected function columns(): array
    {
        $f = fn (Model $m): StudentFee => $m instanceof StudentFee ? $m : throw new LogicException;

        return [
            Column::make('invoice_no', 'Invoice')->sortable()->searchable(),
            Column::make('student.user.name', 'Student')->searchable()->format(fn (Model $m): string => $f($m)->student->user->name),
            Column::make('student.enrollment_no', 'Enrollment')->searchable()->format(fn (Model $m): string => $f($m)->student->enrollment_no.' · '.$f($m)->student->course->code),
            Column::make('net_paise', 'Net')->sortable()->alignRight()->format(fn (Model $m): string => $f($m)->net_paise->format()),
            Column::make('paid_paise', 'Paid')->sortable()->alignRight()->format(fn (Model $m): string => $f($m)->paid_paise->format()),
            Column::make('due', 'Due (incl. fine)')->alignRight()->format(fn (Model $m): string => $f($m)->outstanding()->format()),
            Column::make('status', 'Status')->html()->format(fn (Model $m): string => view('partials.badge', ['color' => $f($m)->status->color(), 'text' => $f($m)->status->label()])->render()),
            Column::make('actions', '')->html()->alignRight()->format(fn (Model $m): string => '<a href="'.e(route('fees.student', $f($m)->student_id)).'" wire:navigate class="rounded-lg px-2 py-1 text-xs font-medium text-indigo-600 hover:bg-indigo-50 dark:hover:bg-slate-800">Open</a>'),
        ];
    }

    protected function filters(): array
    {
        return [
            Filter::make('academic_year_id', 'Year', AcademicYear::options()),
            Filter::make('status', 'Status', FeeStatus::options()),
            Filter::make('course', 'Course', Course::query()->orderBy('code')->pluck('code', 'id')->all())
                ->using(fn (Builder $q, string $v) => $q->whereHas('student', fn (Builder $s) => $s->where('course_id', (int) $v))),
        ];
    }

    protected function defaultSort(): string
    {
        return 'created_at';
    }

    protected function emptyMessage(): string
    {
        return 'No invoices. Generate them from a fee structure.';
    }

    protected function view(): string
    {
        return 'livewire.fees.invoices';
    }

    protected function title(): string
    {
        return 'Fees';
    }
}
