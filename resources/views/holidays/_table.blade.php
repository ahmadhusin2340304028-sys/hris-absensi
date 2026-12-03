<div class="table-responsive">
    <table class="table table-hover mb-0">
        <thead>
            <tr>
                <th scope="col">Tanggal</th>
                <th scope="col">Hari libur</th>
                <th scope="col"><span class="visually-hidden">Aksi</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($holidays as $holiday)
                <tr>
                    <td class="tnum">{{ $holiday->holiday_date->translatedFormat('l, d F Y') }}</td>
                    <td class="fw-medium">{{ $holiday->name }}</td>
                    <td class="text-end text-nowrap">
                        <button type="button" class="btn btn-sm btn-outline-secondary"
                            data-edit-modal="#holidayModal"
                            data-update-url="{{ route('holidays.update', $holiday) }}"
                            data-values="{{ json_encode(['holiday_date' => $holiday->holiday_date->toDateString(), 'name' => $holiday->name]) }}"
                            aria-label="Ubah {{ $holiday->name }}">
                            <i class="bi bi-pencil" aria-hidden="true"></i>
                        </button>
                        <form method="POST" action="{{ route('holidays.destroy', $holiday) }}" class="d-inline"
                            data-ajax data-refresh="#holidayTable"
                            data-confirm="Hapus hari libur {{ $holiday->name }}?" data-confirm-label="Hapus">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Hapus {{ $holiday->name }}"><i class="bi bi-trash" aria-hidden="true"></i></button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="3"><x-empty-state title="Tidak ada hari libur" text="Belum ada hari libur terdaftar pada tahun ini." icon="bi-calendar-event" /></td></tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="card-footer bg-white d-flex flex-wrap align-items-center justify-content-between gap-2">
    <span class="small text-muted-ink">{{ $holidays->total() }} hari libur pada {{ $year }}</span>
    @if ($holidays->hasPages())
        {{ $holidays->links('pagination::bootstrap-5') }}
    @endif
</div>
