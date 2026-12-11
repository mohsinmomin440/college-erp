<?php

declare(strict_types=1);

namespace App\Services\Students;

use App\Exceptions\Domain\DivisionFullException;
use App\Models\Division;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Seat capacity (Module 5: "capacity cannot be exceeded"). Must run inside the
 * caller's transaction: the division row stays locked until it commits, so two
 * approvals for the last seat cannot both pass.
 */
final class DivisionSeatService
{
    /**
     * @throws DivisionFullException
     */
    public function reserve(Division $division, int $seats = 1): Division
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Reserve seats inside a transaction.');
        }

        /** @var Division $locked */
        $locked = Division::query()->with(['course:id,code', 'semester:id,number'])->whereKey($division->getKey())->lockForUpdate()->firstOrFail();
        $free = $locked->capacity - $locked->seatsTaken();

        if ($free < $seats) {
            throw new DivisionFullException(sprintf(
                'Division %s is full (%d of %d seats taken%s).',
                $locked->label(), $locked->capacity - $free, $locked->capacity, $seats > 1 ? ', '.$seats.' needed' : '',
            ));
        }

        return $locked;
    }
}
