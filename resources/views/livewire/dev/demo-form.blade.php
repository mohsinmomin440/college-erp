<form wire:submit="save" class="space-y-4" novalidate>
    <div class="grid gap-4 sm:grid-cols-2">
        <x-form.input name="form.name" label="Full name" wire:model="form.name" required />
        <x-form.input name="form.email" label="Email" type="email" wire:model="form.email" required hint="Used for the invite link." />
        <x-form.select name="form.role" label="Role" :options="['faculty' => 'Faculty', 'accountant' => 'Accountant']" wire:model="form.role" required />
        <x-form.date name="form.joined_on" label="Joined on" wire:model="form.joined_on" />
    </div>
    <x-form.textarea name="form.notes" label="Notes" wire:model="form.notes" />
    <x-form.file name="photo" label="Photo" hint="JPG/PNG, max 2 MB (demo only)." />
    <div class="sticky bottom-0 flex justify-end gap-2 border-t border-slate-200 bg-white/90 py-3 backdrop-blur dark:border-slate-800 dark:bg-slate-900/90">
        <x-ui.button variant="secondary" wire:click="$refresh">Cancel</x-ui.button>
        <x-ui.button type="submit" loading="save">Save</x-ui.button>
    </div>
</form>
