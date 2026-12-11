<x-layouts::app title="Dashboard">
    <x-ui.card>
        <x-ui.empty-state :title="'Welcome, '.auth()->user()->name" description="Your account has no role with a dashboard yet. Contact the college office if you think this is wrong." />
    </x-ui.card>
</x-layouts::app>
