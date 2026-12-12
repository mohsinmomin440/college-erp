<?php

declare(strict_types=1);

namespace App\Livewire\Exams;

use App\Imports\BaseImport;
use App\Imports\MarksImport;
use App\Livewire\Base\BaseImportPage;
use App\Models\MarkSheet;
use App\Models\User;
use App\Services\Exams\MarksService;
use Livewire\Attributes\Locked;

/** Bulk marks import for one mark sheet (Module 10, §4.2). */
final class MarksImportPage extends BaseImportPage
{
    public ?MarkSheet $sheet = null;

    #[Locked]
    public int $sheetId = 0;

    public function mount(): void
    {
        if ($this->sheet !== null) {
            $this->sheetId = $this->sheet->id;
            $this->sheet = null;
        } else {
            $param = request()->route('sheet');
            $this->sheetId = $param instanceof MarkSheet ? $param->id : (int) $param;
        }

        parent::mount();
    }

    protected function authorizeImport(): void
    {
        $this->authorize('enter', $this->targetSheet());
    }

    protected function definition(User $actor): BaseImport
    {
        return new MarksImport($this->targetSheet(), $actor, app(MarksService::class));
    }

    protected function headings(): array
    {
        return MarksImport::HEADINGS;
    }

    protected function notes(): array
    {
        $sheet = $this->targetSheet();

        return [
            // Notes are rendered as HTML: escape every value that comes from the database.
            'Use the downloaded template for <strong>'.e($sheet->subject->label()).'</strong> ('.e($sheet->division->label()).').',
            '<strong>enrollment_no</strong> must belong to this division’s roster.',
            '<strong>internal</strong>: 0 to '.$sheet->subject->internal_max.' (max 2 decimals).',
            $sheet->exam->type->producesResult()
                ? '<strong>external</strong>: 0 to '.$sheet->subject->external_max.' (leave blank if absent).'
                : '<strong>external</strong>: leave blank for internal/practical exams.',
            '<strong>absent</strong>: Y or N. If Y, external marks must be blank.',
        ];
    }

    protected function backRoute(): string
    {
        return 'marks.sheet';
    }

    protected function backUrl(): string
    {
        return route('marks.sheet', $this->sheetId);
    }

    protected function pageTitle(): string
    {
        return 'Import marks';
    }

    protected function description(): string
    {
        return 'Upload an .xlsx or .csv file matching the mark sheet template. All-or-nothing mode is recommended.';
    }

    protected function successMessage(int $imported): string
    {
        return "Imported marks for {$imported} student(s).";
    }

    private function targetSheet(): MarkSheet
    {
        return MarkSheet::query()->with(['exam', 'subject', 'division.course', 'division.semester'])->findOrFail($this->sheetId);
    }
}
