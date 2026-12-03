@props(['name', 'label', 'type' => 'text', 'value' => null, 'required' => false, 'help' => null, 'id' => null])

@php($fieldId = $id ?? 'f_'.preg_replace('/[^A-Za-z0-9_]/', '_', $name))

<div class="mb-3">
    <label for="{{ $fieldId }}" class="form-label">
        {{ $label }}@if ($required)<span class="text-danger" aria-hidden="true"> *</span>@endif
    </label>
    <input type="{{ $type }}" id="{{ $fieldId }}" name="{{ $name }}" value="{{ old($name, $value) }}"
        @required($required)
        {{ $attributes->class(['form-control', 'is-invalid' => $errors->has($name)]) }}>
    @error($name)
        <div class="invalid-feedback">{{ $message }}</div>
    @elseif ($help)
        <div class="form-text">{{ $help }}</div>
    @enderror
</div>
