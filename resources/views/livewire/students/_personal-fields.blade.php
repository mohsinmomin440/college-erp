<div class="grid gap-4 sm:grid-cols-2">
    <div class="sm:col-span-2"><x-form.input name="form.name" label="Full name" wire:model="form.name" required /></div>
    <x-form.input name="form.email" label="Email" type="email" wire:model="form.email" hint="The set-password invite is sent here." />
    <x-form.input name="form.phone" label="Mobile" wire:model="form.phone" inputmode="tel" />
    <x-form.date name="form.dob" label="Date of birth" wire:model="form.dob" required />
    <x-form.select name="form.gender" label="Gender" :options="$genders" wire:model="form.gender" required />
    <x-form.select name="form.category" label="Category" :options="$categories" wire:model="form.category" required />
    <x-form.select name="form.blood_group" label="Blood group" :options="$bloodGroups" wire:model="form.blood_group" />
    <div class="sm:col-span-2"><x-form.input name="form.address_line" label="Address" wire:model="form.address_line" required /></div>
    <x-form.input name="form.city" label="City" wire:model="form.city" required />
    <x-form.input name="form.state" label="State" wire:model="form.state" required />
    <x-form.input name="form.pincode" label="PIN code" wire:model="form.pincode" required inputmode="numeric" />
</div>
