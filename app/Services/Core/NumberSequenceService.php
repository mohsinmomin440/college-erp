<?php

declare(strict_types=1);

namespace App\Services\Core;

use App\Models\NumberSequence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Gap-free, collision-free document numbers (enrollment, receipt, certificate).
 * The counter row is locked with SELECT ... FOR UPDATE, so concurrent callers
 * are serialized. When called inside an outer transaction the lock is held
 * until that transaction commits, and a rollback also rolls the number back.
 */
final class NumberSequenceService
{
    public function next(string $key, string $scope): int
    {
        if ($key === '' || $scope === '') {
            throw new InvalidArgumentException('Sequence key and scope are required.');
        }

        return DB::transaction(function () use ($key, $scope): int {
            // Make sure the row exists without racing on create (unique key, scope).
            NumberSequence::query()->insertOrIgnore([
                'key' => $key,
                'scope' => $scope,
                'last_number' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            /** @var NumberSequence $sequence */
            $sequence = NumberSequence::query()
                ->where('key', $key)
                ->where('scope', $scope)
                ->lockForUpdate()
                ->firstOrFail();

            $sequence->last_number++;
            $sequence->save();

            return $sequence->last_number;
        });
    }

    /**
     * Next number formatted as "<scope>-<zero padded>", e.g. "ENR-2026-CS-0007".
     */
    public function nextFormatted(string $key, string $scope, ?int $padding = null): string
    {
        $padding ??= (int) config('erp.formats.sequence_padding', 4);

        return $scope.'-'.str_pad((string) $this->next($key, $scope), $padding, '0', STR_PAD_LEFT);
    }

    /** Last issued number without incrementing (0 if none). */
    public function current(string $key, string $scope): int
    {
        return (int) NumberSequence::query()
            ->where('key', $key)
            ->where('scope', $scope)
            ->value('last_number');
    }
}
