<?php

declare(strict_types=1);

namespace App\Livewire\Notices\Forms;

use App\Enums\AudienceType;
use App\Livewire\Base\BaseForm;
use App\Models\Notice;
use App\Models\User;
use App\Services\Notices\NoticeService;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;

final class NoticeForm extends BaseForm
{
    #[Locked]
    public ?int $noticeId = null;

    #[Locked]
    public bool $audienceLocked = false;

    public string $title = '';

    public string $body = '';

    public string $audience_type = AudienceType::Division->value;

    /** @var list<string> */
    public array $audience_ids = [];

    public string $publish_at = '';

    public string $expires_at = '';

    public bool $is_pinned = false;

    /** @var UploadedFile|null */
    public $attachment = null;

    public bool $remove_attachment = false;

    #[Locked]
    public ?string $existingAttachmentName = null;

    public function setNotice(?Notice $notice, User $actor, NoticeService $notices): void
    {
        $this->resetValidation();
        $this->attachment = null;
        $this->remove_attachment = false;

        if ($notice === null) {
            $allowed = $notices->allowedAudienceTypes($actor);
            $defaultType = in_array(AudienceType::All, $allowed, true)
                ? AudienceType::All
                : ($allowed[0] ?? AudienceType::Division);

            $this->noticeId = null;
            $this->audienceLocked = false;
            $this->title = '';
            $this->body = '';
            $this->audience_type = $defaultType->value;
            $this->audience_ids = [];
            $this->publish_at = now()->format('Y-m-d\TH:i');
            $this->expires_at = '';
            $this->is_pinned = false;
            $this->existingAttachmentName = null;

            return;
        }

        $notice->loadMissing('attachment:id,original_name');

        $this->noticeId = $notice->id;
        $this->audienceLocked = $notice->publish_at->lte(now()) || $notice->notified_at !== null;
        $this->title = $notice->title;
        $this->body = $notice->body;
        $this->audience_type = $notice->audience_type->value;
        $this->audience_ids = array_map('strval', $notice->audience_ids);
        $this->publish_at = $notice->publish_at->format('Y-m-d\TH:i');
        $this->expires_at = $notice->expires_at?->format('Y-m-d\TH:i') ?? '';
        $this->is_pinned = $notice->is_pinned;
        $this->existingAttachmentName = $notice->attachment?->original_name;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:10000'],
            'audience_type' => ['required', Rule::enum(AudienceType::class)],
            'audience_ids' => ['array'],
            'audience_ids.*' => ['string'],
            'publish_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after:publish_at'],
            'is_pinned' => ['boolean'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:10240'],
            'remove_attachment' => ['boolean'],
        ];
    }

    protected function handle(array $validated): mixed
    {
        /** @var User $actor */
        $actor = auth()->user();
        $service = app(NoticeService::class);
        $attachment = $this->attachment instanceof UploadedFile ? $this->attachment : null;

        if ($this->noticeId !== null) {
            $notice = Notice::query()->findOrFail($this->noticeId);

            if ($this->audienceLocked) {
                $validated['audience_type'] = $notice->audience_type->value;
                $validated['audience_ids'] = $notice->audience_ids;
            }

            return $service->update($notice, $validated, $actor, $attachment, $this->remove_attachment);
        }

        return $service->create($validated, $actor, $attachment);
    }

    protected function successMessage(): string
    {
        return $this->noticeId === null ? 'Notice published / scheduled.' : 'Notice updated.';
    }
}
