<?php

declare(strict_types=1);

namespace App\Livewire\Academic\Forms;

use App\Enums\RoomType;
use App\Models\Room;
use App\Services\Academic\MasterDataService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** @extends MasterDataForm<Room> */
final class RoomForm extends MasterDataForm
{
    public string $name = '';

    public string $type = '';

    public string $capacity = '';

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:50', Rule::unique('rooms', 'name')->ignore($this->recordId())],
            'type' => ['required', Rule::enum(RoomType::class)],
            'capacity' => ['required', 'integer', 'between:1,1000'],
        ];
    }

    public function fillFrom(Model $record): void
    {
        $this->name = $record->name;
        $this->type = $record->type->value;
        $this->capacity = (string) $record->capacity;
    }

    protected function handle(array $validated): Room
    {
        $record = $this->record ?? new Room;

        return app(MasterDataService::class)->save($record, $validated);
    }
}
