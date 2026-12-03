@php
    $editing = $employee !== null;
    $user = $employee?->user;
    $photoUrl = $editing && $employee->photo_path
        ? route('employees.photo', $employee).'?v='.$employee->updated_at->timestamp
        : null;
    $checkedLocations = old('location_ids', $selectedLocations);
@endphp

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card mb-3">
            <div class="card-body">
                <h2 class="h6 mb-3">Akun login</h2>
                <div class="row">
                    <div class="col-md-6"><x-form.input name="name" label="Nama lengkap" :value="$user?->name" :required="true" maxlength="100" /></div>
                    <div class="col-md-6"><x-form.input name="email" type="email" label="Email" :value="$user?->email" :required="true" maxlength="255" autocomplete="off" /></div>
                    <div class="col-md-6">
                        <x-form.input name="password" type="password" label="Kata sandi" :required="! $editing" minlength="8" autocomplete="new-password"
                            :help="$editing ? 'Kosongkan jika tidak ingin mengubah.' : 'Minimal 8 karakter.'" />
                    </div>
                    <div class="col-md-6"><x-form.select name="role" label="Role" :options="$roleOptions" :value="$user?->role?->value ?? 'employee'" :required="true" placeholder="Pilih role" /></div>
                </div>
                <input type="hidden" name="is_active" value="0">
                <div class="form-check form-switch">
                    <input class="form-check-input @error('is_active') is-invalid @enderror" type="checkbox" role="switch" id="is_active" name="is_active" value="1"
                        @checked(old('is_active', $user?->is_active ?? true))>
                    <label class="form-check-label" for="is_active">Akun aktif (dapat login)</label>
                    @error('is_active')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-body">
                <h2 class="h6 mb-3">Data pribadi</h2>
                <div class="row">
                    <div class="col-md-6"><x-form.input name="id_number" label="NIK" :value="$employee?->id_number" inputmode="numeric" maxlength="16" help="16 digit angka." /></div>
                    <div class="col-md-6"><x-form.input name="phone" type="tel" label="Nomor telepon" :value="$employee?->phone" maxlength="20" /></div>
                    <div class="col-md-6"><x-form.input name="birth_date" type="date" label="Tanggal lahir" :value="$employee?->birth_date?->toDateString()" /></div>
                    <div class="col-md-6"><x-form.select name="gender" label="Jenis kelamin" :options="['L' => 'Laki-laki', 'P' => 'Perempuan']" :value="$employee?->gender" placeholder="Tidak diisi" /></div>
                </div>
                <x-form.textarea name="address" label="Alamat" :value="$employee?->address" maxlength="500" />
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-body">
                <h2 class="h6 mb-3">Kepegawaian</h2>
                <div class="row">
                    <div class="col-md-6"><x-form.input name="employee_number" label="Nomor pegawai" :value="$employee?->employee_number" maxlength="30" :help="$editing ? null : 'Kosongkan untuk dibuat otomatis (EMP-0001, dst).'" /></div>
                    <div class="col-md-6"><x-form.select name="employment_status" label="Status kepegawaian" :options="$statuses" :value="$employee?->employment_status?->value ?? 'permanent'" :required="true" placeholder="Pilih status" /></div>
                    <div class="col-md-6"><x-form.select name="department_id" label="Departemen" :options="$departments" :value="$employee?->department_id" :required="true" placeholder="Pilih departemen" /></div>
                    <div class="col-md-6"><x-form.select name="position_id" label="Jabatan" :options="$positions" :value="$employee?->position_id" :required="true" placeholder="Pilih jabatan" /></div>
                    <div class="col-md-6"><x-form.select name="supervisor_id" label="Atasan langsung" :options="$supervisors" :value="$employee?->supervisor_id" placeholder="Tanpa atasan" help="Atasan menyetujui pengajuan dan melihat kehadiran karyawan ini." /></div>
                    <div class="col-md-6"><x-form.input name="leave_quota" type="number" label="Kuota cuti tahunan (hari)" :value="$employee?->leave_quota ?? 12" :required="true" min="0" max="60" /></div>
                    <div class="col-md-6"><x-form.input name="join_date" type="date" label="Tanggal mulai bekerja" :value="$employee?->join_date?->toDateString()" :required="true" /></div>
                    <div class="col-md-6"><x-form.input name="end_date" type="date" label="Tanggal berakhir" :value="$employee?->end_date?->toDateString()" help="Isi untuk kontrak atau magang yang berakhir." /></div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card mb-3">
            <div class="card-body">
                <h2 class="h6 mb-3">Foto profil</h2>
                <div class="mb-3 d-flex justify-content-center" id="photoPreview">
                    <x-avatar :name="$user?->name ?? 'Karyawan Baru'" :src="$photoUrl" :size="112" />
                </div>
                <label for="photo" class="form-label visually-hidden">Pilih foto</label>
                <input type="file" id="photo" name="photo" accept="image/png,image/jpeg,image/webp" class="form-control @error('photo') is-invalid @enderror">
                @error('photo')<div class="invalid-feedback">{{ $message }}</div>@else<div class="form-text">JPG, PNG, atau WebP. Maksimal 2 MB.</div>@enderror

                @if ($photoUrl)
                    <div class="form-check mt-2">
                        <input class="form-check-input" type="checkbox" id="remove_photo" name="remove_photo" value="1" @checked(old('remove_photo'))>
                        <label class="form-check-label" for="remove_photo">Hapus foto saat ini</label>
                    </div>
                @endif
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-body">
                <h2 class="h6 mb-1">Lokasi absensi</h2>
                <p class="small text-muted-ink">Karyawan hanya bisa absen di lokasi yang dipilih.</p>
                @forelse ($locations as $location)
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="location_ids[]" id="loc{{ $location->id }}" value="{{ $location->id }}"
                            @checked(in_array($location->id, $checkedLocations))>
                        <label class="form-check-label" for="loc{{ $location->id }}">{{ $location->name }} <span class="text-muted-ink small">({{ $location->radius_m }} m)</span></label>
                    </div>
                @empty
                    <p class="small text-muted-ink mb-0">Belum ada lokasi absensi aktif.</p>
                @endforelse
                @error('location_ids.*')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
            </div>
        </div>
    </div>
</div>

<div class="d-flex gap-2 mt-2">
    <button type="submit" class="btn btn-primary">{{ $editing ? 'Simpan perubahan' : 'Simpan karyawan' }}</button>
    <a href="{{ $editing ? route('employees.show', $employee) : route('employees.index') }}" class="btn btn-outline-secondary">Batal</a>
</div>

@push('scripts')
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    document.getElementById('photo')?.addEventListener('change', function () {
        const file = this.files[0];
        const box = document.getElementById('photoPreview');
        if (!file || !box) return;
        const img = document.createElement('img');
        img.src = URL.createObjectURL(file);
        img.alt = 'Pratinjau foto';
        img.width = 112;
        img.height = 112;
        img.className = 'rounded-circle object-fit-cover';
        img.style.cssText = 'width:112px;height:112px';
        box.replaceChildren(img);
    });
</script>
@endpush
