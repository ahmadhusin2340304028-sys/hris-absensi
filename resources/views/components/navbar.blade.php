<header class="topbar">
    <button class="btn btn-outline-secondary d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#appSidebar" aria-controls="appSidebar" aria-label="Buka menu">
        <i class="bi bi-list" aria-hidden="true"></i>
    </button>

    <div class="small text-muted-ink d-none d-md-block">{{ now()->translatedFormat('l, d F Y') }}</div>

    <div class="ms-auto d-flex align-items-center gap-2">
        <div class="dropdown">
            <button class="btn btn-light position-relative" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Notifikasi, {{ $unreadCount }} belum dibaca">
                <i class="bi bi-bell" aria-hidden="true"></i>
                @if ($unreadCount > 0)
                    <span class="notif-dot" aria-hidden="true">{{ $unreadCount > 99 ? '99+' : $unreadCount }}</span>
                @endif
            </button>
            <div class="dropdown-menu dropdown-menu-end notif-menu p-0">
                <div class="d-flex align-items-center justify-content-between px-3 py-2 border-bottom">
                    <span class="fw-semibold">Notifikasi</span>
                    @if ($unreadCount > 0)
                        <form method="POST" action="{{ route('notifications.read-all') }}">
                            @csrf
                            <button type="submit" class="btn btn-link btn-sm p-0">Tandai semua dibaca</button>
                        </form>
                    @endif
                </div>

                @forelse ($notifications as $notification)
                    <form method="POST" action="{{ route('notifications.read', $notification->id) }}">
                        @csrf
                        <button type="submit" class="dropdown-item notif-item py-2 {{ $notification->read_at ? '' : 'fw-medium' }}">
                            <span class="d-block">{{ $notification->data['title'] ?? 'Notifikasi' }}</span>
                            <span class="d-block small text-muted-ink">{{ $notification->data['message'] ?? '' }}</span>
                            <span class="d-block small text-muted-ink">{{ $notification->created_at->diffForHumans() }}</span>
                        </button>
                    </form>
                @empty
                    <div class="empty-state py-4">
                        <i class="bi bi-bell-slash" aria-hidden="true"></i>
                        Belum ada notifikasi.
                    </div>
                @endforelse
            </div>
        </div>

        @if ($user)
            <div class="dropdown">
                <button class="btn btn-light d-flex align-items-center gap-2" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="bi bi-person-circle" aria-hidden="true"></i>
                    <span class="d-none d-sm-inline">{{ $user->name }}</span>
                </button>
                <div class="dropdown-menu dropdown-menu-end">
                    <div class="px-3 py-2">
                        <div class="fw-medium">{{ $user->name }}</div>
                        <div class="small text-muted-ink">{{ $user->role->label() }} &middot; {{ $user->email }}</div>
                    </div>
                    <div class="dropdown-divider"></div>
                    @if ($user->employee)
                        <a class="dropdown-item" href="{{ route('employees.show', $user->employee) }}"><i class="bi bi-person-vcard me-2" aria-hidden="true"></i>Profil saya</a>
                    @endif
                    <a class="dropdown-item" href="{{ route('password.edit') }}"><i class="bi bi-key me-2" aria-hidden="true"></i>Ubah kata sandi</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="dropdown-item"><i class="bi bi-box-arrow-right me-2" aria-hidden="true"></i>Keluar</button>
                    </form>
                </div>
            </div>
        @endif
    </div>
</header>
