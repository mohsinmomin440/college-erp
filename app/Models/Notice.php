<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\VisibleTo;
use App\Enums\AudienceType;
use App\Models\Concerns\HasAuditTrail;
use App\Services\Notices\NoticeAudience;
use App\Support\SafeMarkdown;
use Database\Factories\NoticeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Notice board announcement (Module 12, Phase 6A).
 *
 * @property int $id
 * @property string $title
 * @property string $body
 * @property AudienceType $audience_type
 * @property list<int|string> $audience_ids
 * @property int|null $attachment_upload_id
 * @property Carbon $publish_at
 * @property Carbon|null $expires_at
 * @property bool $is_pinned
 * @property int $created_by
 * @property Carbon|null $notified_at
 * @property-read Upload|null $attachment
 * @property-read User $creator
 * @property-read Collection<int, NoticeRead> $reads
 *
 * @implements VisibleTo<Notice>
 */
#[Fillable([
    'title', 'body', 'audience_type', 'audience_ids', 'attachment_upload_id',
    'publish_at', 'expires_at', 'is_pinned', 'created_by',
])]
class Notice extends Model implements VisibleTo
{
    /** @use HasFactory<NoticeFactory> */
    use HasAuditTrail, HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'audience_type' => AudienceType::class,
            'audience_ids' => 'array',
            'publish_at' => 'datetime',
            'expires_at' => 'datetime',
            'is_pinned' => 'boolean',
            'notified_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Upload, $this> */
    public function attachment(): BelongsTo
    {
        return $this->belongsTo(Upload::class, 'attachment_upload_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<NoticeRead, $this> */
    public function reads(): HasMany
    {
        return $this->hasMany(NoticeRead::class);
    }

    public function bodyHtml(): string
    {
        return SafeMarkdown::render($this->body);
    }

    public function isPublished(): bool
    {
        return $this->publish_at->lte(now());
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->lte(now());
    }

    public function isLive(): bool
    {
        return $this->isPublished() && ! $this->isExpired();
    }

    public function lifecycleStatus(): string
    {
        if (! $this->isPublished()) {
            return __('Scheduled');
        }

        if ($this->isExpired()) {
            return __('Expired');
        }

        return __('Live');
    }

    public function lifecycleColor(): string
    {
        if (! $this->isPublished()) {
            return 'amber';
        }

        if ($this->isExpired()) {
            return 'slate';
        }

        return 'emerald';
    }

    /**
     * Published (publish_at <= now) and not expired (expires_at is null or > now).
     *
     * @param  Builder<Notice>  $query
     * @return Builder<Notice>
     */
    public function scopeLive(Builder $query): Builder
    {
        $now = now();

        return $query
            ->where('publish_at', '<=', $now)
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now));
    }

    /**
     * Pinned first, then newest publish_at first.
     *
     * @param  Builder<Notice>  $query
     * @return Builder<Notice>
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderByDesc('is_pinned')->orderByDesc('publish_at')->orderByDesc('id');
    }

    /**
     * Notices whose audience matches $user (without Admin/author bypass).
     *
     * @param  Builder<Notice>  $query
     * @return Builder<Notice>
     */
    public function scopeForAudienceOf(Builder $query, User $user): Builder
    {
        return NoticeAudience::constrainNoticesFor($query, $user);
    }

    /**
     * Visibility (Phase 6A §3.2):
     * - Inactive users see nothing.
     * - Admin / Super Admin see every notice (for management).
     * - Author always sees their own.
     * - Everyone else sees live notices whose audience includes them (excluding dropped/passed_out/tc_issued students).
     *
     * @param  Builder<Notice>  $query
     * @return Builder<Notice>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return NoticeAudience::scopeVisibleTo($query, $user);
    }
}
