<div class="space-y-4">
    <a href="{{ route('academic.index') }}" wire:navigate class="text-xs font-medium text-indigo-600 hover:underline">← Academic Setup</a>
    <x-ui.card title="Copy one year's setup into another"
               description="Copies active divisions, their batches and their subject allocations. Anything that already exists in the target year is kept as it is, so running it twice is safe. Allocations of inactive subjects or faculty are skipped.">
        <form wire:submit="preview" class="space-y-4" novalidate>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.select name="from_year_id" label="Copy from" :options="$years" wire:model.live="from_year_id" required />
                <x-form.select name="to_year_id" label="Copy into" :options="$years" wire:model.live="to_year_id" required />
            </div>
            <div class="flex flex-wrap justify-end gap-2">
                <x-ui.button type="submit" variant="secondary" loading="preview">Preview</x-ui.button>
                @if ($result !== null && $result['dryRun'])
                    <x-ui.button wire:click="cloneYear" loading="cloneYear" wire:confirm="Copy the setup now?">Clone year</x-ui.button>
                @endif
            </div>
        </form>
    </x-ui.card>

    @if ($result !== null)
        <x-ui.card :title="$result['dryRun'] ? 'Preview — nothing has been changed yet' : 'Done'">
            <dl class="grid gap-4 text-sm sm:grid-cols-3">
                @foreach ([
                    'divisionsCreated' => 'Divisions to create', 'divisionsExisting' => 'Divisions already there',
                    'batchesCreated' => 'Batches to create', 'allocationsCreated' => 'Allocations to create',
                    'allocationsExisting' => 'Allocations already there', 'allocationsSkipped' => 'Allocations skipped (inactive)',
                ] as $key => $label)
                    <div>
                        <dt class="text-slate-500 dark:text-slate-400">{{ $result['dryRun'] ? $label : str_replace(' to create', ' created', $label) }}</dt>
                        <dd class="text-lg font-semibold tabular-nums">{{ $result[$key] }}</dd>
                    </div>
                @endforeach
            </dl>
        </x-ui.card>
    @endif
</div>
