<div class="table-responsive">
    <table class="table table-hover mb-0">
        <thead>
            <tr>
                <th scope="col">Lokasi</th>
                <th scope="col">Koordinat</th>
                <th scope="col" class="text-end">Radius</th>
                <th scope="col" class="text-end">Karyawan</th>
                <th scope="col">Status</th>
                <th scope="col"><span class="visually-hidden">Aksi</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($locations as $location)
                <tr>
                    <td>
                        <div class="fw-medium">{{ $location->name }}</div>
                        @if ($location->address)<div class="small text-muted-ink">{{ \Illuminate\Support\Str::limit($location->address, 70) }}</div>@endif
                    </td>
                    <td class="tnum small">{{ number_format($location->latitude, 6) }}, {{ number_format($location->longitude, 6) }}</td>
                    <td class="text-end tnum">{{ $location->radius_m }} m</td>
                    <td class="text-end tnum">{{ $location->employees_count }}</td>
                    <td>
                        @if ($location->is_active)
                            <span class="badge rounded-pill bg-success-subtle text-success-emphasis">Aktif</span>
                        @else
                            <span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis">Nonaktif</span>
                        @endif
                    </td>
                    <td class="text-end text-nowrap">
                        <a href="{{ route('locations.edit', $location) }}" class="btn btn-sm btn-outline-secondary" aria-label="Ubah {{ $location->name }}"><i class="bi bi-pencil" aria-hidden="true"></i></a>
                        <form method="POST" action="{{ route('locations.destroy', $location) }}" class="d-inline"
                            data-ajax data-refresh="#locationTable"
                            data-confirm="Hapus lokasi {{ $location->name }}?" data-confirm-label="Hapus">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-danger" @disabled($location->employees_count > 0)
                                title="{{ $location->employees_count > 0 ? 'Masih ditugaskan ke karyawan' : 'Hapus' }}" aria-label="Hapus {{ $location->name }}">
                                <i class="bi bi-trash" aria-hidden="true"></i>
                            </button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6"><x-empty-state title="Tidak ada lokasi absensi" text="Tambahkan titik kantor agar karyawan bisa absen." icon="bi-pin-map" /></td></tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="card-footer bg-white d-flex flex-wrap align-items-center justify-content-between gap-2">
    <span class="small text-muted-ink">{{ $locations->total() }} lokasi</span>
    @if ($locations->hasPages())
        {{ $locations->links('pagination::bootstrap-5') }}
    @endif
</div>
