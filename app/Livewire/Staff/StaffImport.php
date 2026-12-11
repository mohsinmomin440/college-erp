<?php

declare(strict_types=1);

namespace App\Livewire\Staff;

use App\Enums\ImportMode;
use App\Imports\StaffImport as StaffImportDefinition;
use App\Models\User;
use App\Services\Core\BulkImportService;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithFileUploads;
use Maatwebsite\Excel\Excel;

/** Bulk staff import with row errors, dry run and all-or-nothing/partial modes (Module 4). */
final class StaffImport extends Component
{
    use WithFileUploads;

    /** @var UploadedFile|null */
    public $file = null;

    public string $mode = ImportMode::AllOrNothing->value;

    public bool $dryRun = true;

    /** @var array{total: int, imported: int, failed: int, dry_run: bool, aborted: bool, errors: array<int, list<string>>}|null */
    public ?array $result = null;

    public function mount(): void
    {
        $this->authorize('create', User::class);
    }

    public function import(BulkImportService $imports): void
    {
        $this->authorize('create', User::class);

        $this->validate([
            'file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:'.(int) config('erp.import.max_file_kb', 2048)],
            'mode' => ['required', Rule::enum(ImportMode::class)],
            'dryRun' => ['boolean'],
        ]);

        /** @var UploadedFile $file */
        $file = $this->file;
        /** @var User $actor */
        $actor = auth()->user();

        $definition = app()->make(StaffImportDefinition::class, ['actor' => $actor]);
        $readerType = strtolower($file->getClientOriginalExtension()) === 'xlsx' ? Excel::XLSX : Excel::CSV;

        $result = $imports->run($definition, (string) $file->getRealPath(), ImportMode::from($this->mode), $this->dryRun, $readerType);
        $this->result = $result->toArray();

        match (true) {
            $result->dryRun => Toast::info("Dry run: {$result->failed()} of {$result->total} row(s) have errors. Nothing was saved.", $this),
            $result->aborted => Toast::error('Nothing was imported. Fix the rows below and try again.', $this),
            $result->hasErrors() => Toast::warning("Imported {$result->imported} row(s); {$result->failed()} failed.", $this),
            default => Toast::success("Imported {$result->imported} staff member(s). Invitations are on their way.", $this),
        };
    }

    public function render(): View
    {
        return view('livewire.staff.import', [
            'modes' => array_column(array_map(fn (ImportMode $m): array => [$m->value, $m->label()], ImportMode::cases()), 1, 0),
            'headings' => StaffImportDefinition::HEADINGS,
        ])->title('Import staff');
    }
}
