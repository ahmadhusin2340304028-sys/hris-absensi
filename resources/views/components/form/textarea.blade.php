@props(['name', 'label', 'value' => null, 'required' => false, 'help' => null, 'id' => null, 'rows' => 3])

@php($fieldId = $id ?? 'f_'.preg_replace('/[^A-Za-z0-9_]/', '_', $name))

<div class="mb-3">
    <label for="{{ $fieldId }}" class="form-label">
        {{ $label }}@if ($required)<span class="text-danger" aria-hidden="true"> *</span>@endif
    </label>
    <textarea id="{{ $fieldId }}" name="{{ $name }}" rows="{{ $rows }}"
        @required($required)
        {{ $attributes->class(['form-control', 'is-invalid' => $errors->has($name)]) }}>{{ old($name, $value) }}</textarea>
    @error($name)
        <div class="invalid-feedback">{{ $message }}</div>
    @elseif ($help)
        <div class="form-text">{{ $help }}</div>
    @enderror
</div>
