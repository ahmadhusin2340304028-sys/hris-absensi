@props(['title', 'subtitle' => null])

<div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-4">
    <div>
        <h1 class="h4 mb-1">{{ $title }}</h1>
        @if ($subtitle)
            <p class="text-muted-ink mb-0">{{ $subtitle }}</p>
        @endif
    </div>
    @if ($slot->isNotEmpty())
        <div class="d-flex gap-2">{{ $slot }}</div>
    @endif
</div>
