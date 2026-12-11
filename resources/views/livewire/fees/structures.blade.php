<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-slate-500">A student gets the most specific active structure for their course: one for their semester beats "all semesters", one for their category beats "all categories".</p>
        <div class="flex gap-2">
            <x-ui.button variant="secondary" :href="route('fees.heads')" wire:navigate>Fee heads</x-ui.button>
            @can('create', App\Models\FeeStructure::class)
                <x-ui.button :href="route('fees.structures.create')" wire:navigate>New structure</x-ui.button>
            @endcan
        </div>
    </div>
    @include('livewire.base.data-table')

    <x-ui.modal :name="$modal" title="Generate invoices">
        @if ($generating && $preview)
            <p class="text-sm">{{ $generating->name }} — {{ $generating->label() }} · {{ $generating->total()->format() }}</p>
            <ul class="mt-3 space-y-1 text-sm">
                <li><strong>{{ $preview['pending']->count() }}</strong> student(s) will get a new invoice.</li>
                <li><strong>{{ $preview['invoiced'] }}</strong> already have one (left unchanged).</li>
            </ul>
            <p class="mt-3 text-xs text-slate-500">Approved concessions are applied. A due date that has already passed starts today.</p>
        @endif
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">Cancel</x-ui.button>
            <x-ui.button wire:click="generate" loading="generate" :disabled="! $preview || $preview['pending']->isEmpty()">Generate</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
