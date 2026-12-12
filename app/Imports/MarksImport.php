<?php

declare(strict_types=1);

namespace App\Imports;

use App\Enums\ExamStatus;
use App\Models\MarkSheet;
use App\Models\Student;
use App\Models\User;
use App\Services\Exams\GradeCalculator;
use App\Services\Exams\MarksService;
use Closure;

/**
 * Bulk Excel/CSV marks import for one mark sheet (Module 10, §4.2).
 * Enforces the exact same roster, range, decimal and absent rules as manual entry.
 */
final class MarksImport extends BaseImport
{
    public const HEADINGS = ['enrollment_no', 'name', 'internal', 'external', 'absent'];

    /** @var array<string, int>|null lower-cased enrollment_no => student_id */
    private ?array $rosterIds = null;

    private ?bool $hasExternal = null;

    public function __construct(
        private readonly MarkSheet $sheet,
        private readonly User $actor,
        private readonly MarksService $marks,
    ) {}

    public function headings(): array
    {
        return self::HEADINGS;
    }

    public function rules(): array
    {
        $sheet = $this->sheet->loadMissing(['exam', 'subject']);
        $subject = $sheet->subject;
        $hasExternal = $this->hasExternal();

        return [
            'enrollment_no' => [
                'required',
                'string',
                function (string $attr, mixed $value, Closure $fail) use ($sheet): void {
                    if (! in_array($sheet->exam->status, [ExamStatus::MarksEntry, ExamStatus::Verification], true) || ! $sheet->status->isEditable()) {
                        $fail('Mark sheet is not open for editing.');

                        return;
                    }

                    $key = mb_strtolower(trim((string) $value));

                    if (! isset($this->rosterMap()[$key])) {
                        $fail('Enrollment number is unknown or not on this mark sheet roster.');
                    }
                },
            ],
            'absent' => ['required', 'in:Y,N'],
            'internal' => [
                'nullable',
                'regex:/^\d+(\.\d{1,2})?$/',
                function (string $attr, mixed $value, Closure $fail) use ($subject): void {
                    if ($value === null || $value === '') {
                        return;
                    }

                    if (GradeCalculator::toHundredths((string) $value) > $subject->internal_max * 100) {
                        $fail("Internal marks cannot exceed {$subject->internal_max}.");
                    }
                },
            ],
            'external' => [
                'nullable',
                'regex:/^\d+(\.\d{1,2})?$/',
                function (string $attr, mixed $value, Closure $fail) use ($subject, $hasExternal): void {
                    if (! $hasExternal && $value !== null && $value !== '') {
                        $fail('Internal/practical exams cannot have external marks.');

                        return;
                    }

                    if ($value !== null && $value !== '' && GradeCalculator::toHundredths((string) $value) > $subject->external_max * 100) {
                        $fail("External marks cannot exceed {$subject->external_max}.");
                    }
                },
            ],
            '_absent_external_check' => [
                function (string $attr, mixed $value, Closure $fail): void {
                    if ($value === true) {
                        $fail('Absent students cannot have external marks.');
                    }
                },
            ],
            '_completeness_check' => [
                function (string $attr, mixed $value, Closure $fail): void {
                    if ($value === true) {
                        $fail('Provide required marks or mark the student absent.');
                    }
                },
            ],
        ];
    }

    public function prepare(array $row): array
    {
        $row = parent::prepare($row);

        $absentRaw = mb_strtoupper(trim((string) ($row['absent'] ?? 'N')));
        $absent = match ($absentRaw) {
            'Y', 'YES', '1', 'TRUE' => 'Y',
            'N', 'NO', '0', 'FALSE', '' => 'N',
            default => $absentRaw,
        };

        $internal = isset($row['internal']) && $row['internal'] !== '' ? (string) $row['internal'] : null;
        $external = isset($row['external']) && $row['external'] !== '' ? (string) $row['external'] : null;

        $isAbsent = $absent === 'Y';
        $absentWithExternal = $isAbsent && $external !== null;
        $incomplete = ! $isAbsent && ($internal === null || ($this->hasExternal() && $external === null));

        return [
            ...$row,
            'enrollment_no' => trim((string) ($row['enrollment_no'] ?? '')),
            'internal' => $internal,
            'external' => $external,
            'absent' => $absent,
            '_absent_external_check' => $absentWithExternal,
            '_completeness_check' => $incomplete,
        ];
    }

    public function uniqueInFile(): array
    {
        return ['enrollment_no'];
    }

    public function persist(array $row): void
    {
        $key = mb_strtolower((string) $row['enrollment_no']);
        $studentId = $this->rosterMap()[$key];

        $this->marks->saveRow(
            $this->sheet,
            $studentId,
            $row['internal'],
            $row['external'],
            $row['absent'] === 'Y',
            $this->actor,
        );
    }

    /** @return array<string, int> */
    private function rosterMap(): array
    {
        return $this->rosterIds ??= $this->marks->roster($this->sheet)
            ->mapWithKeys(fn (Student $s): array => [mb_strtolower($s->enrollment_no) => $s->id])
            ->all();
    }

    private function hasExternal(): bool
    {
        return $this->hasExternal ??= $this->sheet->loadMissing('exam')->exam->type->producesResult();
    }
}
