@props(['name', 'src' => null, 'size' => 40])

@php
    $initials = collect(preg_split('/\s+/', trim($name)))->filter()->take(2)
        ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
@endphp

@if ($src)
    <img src="{{ $src }}" alt="Foto {{ $name }}" width="{{ $size }}" height="{{ $size }}"
         class="rounded-circle object-fit-cover flex-shrink-0" style="width: {{ $size }}px; height: {{ $size }}px">
@else
    <span class="rounded-circle bg-primary-subtle text-primary-emphasis d-inline-flex align-items-center justify-content-center fw-semibold flex-shrink-0"
          style="width: {{ $size }}px; height: {{ $size }}px; font-size: {{ round($size * 0.38) }}px" aria-hidden="true">{{ $initials ?: '?' }}</span>
@endif
