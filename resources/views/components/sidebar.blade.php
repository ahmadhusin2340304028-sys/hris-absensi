<aside class="sidebar offcanvas-lg offcanvas-start" tabindex="-1" id="appSidebar" aria-labelledby="appSidebarLabel">
    <div class="sidebar-inner">
        <div class="sidebar-brand">
            <span id="appSidebarLabel">{{ config('app.name') }}</span>
            <button type="button" class="btn-close btn-close-white d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#appSidebar" aria-label="Tutup menu"></button>
        </div>

        <nav aria-label="Menu utama" class="pb-4">
            @foreach ($groups as $group)
                <div class="sidebar-group-title">{{ $group['title'] }}</div>
                <ul class="nav flex-column">
                    @foreach ($group['items'] as $item)
                        <li class="nav-item">
                            @if ($item['url'])
                                <a href="{{ $item['url'] }}" class="nav-link {{ $item['active'] ? 'active' : '' }}" @if ($item['active']) aria-current="page" @endif>
                                    <i class="bi {{ $item['icon'] }}" aria-hidden="true"></i>
                                    <span>{{ $item['label'] }}</span>
                                </a>
                            @else
                                <span class="nav-link disabled" aria-disabled="true">
                                    <i class="bi {{ $item['icon'] }}" aria-hidden="true"></i>
                                    <span>{{ $item['label'] }}</span>
                                    <span class="soon">Segera</span>
                                </span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endforeach
        </nav>
    </div>
</aside>
