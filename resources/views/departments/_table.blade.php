<div class="table-responsive">
    <table class="table table-hover mb-0">
        <thead>
            <tr>
                <th scope="col">Nama</th>
                <th scope="col">Kode</th>
                <th scope="col" class="text-end">Karyawan</th>
                <th scope="col" class="text-end"><span class="visually-hidden">Aksi</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($departments as $department)
                <tr>
                    <td>
                        <div class="fw-medium">{{ $department->name }}</div>
                        @if ($department->description)
                            <div class="small text-muted-ink">{{ \Illuminate\Support\Str::limit($department->description, 80) }}</div>
                        @endif
                    </td>
                    <td><code>{{ $department->code }}</code></td>
                    <td class="text-end tnum">{{ $department->employees_count }}</td>
                    <td class="text-end text-nowrap">
                        <button type="button" class="btn btn-sm btn-outline-secondary"
                            data-edit-modal="#departmentModal"
                            data-update-url="{{ route('departments.update', $department) }}"
                            data-values="{{ json_encode(['name' => $department->name, 'code' => $department->code, 'description' => $department->description]) }}"
                            aria-label="Ubah {{ $department->name }}">
                            <i class="bi bi-pencil" aria-hidden="true"></i>
                        </button>

                        <form method="POST" action="{{ route('departments.destroy', $department) }}" class="d-inline"
                            data-ajax data-refresh="#departmentTable"
                            data-confirm="Hapus departemen {{ $department->name }}?" data-confirm-label="Hapus">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-danger"
                                @disabled($department->employees_count > 0)
                                title="{{ $department->employees_count > 0 ? 'Masih memiliki karyawan' : 'Hapus' }}"
                                aria-label="Hapus {{ $department->name }}">
                                <i class="bi bi-trash" aria-hidden="true"></i>
                            </button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="4">
                        <x-empty-state title="Tidak ada departemen" text="Ubah kata kunci pencarian atau tambahkan departemen baru." icon="bi-diagram-3" />
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="card-footer bg-white d-flex flex-wrap align-items-center justify-content-between gap-2">
    <span class="small text-muted-ink">{{ $departments->total() }} departemen</span>
    @if ($departments->hasPages())
        {{ $departments->links('pagination::bootstrap-5') }}
    @endif
</div>
