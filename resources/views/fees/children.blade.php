<x-layouts::app :title="__('Fees')">
    <x-ui.card :title="__('Choose a child')">
        <ul class="divide-y divide-slate-100 dark:divide-slate-800">
            @foreach ($children as $child)
                <li class="flex items-center justify-between py-3">
                    <span>{{ $child->user->name }} <span class="text-sm text-slate-500">{{ $child->enrollment_no }} · {{ $child->division?->label() }}</span></span>
                    <x-ui.button size="sm" :href="route('fees.student', $child)">{{ __('Fees') }}</x-ui.button>
                </li>
            @endforeach
        </ul>
    </x-ui.card>
</x-layouts::app>
