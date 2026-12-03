<div class="table-responsive">
    <table class="table table-hover mb-0">
        <thead>
            <tr>
                <th scope="col">Karyawan</th>
                <th scope="col" class="text-end">Hadir</th>
                <th scope="col" class="text-end">Terlambat</th>
                <th scope="col" class="text-end">Izin</th>
                <th scope="col" class="text-end">Sakit</th>
                <th scope="col" class="text-end">Cuti</th>
                <th scope="col" class="text-end">Alpha</th>
                <th scope="col" class="text-end">Jam kerja</th>
                <th scope="col" class="text-end">Lembur</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $employee)
                @php($s = $employee->stats)
                <tr>
                    <td>
                        <div class="fw-medium">{{ $employee->user?->name ?? '-' }}</div>
                        <div class="small text-muted-ink">{{ $employee->department?->name ?? '-' }} &middot; {{ $employee->employee_number }}</div>
                    </td>
                    <td class="text-end tnum">{{ $s['present'] + $s['late'] }}</td>
                    <td class="text-end tnum">{{ $s['late'] }}@if ($s['late_minutes'] > 0)<div class="small text-muted-ink">{{ $s['late_minutes'] }} m</div>@endif</td>
                    <td class="text-end tnum">{{ $s['permission'] }}</td>
                    <td class="text-end tnum">{{ $s['sick'] }}</td>
                    <td class="text-end tnum">{{ $s['leave'] }}</td>
                    <td class="text-end tnum">{{ $s['absent'] }}</td>
                    <td class="text-end tnum"><x-minutes :value="$s['work_minutes']" /></td>
                    <td class="text-end tnum"><x-minutes :value="$s['overtime_minutes']" /></td>
                </tr>
            @empty
                <tr><td colspan="9"><x-empty-state title="Tidak ada karyawan" text="Ubah filter pencarian." icon="bi-people" /></td></tr>
            @endforelse
        </tbody>
    </table>
</div>
