<?php

declare(strict_types=1);

namespace App\Imports;

use Maatwebsite\Excel\Concerns\Import;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/** Reads the first sheet as heading-keyed arrays. */
final class RowReader implements Import, WithHeadingRow {}
