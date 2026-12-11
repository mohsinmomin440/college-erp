<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A privately stored file (roadmap 6.1 / 9.5). Read it through
 * UploadService / an authorized route only — never a public URL.
 *
 * @property int $id
 * @property string $disk
 * @property string $path
 * @property string $original_name
 * @property string $mime
 * @property int $size
 * @property int|null $uploaded_by
 */
#[Fillable(['uploadable_type', 'uploadable_id', 'disk', 'path', 'original_name', 'mime', 'size', 'uploaded_by'])]
class Upload extends Model
{
    /** @return MorphTo<Model, $this> */
    public function uploadable(): MorphTo
    {
        return $this->morphTo();
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }
}
