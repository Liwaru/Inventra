@props(['name', 'label', 'value' => null, 'type' => 'text', 'bag' => 'default', 'prefix' => ''])

@php
    $id = $prefix.$name;
    $current = $errors->{$bag}->any() ? old($name, $value) : $value;
    $current = is_scalar($current) ? $current : '';
@endphp
<label for="{{ $id }}" class="operation-field">
    <span>{{ $label }}</span>
    @if ($type === 'textarea')
        <textarea id="{{ $id }}" name="{{ $name }}" {{ $attributes }} @error($name, $bag) aria-invalid="true" aria-describedby="{{ $id }}-error" @enderror>{{ $current }}</textarea>
    @else
        <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" @unless(in_array($type, ['file', 'password'], true)) value="{{ $current }}" @endunless {{ $attributes }} @error($name, $bag) aria-invalid="true" aria-describedby="{{ $id }}-error" @enderror>
    @endif
    @error($name, $bag)<small class="field-error" id="{{ $id }}-error">{{ $message }}</small>@enderror
</label>
