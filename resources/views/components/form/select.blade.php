<div>
    @include('components.form._label')
    <select id="{{ $id }}" name="{{ $name }}" @required($required) @if ($error()) aria-invalid="true" aria-describedby="{{ $id }}-error" @elseif ($hint) aria-describedby="{{ $id }}-hint" @endif {{ $attributes->class($controlClasses()) }}>
        @if ($placeholder !== null)<option value="">{{ $placeholder === 'Select…' ? __('Select…') : $placeholder }}</option>@endif
        @foreach ($options as $value => $text)
            <option value="{{ $value }}">{{ $text }}</option>
        @endforeach
    </select>
    @include('components.form._message')
</div>
