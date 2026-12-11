<?php

declare(strict_types=1);

namespace App\Services\Core;

use App\DTOs\ImportResult;
use App\Enums\ImportMode;
use App\Exceptions\Domain\DomainException;
use App\Imports\BaseImport;
use App\Imports\RowReader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/**
 * Validates every row, collects row errors, supports dry-run and two modes
 * (Module 4): all-or-nothing (one transaction, nothing saved if any row fails)
 * or partial (each valid row saved on its own, failures reported).
 */
final class BulkImportService
{
    public function run(BaseImport $import, string $path, ImportMode $mode, bool $dryRun = false, ?string $readerType = null): ImportResult
    {
        $rows = $this->read($path, $readerType);

        if ($rows === null) {
            return new ImportResult(0, 0, [1 => ['The file could not be read. Upload a valid .xlsx or .csv file.']], $dryRun, true);
        }

        $missing = $this->missingHeadings($import, $rows);

        if ($missing !== []) {
            return new ImportResult(0, 0, [1 => ['Missing column(s): '.implode(', ', $missing)]], $dryRun, true);
        }

        $max = (int) config('erp.import.max_rows', 1000);

        if (count($rows) > $max) {
            return new ImportResult(count($rows), 0, [1 => ["The file has more than {$max} rows. Split it into smaller files."]], $dryRun, true);
        }

        [$valid, $errors] = $this->validate($import, $rows);
        $total = count($rows);

        if ($dryRun || ($mode === ImportMode::AllOrNothing && $errors !== [])) {
            return new ImportResult($total, 0, $errors, $dryRun, aborted: ! $dryRun);
        }

        return $mode === ImportMode::AllOrNothing
            ? $this->persistAll($import, $valid, $total)
            : $this->persistEach($import, $valid, $errors, $total);
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    private function read(string $path, ?string $readerType): ?array
    {
        try {
            /** @var array<int, array<int, array<string, mixed>>> $sheets */
            $sheets = Excel::toArray(new RowReader, $path, null, $readerType);
        } catch (Throwable) {
            return null;
        }

        $rows = $sheets[0] ?? [];

        // Drop fully empty rows (trailing blank lines in spreadsheets).
        return array_values(array_filter(
            $rows,
            fn (array $row): bool => array_filter($row, fn (mixed $v): bool => $v !== null && $v !== '') !== [],
        ));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<string>
     */
    private function missingHeadings(BaseImport $import, array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        return array_values(array_diff($import->headings(), array_keys($rows[0])));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, list<string>>}
     */
    private function validate(BaseImport $import, array $rows): array
    {
        $valid = [];
        $errors = [];
        $seen = [];

        foreach ($rows as $index => $raw) {
            $line = $index + 2; // + heading row, 1-based
            $row = $import->prepare($raw);
            $validator = Validator::make($row, $import->rules(), $import->messages(), $import->attributes());
            $messages = $validator->errors()->all();

            foreach ($import->uniqueInFile() as $column) {
                $value = mb_strtolower(trim((string) ($row[$column] ?? '')));

                if ($value === '') {
                    continue;
                }

                if (isset($seen[$column][$value])) {
                    $messages[] = "Duplicate {$column} in file (same as row {$seen[$column][$value]}).";
                } else {
                    $seen[$column][$value] = $line;
                }
            }

            if ($messages === []) {
                $valid[$line] = $validator->validated() + $row;
            } else {
                $errors[$line] = array_values($messages);
            }
        }

        return [$valid, $errors];
    }

    /**
     * @param  array<int, array<string, mixed>>  $valid
     */
    private function persistAll(BaseImport $import, array $valid, int $total): ImportResult
    {
        $line = 0;

        try {
            DB::transaction(function () use ($import, $valid, &$line): void {
                foreach ($valid as $line => $row) {
                    $import->persist($row);
                }
            });
        } catch (Throwable $e) {
            report($e);

            return new ImportResult($total, 0, [$line => ['Could not be saved: '.$this->safeMessage($e)]], false, true);
        }

        return new ImportResult($total, count($valid), [], false);
    }

    /**
     * @param  array<int, array<string, mixed>>  $valid
     * @param  array<int, list<string>>  $errors
     */
    private function persistEach(BaseImport $import, array $valid, array $errors, int $total): ImportResult
    {
        $imported = 0;

        foreach ($valid as $line => $row) {
            try {
                DB::transaction(fn () => $import->persist($row));
                $imported++;
            } catch (Throwable $e) {
                report($e);
                $errors[$line] = ['Could not be saved: '.$this->safeMessage($e)];
            }
        }

        ksort($errors);

        return new ImportResult($total, $imported, $errors, false);
    }

    private function safeMessage(Throwable $e): string
    {
        return $e instanceof DomainException || $e instanceof InvalidArgumentException
            ? $e->getMessage()
            : 'unexpected error (logged).';
    }
}
