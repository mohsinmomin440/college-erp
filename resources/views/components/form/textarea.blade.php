<div>
    @include('components.form._label')
    <textarea rows="4" id="{{ $id }}" name="{{ $name }}" @required($required) @if ($error()) aria-invalid="true" aria-describedby="{{ $id }}-error" @elseif ($hint) aria-describedby="{{ $id }}-hint" @endif {{ $attributes->class($controlClasses()) }}>{{ $slot }}</textarea>
    @include('components.form._message')
</div>
