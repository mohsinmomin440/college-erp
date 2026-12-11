@if ($label)
    <label for="{{ $id }}" class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-300">
        {{ $label }}@if ($required)<span class="text-rose-600" aria-hidden="true"> *</span>@endif
    </label>
@endif
