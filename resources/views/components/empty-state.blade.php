@props(['title', 'text' => null, 'icon' => 'bi-inbox'])

<div class="empty-state">
    <i class="bi {{ $icon }}" aria-hidden="true"></i>
    <div class="fw-medium text-body">{{ $title }}</div>
    @if ($text)
        <div class="small">{{ $text }}</div>
    @endif
</div>
