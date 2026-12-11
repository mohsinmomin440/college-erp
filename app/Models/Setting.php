<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Admin-editable override of a config/erp.php value. Read through SettingsService.
 *
 * @property int $id
 * @property string $key
 * @property mixed $value
 * @property string $group
 */
final class Setting extends Model
{
    protected $fillable = ['key', 'value', 'group'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'json',
        ];
    }
}
