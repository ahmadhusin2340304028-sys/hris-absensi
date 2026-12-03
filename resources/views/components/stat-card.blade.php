@props(['label', 'value', 'icon' => 'bi-people', 'tone' => 'brand', 'hint' => null, 'href' => null])

@php($tag = $href ? 'a' : 'div')

<{{ $tag }} @if ($href) href="{{ $href }}" @endif class="stat-card tone-{{ $tone }} card h-100 text-decoration-none text-reset">
    <div class="card-body d-flex align-items-start gap-3">
        <span class="stat-icon" aria-hidden="true"><i class="bi {{ $icon }}"></i></span>
        <div>
            <div class="small text-muted-ink">{{ $label }}</div>
            <div class="stat-value">{{ $value }}</div>
            @if ($hint)
                <div class="small text-muted-ink mt-1">{{ $hint }}</div>
            @endif
        </div>
    </div>
</{{ $tag }}>
