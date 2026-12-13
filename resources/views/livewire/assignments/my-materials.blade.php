<div class="space-y-4">
    <div class="flex flex-wrap items-end gap-3">
        <div class="w-64">
            <x-form.input name="search" :label="__('Search')" wire:model.live.debounce.300ms="search" :placeholder="__('Search notes or slides...')" />
        </div>
        <div class="w-72">
            <x-form.select name="subject_id" :label="__('Subject')" :options="$subjects" wire:model.live="subject_id" :placeholder="__('All subjects')" />
        </div>
    </div>

    <x-ui.card :padded="false">
        <div class="divide-y divide-slate-100 dark:divide-slate-800">
            @forelse ($materials as $material)
                <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3" wire:key="mat-{{ $material->id }}">
                    <div class="space-y-0.5">
                        <p class="font-medium text-slate-900 dark:text-slate-100">{{ $material->title }}</p>
                        <p class="text-xs text-slate-500">
                            {{ $material->subject->label() }} · {{ $material->academicYear->name }}
                            · {{ $material->uploader->name }}
                            · {{ $material->upload->original_name }} ({{ number_format($material->upload->size / 1024, 1) }} KB)
                        </p>
                        @if ($material->description)
                            <p class="text-xs text-slate-600 dark:text-slate-400">{{ $material->description }}</p>
                        @endif
                    </div>
                    <x-ui.button size="sm" variant="secondary" :href="route('materials.download', $material)">{{ __('Download') }}</x-ui.button>
                </div>
            @empty
                <div class="px-4 py-8 text-center text-sm text-slate-500">
                    {{ __('No study material has been uploaded for your current semester subjects yet.') }}
                </div>
            @endforelse
        </div>
    </x-ui.card>

    {{ $materials->links() }}
</div>
