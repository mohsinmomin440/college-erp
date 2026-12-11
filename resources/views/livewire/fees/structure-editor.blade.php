<form wire:submit="save" class="space-y-6" novalidate>
    @error('form')<div class="rounded-lg bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:bg-rose-500/10 dark:text-rose-300" role="alert">{{ $message }}</div>@enderror
    @if ($invoiced)
        <div class="rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:bg-amber-500/10 dark:text-amber-300">Invoices were generated from this structure. Changes apply to new invoices only; existing invoices keep their amounts. The fine policy applies to all unpaid installments from the next fine run.</div>
    @endif

    <x-ui.card title="Applies to">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-form.select name="academic_year_id" label="Academic year" :options="$years" wire:model="academic_year_id" required />
            <x-form.select name="course_id" label="Course" :options="$courses" wire:model.live="course_id" required />
            <x-form.select name="semester_id" label="Semester" :options="$semesters" wire:model="semester_id" placeholder="All semesters" />
            <x-form.select name="category" label="Category" :options="$categories" wire:model="category" placeholder="All categories" />
        </div>
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            <x-form.input name="name" label="Name" wire:model="name" placeholder="BCA Sem 1 fees 2026-27" required />
            <label class="flex items-center gap-2 self-end pb-2 text-sm"><input type="checkbox" wire:model="is_active" class="rounded border-slate-300 text-indigo-600"> Active</label>
        </div>
    </x-ui.card>

    <x-ui.card title="Fee heads" :description="'Total: '.$total->format()">
        <div class="space-y-3">
            @foreach ($items as $i => $item)
                <div class="flex items-end gap-3" wire:key="item-{{ $i }}">
                    <div class="flex-1"><x-form.select name="items.{{ $i }}.fee_head_id" label="Head" :options="$heads" wire:model="items.{{ $i }}.fee_head_id" required /></div>
                    <div class="w-40"><x-form.input name="items.{{ $i }}.amount" label="Amount (₹)" inputmode="decimal" wire:model.blur="items.{{ $i }}.amount" required /></div>
                    @if (count($items) > 1)<x-ui.button variant="secondary" size="sm" wire:click="removeItem({{ $i }})" aria-label="Remove head">✕</x-ui.button>@endif
                </div>
            @endforeach
            <x-ui.button variant="secondary" size="sm" wire:click="addItem">Add head</x-ui.button>
        </div>
    </x-ui.card>

    <x-ui.card title="Installments" :description="'Shares add up to '.$shareTotal.'% (must be 100%). Due dates in order, inside the year.'">
        <div class="space-y-3">
            @foreach ($installments as $i => $installment)
                <div class="flex items-end gap-3" wire:key="inst-{{ $i }}">
                    <span class="pb-2 text-sm text-slate-500">#{{ $i + 1 }}</span>
                    <div class="w-32"><x-form.input name="installments.{{ $i }}.percent" label="Share (%)" inputmode="decimal" wire:model.blur="installments.{{ $i }}.percent" required /></div>
                    <div class="w-48"><x-form.date name="installments.{{ $i }}.due_date" label="Due date" wire:model="installments.{{ $i }}.due_date" required /></div>
                    @if (count($installments) > 1)<x-ui.button variant="secondary" size="sm" wire:click="removeInstallment({{ $i }})" aria-label="Remove installment">✕</x-ui.button>@endif
                </div>
            @endforeach
            <x-ui.button variant="secondary" size="sm" wire:click="addInstallment">Add installment</x-ui.button>
        </div>
    </x-ui.card>

    <x-ui.card title="Late fine" description="fine = min(maximum, (days overdue − grace days) × fine per day), per installment. Paying on the due date is not late.">
        <div class="grid gap-4 sm:grid-cols-3">
            <x-form.input name="fine_per_day" label="Fine per day (₹)" inputmode="decimal" wire:model="fine_per_day" required />
            <x-form.input name="grace_days" label="Grace days" type="number" min="0" wire:model="grace_days" required />
            <x-form.input name="max_fine" label="Maximum fine (₹)" inputmode="decimal" wire:model="max_fine" required />
        </div>
    </x-ui.card>

    <div class="flex justify-end gap-2">
        <x-ui.button variant="secondary" :href="route('fees.structures')" wire:navigate>Back</x-ui.button>
        @if ($canEdit)<x-ui.button type="submit" loading="save">Save</x-ui.button>@endif
    </div>
</form>
