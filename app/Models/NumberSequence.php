<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Row-locked counter. Only NumberSequenceService may change last_number.
 *
 * @property int $id
 * @property string $key
 * @property string $scope
 * @property int $last_number
 */
final class NumberSequence extends Model
{
    protected $fillable = ['key', 'scope', 'last_number'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_number' => 'integer',
        ];
    }
}
