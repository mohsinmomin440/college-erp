<?php

declare(strict_types=1);

namespace App\Imports;

/**
 * One importable entity (roadmap 3.4). BulkImportService reads the file,
 * validates every row with rules(), checks in-file duplicates, and calls
 * persist() for valid rows. Subclasses hold no transaction logic.
 */
abstract class BaseImport
{
    /**
     * Required heading row (snake_case, as maatwebsite slugs them).
     *
     * @return list<string>
     */
    abstract public function headings(): array;

    /**
     * Laravel validation rules for one row.
     *
     * @return array<string, mixed>
     */
    abstract public function rules(): array;

    /**
     * Persist one validated row (delegate to a Service).
     *
     * @param  array<string, mixed>  $row
     */
    abstract public function persist(array $row): void;

    /**
     * Normalise a raw row before validation (trim, map codes → ids, parse dates).
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function prepare(array $row): array
    {
        return array_map(fn (mixed $v): mixed => is_string($v) ? trim($v) : $v, $row);
    }

    /**
     * Columns that must be unique within the file (compared case-insensitively).
     *
     * @return list<string>
     */
    public function uniqueInFile(): array
    {
        return [];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [];
    }
}
