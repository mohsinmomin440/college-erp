<?php

declare(strict_types=1);

namespace App\Services\Notices;

use App\Enums\AudienceType;
use App\Enums\RoleName;
use App\Exceptions\Domain\NoticeException;
use App\Jobs\PublishNoticesJob;
use App\Models\Course;
use App\Models\Department;
use App\Models\Division;
use App\Models\Notice;
use App\Models\NoticeRead;
use App\Models\Upload;
use App\Models\User;
use App\Notifications\NoticePostedNotification;
use App\Policies\NoticePolicy;
use App\Policies\TimetablePolicy;
use App\Services\Core\UploadService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Throwable;

/**
 * Notice creation, editing, soft-deletion, read tracking, and audience validation (Module 12 / 6A).
 */
final class NoticeService
{
    private const MAX_TITLE = 200;

    private const MAX_BODY = 10000;

    public function __construct(
        private readonly UploadService $uploads,
        private readonly NoticePolicy $policy,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws NoticeException
     */
    public function create(array $data, User $actor, ?UploadedFile $attachment = null): Notice
    {
        $normalized = $this->preparePayload($data, $actor);

        $stored = null;

        try {
            $notice = DB::transaction(function () use ($normalized, $actor, $attachment, &$stored): Notice {
                $notice = Notice::query()->create([
                    ...$normalized,
                    'created_by' => $actor->getKey(),
                ]);

                if ($attachment !== null) {
                    $stored = $this->uploads->store($attachment, 'notices/'.$notice->id, $notice, $actor->getKey());
                    $notice->forceFill(['attachment_upload_id' => $stored->id])->save();
                }

                return $notice;
            });
        } catch (Throwable $e) {
            if ($stored !== null) {
                $this->uploads->deleteFiles($stored);
            }

            throw $e;
        }

        if ($notice->publish_at->lte(now()) && ! $notice->isExpired()) {
            PublishNoticesJob::dispatch()->afterCommit();
        }

        return $notice->refresh();
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws NoticeException
     */
    public function update(Notice $notice, array $data, User $actor, ?UploadedFile $attachment = null, bool $removeAttachment = false): Notice
    {
        if (! $this->policy->update($actor, $notice)) {
            throw new NoticeException('You are not allowed to edit this notice.');
        }

        $normalized = $this->preparePayload($data, $actor);
        $wasPublished = $notice->publish_at->lte(now()) || $notice->notified_at !== null;

        if ($wasPublished && ! $this->audienceMatches($notice, $normalized['audience_type'], $normalized['audience_ids'])) {
            throw new NoticeException('Audience cannot be changed after a notice has been published.');
        }

        $stored = null;
        $oldUpload = null;

        try {
            $updated = DB::transaction(function () use ($notice, $normalized, $actor, $attachment, $removeAttachment, &$stored, &$oldUpload): Notice {
                /** @var Notice $locked */
                $locked = Notice::query()->with('attachment')->whereKey($notice->getKey())->lockForUpdate()->firstOrFail();

                if ($attachment !== null) {
                    $stored = $this->uploads->store($attachment, 'notices/'.$locked->id, $locked, $actor->getKey());
                    $oldUpload = $locked->attachment;
                    $normalized['attachment_upload_id'] = $stored->id;
                } elseif ($removeAttachment && $locked->attachment_upload_id !== null) {
                    $oldUpload = $locked->attachment;
                    $normalized['attachment_upload_id'] = null;
                }

                $locked->forceFill($normalized)->save();

                return $locked;
            });
        } catch (Throwable $e) {
            if ($stored !== null) {
                $this->uploads->deleteFiles($stored);
            }

            throw $e;
        }

        if ($oldUpload instanceof Upload) {
            $this->uploads->deleteFiles($oldUpload);
            $oldUpload->delete();
        }

        if ($updated->notified_at === null && $updated->publish_at->lte(now()) && ! $updated->isExpired()) {
            PublishNoticesJob::dispatch()->afterCommit();
        }

        return $updated->refresh();
    }

    /**
     * @throws NoticeException
     */
    public function delete(Notice $notice, User $actor): void
    {
        if (! $this->policy->delete($actor, $notice)) {
            throw new NoticeException('You are not allowed to delete this notice.');
        }

        DB::transaction(fn () => $notice->delete());
    }

    public function markRead(Notice $notice, User $user): void
    {
        NoticeRead::query()->insertOrIgnore([
            'notice_id' => $notice->getKey(),
            'user_id' => $user->getKey(),
            'read_at' => now(),
        ]);

        $user->unreadNotifications()
            ->where('type', NoticePostedNotification::class)
            ->where('data->notice_id', $notice->getKey())
            ->update(['read_at' => now()]);
    }

    public function markAllRead(User $user): void
    {
        if (! $user->can('notices.view')) {
            return;
        }

        $unreadIds = Notice::query()
            ->live()
            ->forAudienceOf($user)
            ->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $user->getKey()))
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        if ($unreadIds !== []) {
            $now = now();
            $rows = array_map(fn (int $noticeId): array => [
                'notice_id' => $noticeId,
                'user_id' => $user->getKey(),
                'read_at' => $now,
            ], $unreadIds);

            NoticeRead::query()->insertOrIgnore($rows);
        }

        $user->unreadNotifications()
            ->where('type', NoticePostedNotification::class)
            ->update(['read_at' => now()]);
    }

    /** @return list<AudienceType> */
    public function allowedAudienceTypes(User $actor): array
    {
        if (! $this->policy->manage($actor)) {
            return [];
        }

        if ($actor->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            return AudienceType::cases();
        }

        if (app(TimetablePolicy::class)::hodDepartmentIds($actor) !== []) {
            return [AudienceType::Department, AudienceType::Course, AudienceType::Division];
        }

        if ($actor->hasRole(RoleName::Faculty->value)) {
            return [AudienceType::Division];
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{
     *     title: string,
     *     body: string,
     *     audience_type: AudienceType,
     *     audience_ids: list<int|string>,
     *     publish_at: Carbon,
     *     expires_at: Carbon|null,
     *     is_pinned: bool,
     * }
     *
     * @throws NoticeException
     */
    private function preparePayload(array $data, User $actor): array
    {
        if (! $this->policy->manage($actor)) {
            throw new NoticeException('You do not have permission to manage notices.');
        }

        $title = trim((string) ($data['title'] ?? ''));

        if ($title === '' || mb_strlen($title) > self::MAX_TITLE) {
            throw new NoticeException('Notice title must be between 1 and '.self::MAX_TITLE.' characters.');
        }

        $body = trim((string) ($data['body'] ?? ''));

        if ($body === '' || mb_strlen($body) > self::MAX_BODY) {
            throw new NoticeException('Notice body must be between 1 and '.self::MAX_BODY.' characters.');
        }

        $rawType = $data['audience_type'] ?? null;
        $type = $rawType instanceof AudienceType ? $rawType : AudienceType::tryFrom((string) $rawType);

        if ($type === null) {
            throw new NoticeException('Invalid notice audience type.');
        }

        /** @var list<mixed> $rawIds */
        $rawIds = is_array($data['audience_ids'] ?? null) ? $data['audience_ids'] : [];
        $ids = $this->validateAndNormalizeAudienceIds($type, $rawIds);

        if (! $this->policy->targetAudience($actor, $type, $ids)) {
            throw new NoticeException('You are not allowed to post notices to the selected audience.');
        }

        $publishAt = isset($data['publish_at']) && trim((string) $data['publish_at']) !== ''
            ? Carbon::parse((string) $data['publish_at'])
            : now();

        $expiresAt = isset($data['expires_at']) && trim((string) $data['expires_at']) !== ''
            ? Carbon::parse((string) $data['expires_at'])
            : null;

        if ($expiresAt !== null && $expiresAt->lte($publishAt)) {
            throw new NoticeException('Expiry date/time must be after the publish date/time.');
        }

        return [
            'title' => $title,
            'body' => $body,
            'audience_type' => $type,
            'audience_ids' => $ids,
            'publish_at' => $publishAt,
            'expires_at' => $expiresAt,
            'is_pinned' => (bool) ($data['is_pinned'] ?? false),
        ];
    }

    /**
     * @param  list<mixed>  $rawIds
     * @return list<int|string>
     *
     * @throws NoticeException
     */
    private function validateAndNormalizeAudienceIds(AudienceType $type, array $rawIds): array
    {
        if ($type === AudienceType::All) {
            return [];
        }

        if ($type === AudienceType::Role) {
            $roles = array_values(array_unique(array_filter(array_map('strval', $rawIds), fn (string $v): bool => $v !== '')));

            if ($roles === []) {
                throw new NoticeException('Select at least one role for the notice audience.');
            }

            $existing = Role::query()->whereIn('name', $roles)->pluck('name')->map(fn ($r): string => (string) $r)->all();

            if (count($existing) !== count($roles)) {
                throw new NoticeException('One or more selected roles do not exist.');
            }

            sort($roles);

            return $roles;
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $rawIds), fn (int $v): bool => $v > 0)));

        if ($ids === []) {
            throw new NoticeException('Select at least one target for the notice audience.');
        }

        $existingCount = match ($type) {
            AudienceType::Department => Department::query()->whereIn('id', $ids)->count(),
            AudienceType::Course => Course::query()->whereIn('id', $ids)->count(),
            AudienceType::Division => Division::query()->whereIn('id', $ids)->count(),
        };

        if ($existingCount !== count($ids)) {
            throw new NoticeException('One or more selected audience targets do not exist.');
        }

        sort($ids);

        return $ids;
    }

    /**
     * @param  list<int|string>  $newIds
     */
    private function audienceMatches(Notice $notice, AudienceType $newType, array $newIds): bool
    {
        if ($notice->audience_type !== $newType) {
            return false;
        }

        $oldIds = $notice->audience_ids;
        $normalize = static function (array $vals) use ($newType): array {
            $mapped = $newType === AudienceType::Role
                ? array_values(array_unique(array_map('strval', $vals)))
                : array_values(array_unique(array_map('intval', $vals)));
            sort($mapped);

            return $mapped;
        };

        return $normalize($oldIds) === $normalize($newIds);
    }
}
