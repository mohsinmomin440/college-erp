<?php

declare(strict_types=1);

namespace App\Livewire\Exams;

use App\Enums\ExamStatus;
use App\Enums\MarkStatus;
use App\Exceptions\Domain\DomainException;
use App\Models\Mark;
use App\Models\MarkRevision;
use App\Models\MarkSheet;
use App\Models\User;
use App\Services\Exams\MarksService;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Interactive marks entry grid (Module 10, §4.1):
 * - Auto-saves rows on debounced edits with optimistic locking (updated_at)
 * - Faculty submits; HOD verifies, returns (comment), or reopens (reason)
 * - Template download & Excel import
 */
final class MarkSheetEditor extends Component
{
    public const RETURN_MODAL = 'return-sheet';

    public const REOPEN_MODAL = 'reopen-sheet';

    #[Locked]
    public int $sheetId;

    #[Locked]
    public string $sheetUpdatedAt = '';

    /** @var array<int|string, array{internal: string, external: string, is_absent: bool}> */
    public array $rows = [];

    /** @var array<int|string, string> */
    public array $rowErrors = [];

    public string $returnComment = '';

    public string $reopenReason = '';

    public function mount(MarkSheet $sheet, MarksService $marks): void
    {
        $this->authorize('view', $sheet);
        $this->sheetId = $sheet->id;

        if ($sheet->status->isEditable()) {
            $marks->ensureDraftRows($sheet);
            $sheet->refresh();
        }

        $this->loadGrid($sheet, $marks);
    }

    public function updatedRows(mixed $value, string $key, MarksService $marks): void
    {
        $parts = explode('.', $key);

        if (count($parts) < 2 || ! ctype_digit($parts[0])) {
            return;
        }

        $studentId = (int) $parts[0];
        $field = $parts[1];

        if ($field === 'is_absent' && ($this->rows[$studentId]['is_absent'] ?? false)) {
            $this->rows[$studentId]['external'] = '';
        }

        $this->saveStudent($studentId, $marks);
    }

    public function saveStudent(int $studentId, MarksService $marks): void
    {
        $sheet = $this->sheet();
        $this->authorize('enter', $sheet);

        $row = $this->rows[$studentId] ?? ['internal' => '', 'external' => '', 'is_absent' => false];
        unset($this->rowErrors[$studentId]);

        try {
            $marks->saveRow(
                $sheet,
                $studentId,
                $row['internal'] !== '' ? $row['internal'] : null,
                $row['external'] !== '' ? $row['external'] : null,
                (bool) $row['is_absent'],
                $this->actor(),
                $this->sheetUpdatedAt,
            );
            $this->sheetUpdatedAt = $sheet->fresh()->updated_at->format('Y-m-d H:i:s.u');
        } catch (DomainException $e) {
            $this->rowErrors[$studentId] = $e->getMessage();
            Toast::error($e->getMessage(), $this);
        }
    }

    public function submitSheet(MarksService $marks): void
    {
        $sheet = $this->sheet();
        $this->authorize('enter', $sheet);

        try {
            $updated = $marks->submit($sheet, $this->actor());
            $this->sheetUpdatedAt = $updated->updated_at->format('Y-m-d H:i:s.u');
            Toast::success('Mark sheet submitted for HOD verification.', $this);
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);
        }
    }

    public function verifySheet(MarksService $marks): void
    {
        $sheet = $this->sheet();
        $this->authorize('verify', $sheet);

        try {
            $updated = $marks->verify($sheet, $this->actor());
            $this->sheetUpdatedAt = $updated->updated_at->format('Y-m-d H:i:s.u');
            Toast::success('Mark sheet verified.', $this);
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);
        }
    }

    public function startReturn(): void
    {
        $this->authorize('verify', $this->sheet());
        $this->returnComment = '';
        $this->resetValidation('returnComment');
        $this->dispatch('open-modal', name: self::RETURN_MODAL);
    }

    public function confirmReturn(MarksService $marks): void
    {
        $sheet = $this->sheet();
        $this->authorize('verify', $sheet);
        $this->validate(['returnComment' => ['required', 'string', 'min:3', 'max:500']]);

        try {
            $updated = $marks->returnSheet($sheet, $this->returnComment, $this->actor());
            $this->sheetUpdatedAt = $updated->updated_at->format('Y-m-d H:i:s.u');
            $this->dispatch('close-modal', name: self::RETURN_MODAL);
            Toast::success('Mark sheet returned to faculty.', $this);
        } catch (DomainException $e) {
            $this->addError('returnComment', $e->getMessage());
        }
    }

    public function startReopen(): void
    {
        $this->authorize('verify', $this->sheet());
        $this->reopenReason = '';
        $this->resetValidation('reopenReason');
        $this->dispatch('open-modal', name: self::REOPEN_MODAL);
    }

    public function confirmReopen(MarksService $marks): void
    {
        $sheet = $this->sheet();
        $this->authorize('verify', $sheet);
        $this->validate(['reopenReason' => ['required', 'string', 'min:3', 'max:500']]);

        try {
            $updated = $marks->reopen($sheet, $this->reopenReason, $this->actor());
            $this->sheetUpdatedAt = $updated->updated_at->format('Y-m-d H:i:s.u');
            $this->loadGrid($updated, $marks);
            $this->dispatch('close-modal', name: self::REOPEN_MODAL);
            Toast::success('Mark sheet reopened for edits.', $this);
        } catch (DomainException $e) {
            $this->addError('reopenReason', $e->getMessage());
        }
    }

    public function downloadTemplate(MarksService $marks): BinaryFileResponse
    {
        $sheet = $this->sheet();
        $this->authorize('view', $sheet);

        return Excel::download(
            $marks->templateExport($sheet),
            strtolower($sheet->subject->code.'-'.$sheet->division->name).'-marks.xlsx',
        );
    }

    private function loadGrid(MarkSheet $sheet, MarksService $marks): void
    {
        $this->sheetUpdatedAt = $sheet->updated_at->format('Y-m-d H:i:s.u');
        $existing = Mark::query()->where('mark_sheet_id', $sheet->id)->get()->keyBy('student_id');
        $this->rows = [];

        foreach ($marks->roster($sheet) as $student) {
            /** @var Mark|null $mark */
            $mark = $existing->get($student->id);
            $this->rows[$student->id] = [
                'internal' => $mark?->internal_marks !== null ? (string) $mark->internal_marks : '',
                'external' => $mark?->external_marks !== null ? (string) $mark->external_marks : '',
                'is_absent' => $mark !== null && $mark->is_absent,
            ];
        }
    }

    private function sheet(): MarkSheet
    {
        return MarkSheet::query()
            ->with([
                'exam.academicYear:id,name',
                'subject.course:id,code,department_id',
                'division.course:id,code',
                'division.semester:id,number',
                'submitter:id,name',
                'verifier:id,name',
            ])
            ->findOrFail($this->sheetId);
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    public function render(MarksService $marks): View
    {
        $sheet = $this->sheet();
        $actor = $this->actor();
        $roster = $marks->roster($sheet);
        $missing = $marks->missingRosterStudents($sheet);
        $canEnter = $actor->can('enter', $sheet);
        $canVerify = $actor->can('verify', $sheet);
        $editable = $canEnter
            && $sheet->status->isEditable()
            && in_array($sheet->exam->status, [ExamStatus::MarksEntry, ExamStatus::Verification], true);

        $revisions = MarkRevision::query()
            ->with(['mark.student.user:id,name', 'changer:id,name'])
            ->whereHas('mark', fn ($q) => $q->where('mark_sheet_id', $sheet->id))
            ->latest('id')
            ->limit(50)
            ->get();

        return view('livewire.exams.sheet', [
            'sheet' => $sheet,
            'roster' => $roster,
            'missingIds' => array_map(fn ($s): int => $s->id, $missing),
            'hasExternal' => $sheet->exam->type->producesResult(),
            'editable' => $editable,
            'canEnter' => $canEnter,
            'canVerify' => $canVerify,
            'canReopen' => $canVerify && $sheet->status === MarkStatus::Verified && $sheet->exam->status !== ExamStatus::Published,
            'revisions' => $revisions,
        ])->title('Marks · '.$sheet->subject->code.' · '.$sheet->division->name);
    }
}
