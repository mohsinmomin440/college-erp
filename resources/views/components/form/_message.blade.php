@if ($error())
    <p id="{{ $id }}-error" class="mt-1 text-xs text-rose-600">{{ $error() }}</p>
@elseif ($hint)
    <p id="{{ $id }}-hint" class="mt-1 text-xs text-slate-500">{{ $hint }}</p>
@endif
