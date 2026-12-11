<?php

declare(strict_types=1);

namespace App\Actions\Students;

use RuntimeException;

/** @internal Thrown inside a transaction to roll back a dry run. */
final class DryRunRollback extends RuntimeException {}
