<div class="table-responsive">
    <table class="table table-hover mb-0">
        <thead>
            <tr>
                <th scope="col">Karyawan</th>
                <th scope="col">No. pegawai</th>
                <th scope="col">Departemen dan jabatan</th>
                <th scope="col">Status</th>
                <th scope="col"><span class="visually-hidden">Aksi</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($employees as $employee)
                <tr>
                    <td>
                        <div class="d-flex align-items-center gap-3">
                            <x-avatar :name="$employee->user?->name ?? '?'" :size="40"
                                :src="$employee->photo_path ? route('employees.photo', $employee).'?v='.$employee->updated_at->timestamp : null" />
                            <div>
                                <a href="{{ route('employees.show', $employee) }}" class="fw-medium text-decoration-none">{{ $employee->user?->name ?? '-' }}</a>
                                <div class="small text-muted-ink">{{ $employee->user?->email }}</div>
                            </div>
                        </div>
                    </td>
                    <td><code>{{ $employee->employee_number }}</code></td>
                    <td>
                        <div>{{ $employee->department?->name ?? '-' }}</div>
                        <div class="small text-muted-ink">{{ $employee->position?->name ?? '-' }}</div>
                    </td>
                    <td>
                        <span class="badge text-bg-light border">{{ $employee->employment_status->label() }}</span>
                        @if ($employee->user?->is_active)
                            <span class="badge rounded-pill bg-success-subtle text-success-emphasis">Aktif</span>
                        @else
                            <span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis">Nonaktif</span>
                        @endif
                    </td>
                    <td class="text-end text-nowrap">
                        <a href="{{ route('employees.show', $employee) }}" class="btn btn-sm btn-outline-secondary" aria-label="Lihat {{ $employee->user?->name }}">
                            <i class="bi bi-eye" aria-hidden="true"></i>
                        </a>
                        @can('update', $employee)
                            <a href="{{ route('employees.edit', $employee) }}" class="btn btn-sm btn-outline-secondary" aria-label="Ubah {{ $employee->user?->name }}">
                                <i class="bi bi-pencil" aria-hidden="true"></i>
                            </a>
                        @endcan
                        @can('delete', $employee)
                            <form method="POST" action="{{ route('employees.destroy', $employee) }}" class="d-inline"
                                data-ajax data-refresh="#employeeTable"
                                data-confirm="Hapus karyawan {{ $employee->user?->name }}? Akun login ikut dinonaktifkan, riwayat absensi tetap tersimpan." data-confirm-label="Hapus">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Hapus {{ $employee->user?->name }}">
                                    <i class="bi bi-trash" aria-hidden="true"></i>
                                </button>
                            </form>
                        @endcan
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5">
                        <x-empty-state title="Tidak ada karyawan" text="Ubah pencarian atau filter, atau tambahkan karyawan baru." icon="bi-person-vcard" />
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="card-footer bg-white d-flex flex-wrap align-items-center justify-content-between gap-2">
    <span class="small text-muted-ink">{{ $employees->total() }} karyawan</span>
    @if ($employees->hasPages())
        {{ $employees->links('pagination::bootstrap-5') }}
    @endif
</div>
