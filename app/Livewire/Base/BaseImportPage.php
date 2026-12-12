<?php

declare(strict_types=1);

namespace App\Livewire\Base;

use App\Enums\ImportMode;
use App\Imports\BaseImport;
use App\Models\User;
use App\Services\Core\BulkImportService;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithFileUploads;
use Maatwebsite\Excel\Excel;

/**
 * Shared Excel/CSV import page (roadmap 3.4): upload, dry run, all-or-nothing
 * or partial mode, row errors. A subclass names the import definition, who may
 * use it, and the help shown next to the form.
 */
abstract class BaseImportPage extends Component
{
    use WithFileUploads;

    /** @var UploadedFile|null */
    public $file = null;

    public string $mode = ImportMode::AllOrNothing->value;

    public bool $dryRun = true;

    /** @var array{total: int, imported: int, failed: int, dry_run: bool, aborted: bool, errors: array<int, list<string>>}|null */
    public ?array $result = null;

    abstract protected function authorizeImport(): void;

    abstract protected function definition(User $actor): BaseImport;

    /** @return list<string> */
    abstract protected function headings(): array;

    /** @return list<string> notes about columns (HTML allowed, written by us) */
    abstract protected function notes(): array;

    abstract protected function backRoute(): string;

    protected function backUrl(): string
    {
        return route($this->backRoute());
    }

    abstract protected function pageTitle(): string;

    abstract protected function description(): string;

    abstract protected function successMessage(int $imported): string;

    public function mount(): void
    {
        $this->authorizeImport();
    }

    public function import(BulkImportService $imports): void
    {
        $this->authorizeImport();

        $this->validate([
            'file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:'.(int) config('erp.import.max_file_kb', 2048)],
            'mode' => ['required', Rule::enum(ImportMode::class)],
            'dryRun' => ['boolean'],
        ]);

        /** @var UploadedFile $file */
        $file = $this->file;
        /** @var User $actor */
        $actor = auth()->user();

        $readerType = strtolower($file->getClientOriginalExtension()) === 'xlsx' ? Excel::XLSX : Excel::CSV;
        $result = $imports->run($this->definition($actor), (string) $file->getRealPath(), ImportMode::from($this->mode), $this->dryRun, $readerType);
        $this->result = $result->toArray();

        match (true) {
            $result->dryRun => Toast::info("Dry run: {$result->failed()} of {$result->total} row(s) have errors. Nothing was saved.", $this),
            $result->aborted => Toast::error('Nothing was imported. Fix the rows below and try again.', $this),
            $result->hasErrors() => Toast::warning("Imported {$result->imported} row(s); {$result->failed()} failed.", $this),
            default => Toast::success($this->successMessage($result->imported), $this),
        };
    }

    public function render(): View
    {
        return view('livewire.base.import', [
            'modes' => array_column(array_map(fn (ImportMode $m): array => [$m->value, $m->label()], ImportMode::cases()), 1, 0),
            'headings' => $this->headings(),
            'notes' => $this->notes(),
            'backRoute' => $this->backRoute(),
            'backUrl' => $this->backUrl(),
            'description' => $this->description(),
        ])->title($this->pageTitle());
    }
}
