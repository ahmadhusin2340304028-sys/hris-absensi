<div class="table-responsive">
    <table class="table table-hover mb-0">
        <thead>
            <tr>
                <th scope="col">Nama jabatan</th>
                <th scope="col" class="text-end">Karyawan</th>
                <th scope="col" class="text-end"><span class="visually-hidden">Aksi</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($positions as $position)
                <tr>
                    <td>
                        <div class="fw-medium">{{ $position->name }}</div>
                        @if ($position->description)
                            <div class="small text-muted-ink">{{ \Illuminate\Support\Str::limit($position->description, 90) }}</div>
                        @endif
                    </td>
                    <td class="text-end tnum">{{ $position->employees_count }}</td>
                    <td class="text-end text-nowrap">
                        <button type="button" class="btn btn-sm btn-outline-secondary"
                            data-edit-modal="#positionModal"
                            data-update-url="{{ route('positions.update', $position) }}"
                            data-values="{{ json_encode(['name' => $position->name, 'description' => $position->description]) }}"
                            aria-label="Ubah {{ $position->name }}">
                            <i class="bi bi-pencil" aria-hidden="true"></i>
                        </button>

                        <form method="POST" action="{{ route('positions.destroy', $position) }}" class="d-inline"
                            data-ajax data-refresh="#positionTable"
                            data-confirm="Hapus jabatan {{ $position->name }}?" data-confirm-label="Hapus">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-danger"
                                @disabled($position->employees_count > 0)
                                title="{{ $position->employees_count > 0 ? 'Masih dipakai karyawan' : 'Hapus' }}"
                                aria-label="Hapus {{ $position->name }}">
                                <i class="bi bi-trash" aria-hidden="true"></i>
                            </button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="3">
                        <x-empty-state title="Tidak ada jabatan" text="Ubah kata kunci pencarian atau tambahkan jabatan baru." icon="bi-award" />
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="card-footer bg-white d-flex flex-wrap align-items-center justify-content-between gap-2">
    <span class="small text-muted-ink">{{ $positions->total() }} jabatan</span>
    @if ($positions->hasPages())
        {{ $positions->links('pagination::bootstrap-5') }}
    @endif
</div>
