@php
    $editing = $assignment !== null;
    $targetType = old('target_type', $canAssignDepartment ? 'department' : 'employee');
    $selectedEmployees = array_map('intval', (array) old('employee_ids', []));
@endphp

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card mb-3">
            <div class="card-body">
                <h2 class="h6 mb-3">Target penugasan</h2>

                @if ($editing)
                    <p class="mb-0"><i class="bi {{ $assignment->employee_id ? 'bi-person' : 'bi-diagram-3' }} me-1" aria-hidden="true"></i>{{ $assignment->targetLabel() }}
                        <span class="text-muted-ink small d-block">Target tidak dapat diubah. Buat penugasan baru jika target berbeda.</span></p>
                @else
                    @if ($canAssignDepartment)
                        <div class="mb-3" role="radiogroup" aria-label="Jenis target">
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="target_type" id="target_department" value="department" @checked($targetType === 'department')>
                                <label class="form-check-label" for="target_department">Seluruh departemen</label>
                            </div>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="target_type" id="target_employee" value="employee" @checked($targetType === 'employee')>
                                <label class="form-check-label" for="target_employee">Karyawan tertentu</label>
                            </div>
                        </div>
                    @else
                        <input type="hidden" name="target_type" value="employee">
                        <p class="small text-muted-ink">Sebagai Manager, Anda dapat menugaskan karyawan di tim Anda.</p>
                    @endif
                    @error('target_type')<div class="text-danger small mb-2">{{ $message }}</div>@enderror

                    @if ($canAssignDepartment)
                        <div id="departmentBlock" @if ($targetType !== 'department') hidden @endif>
                            <x-form.select name="department_id" label="Departemen" :options="$departments" placeholder="Pilih departemen" />
                        </div>
                    @endif

                    <div id="employeeBlock" @if ($targetType !== 'employee') hidden @endif>
                        <label for="employee_ids" class="form-label">Karyawan</label>
                        <select id="employee_ids" name="employee_ids[]" multiple size="10" class="form-select @error('employee_ids') is-invalid @enderror @error('employee_ids.*') is-invalid @enderror">
                            @foreach ($employeeGroups as $group => $members)
                                <optgroup label="{{ $group }}">
                                    @foreach ($members as $member)
                                        <option value="{{ $member->id }}" @selected(in_array($member->id, $selectedEmployees, true))>{{ $member->user?->name ?? '-' }} ({{ $member->employee_number }})</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        @error('employee_ids')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        @error('employee_ids.*')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">Tahan Ctrl (Windows) atau Cmd (Mac) untuk memilih lebih dari satu.</div>
                    </div>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <h2 class="h6 mb-3">Shift dan jadwal</h2>
                <div class="row">
                    <div class="col-md-6">
                        <label for="shift_id" class="form-label">Shift <span class="text-danger" aria-hidden="true">*</span></label>
                        <select id="shift_id" name="shift_id" required class="form-select @error('shift_id') is-invalid @enderror">
                            <option value="">Pilih shift</option>
                            @foreach ($shifts as $shift)
                                <option value="{{ $shift->id }}" @selected((string) old('shift_id', $assignment?->shift_id) === (string) $shift->id)>{{ $shift->name }} ({{ $shift->timeRange() }})@unless ($shift->is_active) - nonaktif @endunless</option>
                            @endforeach
                        </select>
                        @error('shift_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label for="work_schedule_id" class="form-label">Jadwal kerja <span class="text-danger" aria-hidden="true">*</span></label>
                        <select id="work_schedule_id" name="work_schedule_id" required class="form-select @error('work_schedule_id') is-invalid @enderror">
                            <option value="">Pilih jadwal</option>
                            @foreach ($schedules as $schedule)
                                <option value="{{ $schedule->id }}" @selected((string) old('work_schedule_id', $assignment?->work_schedule_id) === (string) $schedule->id)>{{ $schedule->name }} ({{ $schedule->daysLabel() }})</option>
                            @endforeach
                        </select>
                        @error('work_schedule_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="row mt-3">
                    <div class="col-md-6"><x-form.input name="effective_from" type="date" label="Berlaku mulai" :value="$assignment?->effective_from?->toDateString() ?? today()->toDateString()" :required="true" /></div>
                    <div class="col-md-6"><x-form.input name="effective_to" type="date" label="Berlaku sampai" :value="$assignment?->effective_to?->toDateString()" help="Kosongkan jika berlaku seterusnya." /></div>
                </div>
            </div>
        </div>

        <div class="d-flex gap-2 mt-3">
            <button type="submit" class="btn btn-primary">{{ $editing ? 'Simpan perubahan' : 'Simpan penugasan' }}</button>
            <a href="{{ route('assignments.index') }}" class="btn btn-outline-secondary">Batal</a>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card">
            <div class="card-body">
                <h2 class="h6">Cara kerja penugasan</h2>
                <ul class="small text-muted-ink ps-3 mb-0">
                    <li>Penugasan <strong>per karyawan</strong> mengalahkan penugasan per departemen.</li>
                    <li>Jika beberapa penugasan berlaku pada tanggal yang sama, yang <strong>tanggal mulainya paling baru</strong> dipakai. Gunakan ini untuk mengganti shift mulai tanggal tertentu atau membuat jadwal sementara.</li>
                    <li>Untuk satu target, dua penugasan tidak boleh punya tanggal mulai yang sama.</li>
                    <li>Karyawan tanpa penugasan tidak bisa absen.</li>
                </ul>
            </div>
        </div>
    </div>
</div>

@unless ($editing)
    @push('scripts')
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        (function () {
            const radios = document.querySelectorAll('input[name="target_type"][type="radio"]');
            const department = document.getElementById('departmentBlock');
            const employee = document.getElementById('employeeBlock');
            if (!radios.length) return;
            const sync = () => {
                const value = document.querySelector('input[name="target_type"]:checked')?.value;
                if (department) department.hidden = value !== 'department';
                if (employee) employee.hidden = value !== 'employee';
            };
            radios.forEach((radio) => radio.addEventListener('change', sync));
            sync();
        })();
    </script>
    @endpush
@endunless
