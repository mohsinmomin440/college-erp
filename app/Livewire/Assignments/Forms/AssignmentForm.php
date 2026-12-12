<?php

declare(strict_types=1);

namespace App\Livewire\Assignments\Forms;

use App\Livewire\Base\BaseForm;
use App\Models\Assignment;
use App\Models\User;
use App\Services\Assignments\AssignmentService;
use Illuminate\Http\UploadedFile;
use Livewire\Attributes\Locked;

final class AssignmentForm extends BaseForm
{
    #[Locked]
    public ?int $assignmentId = null;

    public string $subject_allocation_id = '';

    public string $title = '';

    public string $description = '';

    public string $due_at = '';

    public string $max_marks = '100';

    public bool $allow_late = false;

    /** @var UploadedFile|null */
    public $attachment = null;

    public bool $remove_attachment = false;

    #[Locked]
    public ?string $existingAttachmentName = null;

    #[Locked]
    public bool $hasSubmissions = false;

    public function setAssignment(?Assignment $assignment): void
    {
        $this->resetValidation();
        $this->attachment = null;
        $this->remove_attachment = false;

        if ($assignment === null) {
            $this->assignmentId = null;
            $this->subject_allocation_id = '';
            $this->title = '';
            $this->description = '';
            $this->due_at = now()->addDays(7)->setTime(23, 59)->format('Y-m-d\TH:i');
            $this->max_marks = '100';
            $this->allow_late = false;
            $this->existingAttachmentName = null;
            $this->hasSubmissions = false;

            return;
        }

        $assignment->loadMissing('attachment:id,original_name');

        $this->assignmentId = $assignment->id;
        $this->subject_allocation_id = (string) $assignment->subject_allocation_id;
        $this->title = $assignment->title;
        $this->description = $assignment->description ?? '';
        $this->due_at = $assignment->due_at->format('Y-m-d\TH:i');
        $this->max_marks = (string) $assignment->max_marks;
        $this->allow_late = $assignment->allow_late;
        $this->existingAttachmentName = $assignment->attachment?->original_name;
        $this->hasSubmissions = $assignment->submissions()->exists();
    }

    public function rules(): array
    {
        return [
            'subject_allocation_id' => $this->assignmentId === null
                ? ['required', 'integer', 'exists:subject_allocations,id']
                : ['nullable'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:10000'],
            'due_at' => ['required', 'date'],
            'max_marks' => ['required', 'integer', 'min:1', 'max:1000'],
            'allow_late' => ['boolean'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,doc,docx,zip,jpg,jpeg,png', 'max:10240'],
            'remove_attachment' => ['boolean'],
        ];
    }

    protected function handle(array $validated): Assignment
    {
        /** @var User $actor */
        $actor = auth()->user();
        $service = app(AssignmentService::class);
        $file = $this->attachment instanceof UploadedFile ? $this->attachment : null;

        if ($this->assignmentId === null) {
            $assignment = $service->create($validated, $actor, $file);
        } else {
            $existing = Assignment::query()->findOrFail($this->assignmentId);
            $assignment = $service->update($existing, $validated, $actor, $file, $this->remove_attachment);
        }

        $this->attachment = null;

        return $assignment;
    }

    protected function successMessage(): string
    {
        return $this->assignmentId === null ? 'Assignment created.' : 'Assignment updated.';
    }
}
