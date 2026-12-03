<div class="row g-3">
    <div class="col-lg-5">
        <div class="card">
            <div class="card-body">
                <x-form.input name="name" label="Nama lokasi" :value="$location?->name" :required="true" maxlength="100" />
                <x-form.textarea name="address" label="Alamat" :value="$location?->address" rows="2" maxlength="255" />

                <div class="row">
                    <div class="col-6"><x-form.input id="latitude" name="latitude" type="number" step="any" min="-90" max="90" label="Latitude" :value="$location?->latitude" :required="true" /></div>
                    <div class="col-6"><x-form.input id="longitude" name="longitude" type="number" step="any" min="-180" max="180" label="Longitude" :value="$location?->longitude" :required="true" /></div>
                </div>

                <x-form.input id="radius_m" name="radius_m" type="number" min="20" max="5000" label="Radius (meter)" :value="$location?->radius_m ?? 100" :required="true"
                    help="Jarak maksimum dari titik agar absen diterima. Disarankan 50 sampai 200 m." />

                <input type="hidden" name="is_active" value="0">
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" @checked(old('is_active', $location?->is_active ?? true))>
                    <label class="form-check-label" for="is_active">Lokasi aktif</label>
                </div>

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">{{ $location ? 'Simpan perubahan' : 'Simpan lokasi' }}</button>
                    <a href="{{ route('locations.index') }}" class="btn btn-outline-secondary">Batal</a>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h2 class="h6 mb-0">Titik lokasi</h2>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="useMyLocation"><i class="bi bi-crosshair me-1" aria-hidden="true"></i>Pakai lokasi saya</button>
                </div>
                <div id="locationMap" class="rounded border" style="height: 420px" role="application" aria-label="Peta untuk memilih titik lokasi. Gunakan kolom latitude dan longitude jika tidak dapat memakai peta."></div>
                <div class="form-text">Klik peta atau seret penanda. Lingkaran hijau menunjukkan area absensi yang diizinkan.</div>
            </div>
        </div>
    </div>
</div>
