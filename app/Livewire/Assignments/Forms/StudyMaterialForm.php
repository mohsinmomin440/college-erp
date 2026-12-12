<?php

declare(strict_types=1);

namespace App\Livewire\Assignments\Forms;

use App\Livewire\Base\BaseForm;
use App\Models\StudyMaterial;
use App\Models\User;
use App\Services\Assignments\StudyMaterialService;
use Illuminate\Http\UploadedFile;

final class StudyMaterialForm extends BaseForm
{
    public string $subject_id = '';

    public string $title = '';

    public string $description = '';

    /** @var UploadedFile|null */
    public $file = null;

    public function clearForm(): void
    {
        $this->resetValidation();
        $this->subject_id = '';
        $this->title = '';
        $this->description = '';
        $this->file = null;
    }

    public function rules(): array
    {
        return [
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'file' => ['required', 'file', 'mimes:pdf,doc,docx,ppt,pptx,zip', 'max:20480'],
        ];
    }

    protected function handle(array $validated): StudyMaterial
    {
        /** @var User $actor */
        $actor = auth()->user();
        $uploaded = $this->file;
        assert($uploaded instanceof UploadedFile);

        $material = app(StudyMaterialService::class)->upload($validated, $uploaded, $actor);
        $this->clearForm();

        return $material;
    }

    protected function successMessage(): string
    {
        return 'Study material uploaded.';
    }
}
