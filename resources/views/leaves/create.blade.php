@extends('layouts.app')

@section('title', 'Ajukan cuti, izin, atau sakit')

@section('page')
<x-page-header title="Ajukan cuti, izin, atau sakit" subtitle="Pengajuan dikirim ke atasan dan HRD untuk disetujui." />

@if (! $employee)
    <div class="alert alert-warning" role="alert">Profil karyawan untuk akun ini belum dibuat. Hubungi HRD.</div>
@else
    <div class="row g-3">
        <div class="col-lg-7">
            <form method="POST" action="{{ route('leaves.store') }}" enctype="multipart/form-data" id="leaveForm" data-preview-url="{{ route('leaves.preview') }}">
                @csrf
                <div class="card">
                    <div class="card-body">
                        <x-form.select name="type" label="Jenis pengajuan" :options="$types" :value="old('type', 'leave')" :required="true" placeholder="Pilih jenis" />

                        <div class="row">
                            <div class="col-md-6"><x-form.input name="start_date" type="date" label="Tanggal mulai" :required="true" :value="today()->toDateString()" /></div>
                            <div class="col-md-6"><x-form.input name="end_date" type="date" label="Tanggal selesai" :required="true" :value="today()->toDateString()" /></div>
                        </div>

                        <div id="leavePreview" class="alert alert-secondary py-2" role="status" aria-live="polite" hidden></div>

                        <x-form.textarea name="reason" label="Alasan" :required="true" maxlength="500" rows="3" />

                        <div class="mb-3">
                            <label for="attachment" class="form-label">Dokumen pendukung <span class="text-muted-ink fw-normal">(opsional)</span></label>
                            <input type="file" id="attachment" name="attachment" accept=".pdf,.jpg,.jpeg,.png" class="form-control @error('attachment') is-invalid @enderror">
                            @error('attachment')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @else
                                <div class="form-text" id="attachmentHelp">PDF, JPG, atau PNG, maksimal 2 MB. Wajib untuk sakit {{ config('leave.sick_attachment_min_days') }} hari kerja atau lebih (surat dokter).</div>
                            @enderror
                        </div>

                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary">Kirim pengajuan</button>
                            <a href="{{ route('leaves.index') }}" class="btn btn-outline-secondary">Batal</a>
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <div class="col-lg-5">
            <div class="card mb-3">
                <div class="card-body">
                    <h2 class="h6">Sisa cuti {{ today()->year }}</h2>
                    <div class="stat-value">{{ $usage['remaining'] }} <span class="fs-6 fw-normal text-muted-ink">dari {{ $usage['quota'] }} hari</span></div>
                    <div class="small text-muted-ink mt-1">{{ $usage['used'] }} hari terpakai, {{ $usage['pending'] }} hari menunggu persetujuan.</div>
                </div>
            </div>
            <div class="card">
                <div class="card-body">
                    <h2 class="h6">Ketentuan</h2>
                    <ul class="small text-muted-ink ps-3 mb-0">
                        <li>Hari yang dihitung hanya hari kerja menurut jadwal Anda. Akhir pekan dan hari libur tidak mengurangi cuti.</li>
                        <li>Cuti diajukan untuk hari ini atau setelahnya. Izin dan sakit boleh diajukan mundur sampai {{ config('leave.max_backdate_days') }} hari.</li>
                        <li>Pengajuan tidak boleh bertabrakan dengan pengajuan lain yang masih menunggu atau sudah disetujui.</li>
                        <li>Satu pengajuan paling lama {{ config('leave.max_range_days') }} hari dan tidak boleh melewati pergantian tahun.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        (function () {
            const form = document.getElementById('leaveForm');
            const box = document.getElementById('leavePreview');
            const type = document.getElementById('f_type');
            const start = document.getElementById('f_start_date');
            const end = document.getElementById('f_end_date');
            let timer; let controller;

            function show(text, tone) {
                box.hidden = !text;
                box.className = `alert alert-${tone} py-2`;
                box.textContent = text;
            }

            async function refresh() {
                if (!type.value || !start.value || !end.value) { show('', 'secondary'); return; }
                if (end.value < start.value) { show('Tanggal selesai tidak boleh sebelum tanggal mulai.', 'danger'); return; }

                controller?.abort();
                controller = new AbortController();
                const query = new URLSearchParams({ type: type.value, start_date: start.value, end_date: end.value });
                try {
                    const response = await fetch(`${form.dataset.previewUrl}?${query}`, {
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        signal: controller.signal,
                    });
                    const data = await response.json();
                    if (!response.ok) { show('', 'secondary'); return; }

                    const base = `${data.days} hari kerja`;
                    show(data.problem ? `${base}. ${data.problem}` : base + (type.value === 'leave' ? `. Sisa cuti Anda ${data.remaining} hari.` : '.'), data.problem ? 'danger' : 'success');
                } catch (error) {
                    if (error.name !== 'AbortError') show('', 'secondary');
                }
            }

            const schedule = () => { clearTimeout(timer); timer = setTimeout(refresh, 250); };
            start.addEventListener('change', () => { if (!end.value || end.value < start.value) end.value = start.value; schedule(); });
            [type, end].forEach((el) => el.addEventListener('change', schedule));
            refresh();
        })();
    </script>
    @endpush
@endif
@endsection
