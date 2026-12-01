@props(['name', 'label', 'options', 'value' => null, 'placeholder' => 'Pilih', 'bag' => 'default', 'prefix' => ''])

@php
    $id = $prefix.$name;
    $selected = $errors->{$bag}->any() ? old($name, $value) : $value;
    $selected = is_scalar($selected) ? (string) $selected : '';
@endphp
<label for="{{ $id }}" class="operation-field">
    <span>{{ $label }}</span>
    <select id="{{ $id }}" name="{{ $name }}" {{ $attributes }} @error($name, $bag) aria-invalid="true" aria-describedby="{{ $id }}-error" @enderror>
        @if($placeholder !== false)<option value="">{{ $placeholder }}</option>@endif
        @foreach($options as $key => $option)
            <option value="{{ $key }}" @selected($selected === (string) $key)>{{ $option }}</option>
        @endforeach
    </select>
    @error($name, $bag)<small class="field-error" id="{{ $id }}-error">{{ $message }}</small>@enderror
</label>
