<?php

declare(strict_types=1);

namespace App\Livewire\Notices;

use App\Enums\AudienceType;
use App\Enums\RoleName;
use App\Exceptions\Domain\DomainException;
use App\Livewire\Base\BaseDataTable;
use App\Livewire\Base\Table\Column;
use App\Livewire\Base\Table\Filter;
use App\Livewire\Notices\Forms\NoticeForm;
use App\Models\AcademicYear;
use App\Models\Course;
use App\Models\Department;
use App\Models\Division;
use App\Models\Notice;
use App\Models\SubjectAllocation;
use App\Models\User;
use App\Policies\TimetablePolicy;
use App\Services\Notices\NoticeService;
use App\Support\Toast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;
use Livewire\WithFileUploads;
use LogicException;
use Spatie\Permission\Models\Role;

/**
 * Notice management for authors (Admin: all; HOD/Faculty: own authored).
 *
 * @extends BaseDataTable<Notice>
 */
final class NoticeManage extends BaseDataTable
{
    use WithFileUploads;

    public const MODAL = 'notice-form';

    public NoticeForm $form;

    #[Locked]
    public ?int $editingId = null;

    public function mount(): void
    {
        $this->authorize('manage', Notice::class);
        parent::mount();

        if ($this->sortField === '') {
            $this->sortDirection = 'desc';
        }
    }

    public function create(NoticeService $notices): void
    {
        $this->authorize('manage', Notice::class);
        $this->editingId = null;
        $this->form->setNotice(null, $this->actor(), $notices);
        $this->dispatch('open-modal', name: self::MODAL);
    }

    public function edit(int $id, NoticeService $notices): void
    {
        $notice = Notice::query()->findOrFail($id);
        $this->authorize('update', $notice);
        $this->editingId = $notice->id;
        $this->form->setNotice($notice, $this->actor(), $notices);
        $this->dispatch('open-modal', name: self::MODAL);
    }

    public function updatedFormAudienceType(): void
    {
        $this->form->audience_ids = [];
    }

    public function save(): void
    {
        $this->authorize('manage', Notice::class);

        if ($this->editingId !== null) {
            $notice = Notice::query()->findOrFail($this->editingId);
            $this->authorize('update', $notice);

            // If audience wasn't locked, enforce audience permission; if locked, NoticeService also rejects tampering.
            if (! ($notice->publish_at->lte(now()) || $notice->notified_at !== null)) {
                $type = AudienceType::tryFrom($this->form->audience_type);
                abort_if($type === null, 422);
                $this->authorize('targetAudience', [Notice::class, $type, $this->form->audience_ids]);
            }
        } else {
            $type = AudienceType::tryFrom($this->form->audience_type);
            abort_if($type === null, 422);
            $this->authorize('targetAudience', [Notice::class, $type, $this->form->audience_ids]);
        }

        try {
            $this->form->submit();
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);

            return;
        }

        $this->editingId = null;
        $this->dispatch('close-modal', name: self::MODAL);
    }

    public function delete(int $id, NoticeService $notices): void
    {
        $notice = Notice::query()->findOrFail($id);
        $this->authorize('delete', $notice);

        try {
            $notices->delete($notice, $this->actor());
            Toast::success(__('Notice deleted.'), $this);
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);
        }
    }

    protected function query(): Builder
    {
        $actor = $this->actor();
        $isAdmin = $actor->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value]);

        return Notice::query()
            ->when(! $isAdmin, fn (Builder $q) => $q->where('created_by', $actor->getKey()))
            ->with(['creator:id,name', 'attachment:id,original_name'])
            ->withCount('reads');
    }

    protected function columns(): array
    {
        $n = fn (Model $m): Notice => $m instanceof Notice ? $m : throw new LogicException;
        $dt = (string) config('erp.formats.datetime');

        return [
            Column::make('title', __('Title'))->sortable()->searchable(),
            Column::make('audience_type', __('Audience'))->html()->format(fn (Model $m): string => view('partials.badge', [
                'color' => $n($m)->audience_type->color(),
                'text' => $n($m)->audience_type->label(),
            ])->render()),
            Column::make('is_pinned', __('Pinned'))->html()->format(fn (Model $m): string => $n($m)->is_pinned
                ? view('partials.badge', ['color' => 'indigo', 'text' => __('Pinned')])->render()
                : '—'),
            Column::make('publish_at', __('Publish at'))->sortable()->format(fn (Model $m): string => $n($m)->publish_at->translatedFormat($dt)),
            Column::make('expires_at', __('Expires at'))->format(fn (Model $m): string => $n($m)->expires_at?->translatedFormat($dt) ?? '—'),
            Column::make('status', __('Status'))->html()->format(fn (Model $m): string => view('partials.badge', [
                'color' => $n($m)->lifecycleColor(),
                'text' => $n($m)->lifecycleStatus(),
            ])->render()),
            Column::make('reads_count', __('Reads'))->alignRight(),
            Column::make('actions', '')->html()->alignRight()->format(fn (Model $m): string => view('livewire.notices._manage-actions', ['notice' => $n($m)])->render()),
        ];
    }

    protected function filters(): array
    {
        return [
            Filter::make('status', __('Status'), [
                'scheduled' => __('Scheduled'),
                'live' => __('Live'),
                'expired' => __('Expired'),
            ])->using(function (Builder $q, string $value): void {
                $now = now();

                match ($value) {
                    'scheduled' => $q->where('publish_at', '>', $now),
                    'live' => $q->where('publish_at', '<=', $now)->where(fn (Builder $w) => $w->whereNull('expires_at')->orWhere('expires_at', '>', $now)),
                    'expired' => $q->whereNotNull('expires_at')->where('expires_at', '<=', $now),
                    default => null,
                };
            }),
            Filter::make('audience_type', __('Audience'), AudienceType::options()),
        ];
    }

    protected function defaultSort(): string
    {
        return 'publish_at';
    }

    protected function emptyMessage(): string
    {
        return __('No notices created yet.');
    }

    protected function view(): string
    {
        return 'livewire.notices.manage';
    }

    protected function title(): string
    {
        return __('Manage Notices');
    }

    /** @return array<string, mixed> */
    protected function extraViewData(): array
    {
        $actor = $this->actor();
        $notices = app(NoticeService::class);
        $allowedTypes = $notices->allowedAudienceTypes($actor);
        $selectedType = AudienceType::tryFrom($this->form->audience_type) ?? AudienceType::All;

        return [
            'modal' => self::MODAL,
            'editing' => $this->editingId !== null,
            'allowedTypes' => collect($allowedTypes)->mapWithKeys(fn (AudienceType $t): array => [$t->value => $t->label()])->all(),
            'targetOptions' => $this->targetOptionsFor($actor, $selectedType),
        ];
    }

    /** @return array<int|string, string> */
    private function targetOptionsFor(User $actor, AudienceType $type): array
    {
        $isAdmin = $actor->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value]);
        $hodDeptIds = TimetablePolicy::hodDepartmentIds($actor);

        return match ($type) {
            AudienceType::All => [],
            AudienceType::Role => Role::query()->orderBy('name')->pluck('name', 'name')->map(fn (string $r): string => RoleName::tryFrom($r)?->label() ?? $r)->all(),
            AudienceType::Department => Department::query()
                ->where('is_active', true)
                ->when(! $isAdmin, fn (Builder $q) => $q->whereIn('id', $hodDeptIds === [] ? [0] : $hodDeptIds))
                ->orderBy('name')
                ->get(['id', 'name', 'code'])
                ->mapWithKeys(fn (Department $d): array => [$d->id => $d->label()])
                ->all(),
            AudienceType::Course => Course::query()
                ->where('is_active', true)
                ->when(! $isAdmin, fn (Builder $q) => $q->whereIn('department_id', $hodDeptIds === [] ? [0] : $hodDeptIds))
                ->orderBy('code')
                ->get(['id', 'name', 'code'])
                ->mapWithKeys(fn (Course $c): array => [$c->id => $c->label()])
                ->all(),
            AudienceType::Division => $this->divisionOptionsFor($actor, $isAdmin, $hodDeptIds),
        };
    }

    /**
     * @param  list<int>  $hodDeptIds
     * @return array<int, string>
     */
    private function divisionOptionsFor(User $actor, bool $isAdmin, array $hodDeptIds): array
    {
        $yearId = AcademicYear::current()?->id;

        if ($yearId === null) {
            return [];
        }

        if ($isAdmin) {
            return Division::options($yearId, activeOnly: true);
        }

        $facultyId = $actor->faculty()->value('id');
        $allocatedDivIds = $facultyId === null ? [] : SubjectAllocation::query()
            ->where('academic_year_id', $yearId)
            ->where('faculty_id', $facultyId)
            ->pluck('division_id')
            ->all();

        return Division::query()
            ->with(['course:id,code,department_id', 'semester:id,number'])
            ->where('academic_year_id', $yearId)
            ->where('is_active', true)
            ->where(function (Builder $q) use ($hodDeptIds, $allocatedDivIds): void {
                if ($hodDeptIds !== []) {
                    $q->orWhereHas('course', fn (Builder $c) => $c->whereIn('department_id', $hodDeptIds));
                }

                if ($allocatedDivIds !== []) {
                    $q->orWhereIn('id', $allocatedDivIds);
                }

                if ($hodDeptIds === [] && $allocatedDivIds === []) {
                    $q->whereRaw('1 = 0');
                }
            })
            ->orderBy('course_id')
            ->orderBy('semester_id')
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Division $d): array => [$d->id => $d->label()])
            ->all();
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
