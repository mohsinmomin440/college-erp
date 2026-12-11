<div class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div class="w-48"><x-form.date name="date" label="Date" wire:model.live="date" max="{{ today()->toDateString() }}" /></div>
        <p class="text-sm text-slate-500 dark:text-slate-400">{{ $day->format('l, d M Y') }}</p>
    </div>

    @if ($blocker)
        <x-ui.empty-state title="No attendance today" :description="$blocker" />
    @endif

    <x-ui.card title="Lectures" :padded="false">
        <ul class="divide-y divide-slate-100 dark:divide-slate-800">
            @forelse ($lectures as $lecture)
                @php($session = $lecture['session'])
                <li class="flex flex-wrap items-center gap-3 px-4 py-3" wire:key="lec-{{ $lecture['entry']?->id ?? 's'.$session?->id }}">
                    <div class="w-28 text-sm">
                        <p class="font-medium">{{ $lecture['period']->name }}</p>
                        <p class="text-slate-500">{{ $lecture['period']->timeRange() }}</p>
                    </div>
                    <div class="min-w-48 flex-1 text-sm">
                        <p class="font-medium">{{ $lecture['label'] }}</p>
                        <p class="text-slate-500">
                            @if ($lecture['entry']?->room) Room {{ $lecture['entry']->room->name }} @endif
                            @if ($session?->is_extra) · Extra lecture @endif
                            @if ($session && $session->marked_by !== $session->allocation->faculty_id) · Substitution @endif
                        </p>
                    </div>
                    @if ($session?->submitted_at)
                        <x-ui.badge color="emerald">Submitted</x-ui.badge>
                        <x-ui.button size="sm" variant="secondary" :href="route('attendance.session', $session)" wire:navigate>{{ $session->status === App\Enums\SessionStatus::Locked ? 'View' : 'Edit' }}</x-ui.button>
                    @elseif ($session)
                        <x-ui.badge color="amber">Not submitted</x-ui.badge>
                        <x-ui.button size="sm" :href="route('attendance.session', $session)" wire:navigate>Continue</x-ui.button>
                    @elseif ($lecture['entry'] && ! $blocker)
                        <x-ui.button size="sm" wire:click="open({{ $lecture['entry']->id }})" loading="open({{ $lecture['entry']->id }})">Take attendance</x-ui.button>
                    @endif
                </li>
            @empty
                <li class="px-4 py-6 text-center text-sm text-slate-500">No lectures in your timetable for this day.</li>
            @endforelse
        </ul>
    </x-ui.card>

    @unless ($blocker)
        <x-ui.card title="Extra lecture" description="A lecture that is not in the timetable (make-up class).">
            <form wire:submit="openExtra" class="grid gap-4 sm:grid-cols-3 sm:items-end" novalidate>
                <x-form.select name="extra_allocation_id" label="Subject" :options="$allocations" wire:model="extra_allocation_id" required />
                <x-form.select name="extra_period_id" label="Period" :options="$periods" wire:model="extra_period_id" required />
                <x-ui.button type="submit" variant="secondary" loading="openExtra">Start</x-ui.button>
            </form>
        </x-ui.card>
    @endunless
</div>
