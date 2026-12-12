<?php

declare(strict_types=1);

namespace App\Livewire\Exams\Forms;

use App\Enums\ExamType;
use App\Livewire\Base\BaseForm;
use App\Models\Exam;
use App\Models\Semester;
use App\Models\User;
use App\Services\Exams\ExamService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class ExamForm extends BaseForm
{
    public ?Exam $exam = null;

    public string $academic_year_id = '';

    public string $semester_id = '';

    public string $name = '';

    public string $type = ExamType::External->value;

    public string $start_date = '';

    public string $end_date = '';

    public function setExam(?Exam $exam, ?int $defaultYearId = null): void
    {
        $this->resetValidation();
        $this->exam = $exam;

        if ($exam === null) {
            $this->reset('semester_id', 'name', 'start_date', 'end_date');
            $this->academic_year_id = $defaultYearId !== null ? (string) $defaultYearId : '';
            $this->type = ExamType::External->value;

            return;
        }

        $this->academic_year_id = (string) $exam->academic_year_id;
        $this->semester_id = (string) $exam->semester_id;
        $this->name = $exam->name;
        $this->type = $exam->type->value;
        $this->start_date = $exam->start_date->toDateString();
        $this->end_date = $exam->end_date->toDateString();
    }

    public function rules(): array
    {
        return [
            'academic_year_id' => ['required', 'integer', Rule::exists('academic_years', 'id')],
            'semester_id' => ['required', 'integer', Rule::exists('semesters', 'id')],
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::enum(ExamType::class)],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
        ];
    }

    protected function handle(array $validated): Exam
    {
        $semester = Semester::query()->findOrFail((int) $validated['semester_id']);
        Gate::authorize('createForSemester', [Exam::class, $semester]);

        /** @var User $actor */
        $actor = auth()->user();

        return app(ExamService::class)->save($this->exam, $validated, $actor);
    }

    protected function successMessage(): string
    {
        return $this->exam === null ? 'Exam created.' : 'Exam updated.';
    }
}
