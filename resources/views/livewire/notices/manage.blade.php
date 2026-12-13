<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-slate-500 dark:text-slate-400">{{ __('Create, schedule, pin, and manage notices for your allowed audience.') }}</p>
        <div class="flex items-center gap-2">
            @can('notices.view')
                <x-ui.button variant="secondary" :href="route('notices.index')">{{ __('Notice board') }}</x-ui.button>
            @endcan
            <x-ui.button wire:click="create" loading="create">{{ __('New notice') }}</x-ui.button>
        </div>
    </div>

    @include('livewire.base.data-table')

    <x-ui.modal :name="$modal" :title="$editing ? __('Edit notice') : __('New notice')" max-width="2xl">
        <form wire:submit="save" class="space-y-4" novalidate>
            <x-form.input name="form.title" :label="__('Title')" wire:model="form.title" maxlength="200" required />

            <x-form.textarea name="form.body" :label="__('Message (Markdown supported)')" wire:model="form.body" rows="6" :hint="__('Raw HTML is stripped automatically for security.')" required />

            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.select name="form.audience_type" :label="__('Audience')" :options="$allowedTypes" :placeholder="null"
                               wire:model.live="form.audience_type" :disabled="$form->audienceLocked" required />

                <div class="flex items-end pb-2">
                    <label class="inline-flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                        <input type="checkbox" wire:model="form.is_pinned" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-600">
                        {{ __('Pin to top of notice board') }}
                    </label>
                </div>
            </div>

            @if ($form->audienceLocked)
                <p class="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:bg-amber-500/10 dark:text-amber-300">
                    {{ __('Audience cannot be changed after a notice has been published.') }}
                </p>
            @endif

            @if ($form->audience_type !== App\Enums\AudienceType::All->value)
                <div>
                    <p class="mb-1.5 text-sm font-medium text-slate-700 dark:text-slate-300">{{ __('Target recipients') }}</p>
                    @if ($targetOptions === [])
                        <p class="text-sm text-slate-500">{{ __('No eligible targets found for this audience type.') }}</p>
                    @else
                        <div class="grid max-h-48 gap-2 overflow-y-auto rounded-lg border border-slate-200 p-3 sm:grid-cols-2 dark:border-slate-700">
                            @foreach ($targetOptions as $id => $label)
                                <label class="inline-flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                                    <input type="checkbox" wire:model="form.audience_ids" value="{{ $id }}"
                                           @disabled($form->audienceLocked)
                                           class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-600">
                                    <span class="truncate">{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>
                    @endif
                    @error('form.audience_ids') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
            @endif

            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.input type="datetime-local" name="form.publish_at" :label="__('Publish at')" wire:model="form.publish_at" :hint="__('Leave empty or set in future to schedule.')" />
                <x-form.input type="datetime-local" name="form.expires_at" :label="__('Expires at (optional)')" wire:model="form.expires_at" />
            </div>

            <div class="space-y-2">
                <x-form.file name="form.attachment" :label="__('Attachment (optional, PDF/DOC/DOCX/JPG/PNG up to 10 MB)')" wire:model="form.attachment" />
                @if ($form->existingAttachmentName)
                    <div class="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                        <span>{{ __('Current file:') }} {{ $form->existingAttachmentName }}</span>
                        <label class="inline-flex items-center gap-1.5 text-rose-600">
                            <input type="checkbox" wire:model="form.remove_attachment" class="rounded border-slate-300 text-rose-600">
                            {{ __('Remove') }}
                        </label>
                    </div>
                @endif
            </div>

            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', @js($modal))">{{ __('Cancel') }}</x-ui.button>
                <x-ui.button type="submit" loading="save">{{ $editing ? __('Save changes') : __('Save notice') }}</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
</div>
