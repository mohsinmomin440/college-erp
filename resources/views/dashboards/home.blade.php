<x-layouts::app :title="__('Dashboard')">
    <x-ui.card>
        <x-ui.empty-state :title="__('Welcome, :name', ['name' => auth()->user()->name])" :description="__('Your account has no role with a dashboard yet. Contact the college office if you think this is wrong.')" />
    </x-ui.card>
</x-layouts::app>
