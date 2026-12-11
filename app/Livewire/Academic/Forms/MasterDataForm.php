<?php

declare(strict_types=1);

namespace App\Livewire\Academic\Forms;

use App\Livewire\Base\BaseForm;
use Illuminate\Database\Eloquent\Model;

/**
 * Create/edit form object for one Academic Setup record, shown in a modal by
 * MasterDataTable. The record being edited is set per request (never taken from
 * the browser), so rules() can ignore it in unique checks.
 *
 * @template TModel of Model
 */
abstract class MasterDataForm extends BaseForm
{
    /** @var TModel|null */
    protected ?Model $record = null;

    /**
     * Copy the record's values into the public fields (edit).
     *
     * @param  TModel  $record
     */
    abstract public function fillFrom(Model $record): void;

    /** Defaults for a new record (e.g. the year being viewed). */
    public function defaults(): void {}

    /**
     * @param  TModel|null  $record
     */
    public function submitFor(?Model $record): Model
    {
        $this->record = $record;

        /** @var Model $saved */
        $saved = $this->submit();

        return $saved;
    }

    protected function recordId(): ?int
    {
        $key = $this->record?->getKey();

        return $key === null ? null : (int) $key;
    }

    protected function successMessage(): string
    {
        return $this->record === null ? 'Created.' : 'Saved.';
    }

    /** "" → null for optional numeric fields. */
    protected static function nullable(mixed $value): mixed
    {
        return $value === '' ? null : $value;
    }
}
