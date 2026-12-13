<div class="grid gap-4 sm:grid-cols-2">
    <div class="sm:col-span-2"><x-form.input name="form.name" :label="__('Full name')" wire:model="form.name" required /></div>
    <x-form.input name="form.email" :label="__('Email')" type="email" wire:model="form.email" :hint="__('The set-password invite is sent here.')" />
    <x-form.input name="form.phone" :label="__('Mobile')" wire:model="form.phone" inputmode="tel" />
    <x-form.date name="form.dob" :label="__('Date of birth')" wire:model="form.dob" required />
    <x-form.select name="form.gender" :label="__('Gender')" :options="$genders" wire:model="form.gender" required />
    <x-form.select name="form.category" :label="__('Category')" :options="$categories" wire:model="form.category" required />
    <x-form.select name="form.blood_group" :label="__('Blood group')" :options="$bloodGroups" wire:model="form.blood_group" />
    <div class="sm:col-span-2"><x-form.input name="form.address_line" :label="__('Address')" wire:model="form.address_line" required /></div>
    <x-form.input name="form.city" :label="__('City')" wire:model="form.city" required />
    <x-form.input name="form.state" :label="__('State')" wire:model="form.state" required />
    <x-form.input name="form.pincode" :label="__('PIN code')" wire:model="form.pincode" required inputmode="numeric" />
</div>
