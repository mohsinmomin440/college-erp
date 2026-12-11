<div>
    @if ($applicationNo !== null)
        <div class="space-y-3 text-center" role="status">
            <p class="text-lg font-semibold text-emerald-700 dark:text-emerald-300">Application received</p>
            <p class="text-sm text-slate-600 dark:text-slate-300">Your application number is</p>
            <p class="text-2xl font-bold tracking-wide">{{ $applicationNo }}</p>
            <p class="text-sm text-slate-500">Keep it for your records. The college will contact you by email after reviewing your documents.</p>
        </div>
    @elseif ($year === null || $courses === [])
        <p class="text-sm text-slate-600 dark:text-slate-300">Admissions are closed at the moment. Please check again later.</p>
    @else
        <form wire:submit="submit" class="space-y-8" novalidate>
            <p class="text-sm text-slate-500 dark:text-slate-400">Academic year {{ $year->name }}. Fields marked * are required.</p>
            @error('form')
                <div class="rounded-lg bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:bg-rose-500/10 dark:text-rose-300" role="alert">{{ $message }}</div>
            @enderror

            <fieldset class="grid gap-4 sm:grid-cols-2">
                <legend class="mb-2 text-base font-semibold">Course</legend>
                <div class="sm:col-span-2"><x-form.select name="course_id" label="Course" :options="$courses" wire:model="course_id" required /></div>
                <x-form.input name="previous_school" label="Previous school / college" wire:model="previous_school" />
                <x-form.input name="previous_marks" label="Previous marks (%)" type="number" step="0.01" min="0" max="100" wire:model="previous_marks" required />
            </fieldset>

            <fieldset class="grid gap-4 sm:grid-cols-2">
                <legend class="mb-2 text-base font-semibold">Applicant</legend>
                <div class="sm:col-span-2"><x-form.input name="name" label="Full name" wire:model="name" required autocomplete="name" /></div>
                <x-form.input name="email" label="Email" type="email" wire:model="email" required autocomplete="email" />
                <x-form.input name="phone" label="Mobile" wire:model="phone" required inputmode="tel" autocomplete="tel" />
                <x-form.date name="dob" label="Date of birth" wire:model="dob" required />
                <x-form.select name="gender" label="Gender" :options="$genders" wire:model="gender" required />
                <x-form.select name="category" label="Category" :options="$categories" wire:model="category" required />
                <x-form.select name="blood_group" label="Blood group" :options="$bloodGroups" wire:model="blood_group" />
                <div class="sm:col-span-2"><x-form.input name="address_line" label="Address" wire:model="address_line" required autocomplete="street-address" /></div>
                <x-form.input name="city" label="City" wire:model="city" required />
                <x-form.input name="state" label="State" wire:model="state" required />
                <x-form.input name="pincode" label="PIN code" wire:model="pincode" required inputmode="numeric" />
            </fieldset>

            <fieldset class="grid gap-4 sm:grid-cols-2">
                <legend class="mb-2 text-base font-semibold">Parent / guardian</legend>
                <x-form.input name="guardian_name" label="Name" wire:model="guardian_name" required />
                <x-form.select name="guardian_relation" label="Relation" :options="$relations" wire:model="guardian_relation" required />
                <x-form.input name="guardian_phone" label="Mobile" wire:model="guardian_phone" required inputmode="tel" hint="The parent logs in with this number." />
                <x-form.input name="guardian_email" label="Email" type="email" wire:model="guardian_email" />
                <x-form.input name="guardian_occupation" label="Occupation" wire:model="guardian_occupation" />
            </fieldset>

            <fieldset class="grid gap-4 sm:grid-cols-2">
                <legend class="mb-2 text-base font-semibold">Documents</legend>
                @foreach ($documentTypes as $type)
                    <x-form.file name="documents.{{ $type->value }}" :label="$type->label()" wire:model="documents.{{ $type->value }}" :required="$type->isRequired()"
                                 accept="{{ collect($type->extensions())->map(fn ($e) => '.'.$e)->implode(',') }}" hint="{{ strtoupper(implode(', ', $type->extensions())) }}, max 2 MB" />
                @endforeach
            </fieldset>

            <div class="hidden" aria-hidden="true">
                <label for="website">Website</label>
                <input id="website" type="text" wire:model="website" tabindex="-1" autocomplete="off">
            </div>

            <div class="flex justify-end">
                <x-ui.button type="submit" loading="submit">Submit application</x-ui.button>
            </div>
        </form>
    @endif
</div>
