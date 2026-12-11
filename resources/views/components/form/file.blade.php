<div>
    @include('components.form._label')
    <input type="file" id="{{ $id }}" name="{{ $name }}" @required($required) @if ($error()) aria-invalid="true" aria-describedby="{{ $id }}-error" @elseif ($hint) aria-describedby="{{ $id }}-hint" @endif {{ $attributes->class('block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-indigo-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-indigo-700 hover:file:bg-indigo-100 dark:text-slate-300') }}>
    <div wire:loading wire:target="{{ $attributes->wire('model')->value() }}" class="mt-1 text-xs text-slate-500">Uploading…</div>
    @include('components.form._message')
</div>
