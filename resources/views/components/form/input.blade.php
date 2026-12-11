<div>
    @include('components.form._label')
    <input id="{{ $id }}" name="{{ $name }}" @required($required) @if ($error()) aria-invalid="true" aria-describedby="{{ $id }}-error" @elseif ($hint) aria-describedby="{{ $id }}-hint" @endif {{ $attributes->merge(['type' => 'text'])->class($controlClasses()) }}>
    @include('components.form._message')
</div>
