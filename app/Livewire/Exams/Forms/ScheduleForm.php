<?php

declare(strict_types=1);

namespace App\Livewire\Exams\Forms;

use App\Livewire\Base\BaseForm;
use App\Models\Exam;
use App\Models\ExamSchedule;
use App\Services\Exams\ExamScheduleService;
use Illuminate\Validation\Rule;

final class ScheduleForm extends BaseForm
{
    public ?Exam $exam = null;

    public ?ExamSchedule $schedule = null;

    public string $subject_id = '';

    public string $date = '';

    public string $start_time = '10:00';

    public string $end_time = '13:00';

    public string $room_id = '';

    public string $max_marks = '';

    public function setTarget(Exam $exam, ?ExamSchedule $schedule = null): void
    {
        $this->resetValidation();
        $this->exam = $exam;
        $this->schedule = $schedule;

        if ($schedule === null) {
            $this->reset('subject_id', 'room_id', 'max_marks');
            $this->date = $exam->start_date->toDateString();
            $this->start_time = '10:00';
            $this->end_time = '13:00';

            return;
        }

        $this->subject_id = (string) $schedule->subject_id;
        $this->date = $schedule->date->toDateString();
        $this->start_time = substr($schedule->start_time, 0, 5);
        $this->end_time = substr($schedule->end_time, 0, 5);
        $this->room_id = $schedule->room_id !== null ? (string) $schedule->room_id : '';
        $this->max_marks = (string) $schedule->max_marks;
    }

    public function rules(): array
    {
        return [
            'subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')],
            'date' => ['required', 'date'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'room_id' => ['nullable', 'integer', Rule::exists('rooms', 'id')],
            'max_marks' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ];
    }

    protected function handle(array $validated): ExamSchedule
    {
        assert($this->exam !== null);

        return app(ExamScheduleService::class)->save($this->exam, $this->schedule, $validated);
    }

    protected function successMessage(): string
    {
        return $this->schedule === null ? 'Paper added to schedule.' : 'Schedule paper updated.';
    }
}
