{{-- Skeleton dashboard: real widgets (roadmap 8.4) arrive with their modules. --}}
<div class="space-y-6">
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ($cards as $label => $hint)
            <x-ui.stat-card :label="$label" value="—" :hint="$hint" />
        @endforeach
    </div>
    <x-ui.card>
        <x-ui.empty-state :title="__('Welcome, :name', ['name' => auth()->user()->name])" :description="$welcome" />
    </x-ui.card>
</div>
