<div class="space-y-4">
    <div class="flex flex-wrap justify-end gap-2">
        @can('fees.structure.view')<x-ui.button variant="secondary" :href="route('fees.structures')" wire:navigate>Fee structures</x-ui.button>@endcan
        @canany(['fees.concession.approve', 'fees.refund.approve'])<x-ui.button variant="secondary" :href="route('fees.approvals')" wire:navigate>Approvals</x-ui.button>@endcanany
        <x-ui.button variant="secondary" :href="route('fees.reports')" wire:navigate>Reports</x-ui.button>
    </div>
    @include('livewire.base.data-table')
</div>
