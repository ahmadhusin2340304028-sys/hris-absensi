@props(['name', 'label', 'options' => [], 'value' => null, 'required' => false, 'placeholder' => 'Pilih salah satu', 'help' => null, 'id' => null])

@php
    $fieldId = $id ?? 'f_'.preg_replace('/[^A-Za-z0-9_]/', '_', $name);
    $selected = (string) old($name, $value);
@endphp

<div class="mb-3">
    <label for="{{ $fieldId }}" class="form-label">
        {{ $label }}@if ($required)<span class="text-danger" aria-hidden="true"> *</span>@endif
    </label>
    <select id="{{ $fieldId }}" name="{{ $name }}"
        @required($required)
        {{ $attributes->class(['form-select', 'is-invalid' => $errors->has($name)]) }}>
        <option value="">{{ $placeholder }}</option>
        @foreach ($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}" @selected((string) $optionValue === $selected)>{{ $optionLabel }}</option>
        @endforeach
    </select>
    @error($name)
        <div class="invalid-feedback">{{ $message }}</div>
    @elseif ($help)
        <div class="form-text">{{ $help }}</div>
    @enderror
</div>
