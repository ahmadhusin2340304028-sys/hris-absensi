import { L, addTiles, haversine } from './map-setup';
import { toast } from './ui';

const app = document.getElementById('attendanceApp');
if (app) init();

function init() {
    const locations = JSON.parse(app.dataset.locations || '[]');
    const maxAccuracy = Number(app.dataset.maxAccuracy || 100);
    const selfieRequired = app.dataset.selfieRequired === '1';
    const actionUrl = app.dataset.actionUrl;
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

    const $ = (id) => document.getElementById(id);
    const geoStatus = $('geoStatus');
    const submitBtn = $('submitBtn');
    const formError = $('formError');
    const video = $('cameraVideo');
    const canvas = $('selfieCanvas');
    const preview = $('selfiePreview');

    let current = null;      // posisi terakhir {lat, lng, accuracy}
    let selfieBlob = null;
    let stream = null;
    let busy = false;

    /* ---- jam ---- */
    const clock = $('clock');
    const tick = () => { clock.textContent = new Date().toLocaleTimeString('id-ID', { hour12: false }).replace(/\./g, ':'); };
    tick();
    setInterval(tick, 1000);

    if (!window.isSecureContext) {
        showError('Browser memblokir GPS dan kamera pada koneksi yang tidak aman. Buka lewat HTTPS atau localhost.');
    }

    /* ---- peta ---- */
    const map = L.map($('attendanceMap'), { scrollWheelZoom: false }).setView([-2.5, 118], 5);
    addTiles(map);
    const zones = locations.map((loc) => L.circle([loc.lat, loc.lng], {
        radius: loc.radius, color: '#0e5a4b', fillColor: '#0e5a4b', fillOpacity: 0.15,
    }).bindTooltip(loc.name).addTo(map));
    if (zones.length) map.fitBounds(L.featureGroup(zones).getBounds(), { maxZoom: 17, padding: [20, 20] });
    let me = null;
    let meAccuracy = null;

    /* ---- GPS ---- */
    function nearest(lat, lng) {
        let best = null;
        locations.forEach((loc) => {
            const distance = haversine(lat, lng, loc.lat, loc.lng);
            const margin = distance - loc.radius;
            if (!best || margin < best.margin) best = { loc, distance, margin };
        });
        return best;
    }

    function onPosition(position) {
        const { latitude: lat, longitude: lng, accuracy } = position.coords;
        current = { lat, lng, accuracy };

        if (!me) {
            me = L.circleMarker([lat, lng], { radius: 8, color: '#fff', weight: 2, fillColor: '#1f6f99', fillOpacity: 1 }).addTo(map);
            meAccuracy = L.circle([lat, lng], { radius: accuracy, color: '#1f6f99', weight: 1, fillOpacity: 0.08 }).addTo(map);
            map.fitBounds(L.featureGroup([me, meAccuracy, ...zones]).getBounds(), { maxZoom: 18, padding: [20, 20] });
        } else {
            me.setLatLng([lat, lng]);
            meAccuracy.setLatLng([lat, lng]).setRadius(accuracy);
        }

        const best = nearest(lat, lng);
        const lowAccuracy = accuracy > maxAccuracy;
        let text = `Akurasi GPS ±${Math.round(accuracy)} m`;
        let tone = 'secondary';

        if (!best) {
            text += ' · Anda belum ditugaskan ke lokasi absensi.';
            tone = 'danger';
        } else if (best.margin > 0) {
            text += ` · ${Math.round(best.distance)} m dari ${best.loc.name} (di luar radius ${best.loc.radius} m)`;
            tone = 'danger';
        } else {
            text += ` · Di dalam radius ${best.loc.name} (${Math.round(best.distance)} m)`;
            tone = lowAccuracy ? 'warning' : 'success';
        }
        if (lowAccuracy) text += ' · Akurasi rendah, pindah ke area terbuka.';

        geoStatus.className = `alert alert-${tone} py-2 mb-3`;
        geoStatus.textContent = text;
        current.inside = Boolean(best && best.margin <= 0) && !lowAccuracy;
        updateSubmit();
    }

    function onGeoError(error) {
        current = null;
        const messages = {
            1: 'Izin lokasi ditolak. Aktifkan izin lokasi untuk situs ini di browser lalu muat ulang halaman.',
            2: 'Lokasi tidak tersedia. Pastikan GPS perangkat aktif.',
            3: 'Mendeteksi lokasi terlalu lama. Pindah ke area terbuka lalu coba lagi.',
        };
        geoStatus.className = 'alert alert-danger py-2 mb-3';
        geoStatus.textContent = messages[error.code] ?? 'Lokasi tidak dapat dideteksi.';
        updateSubmit();
    }

    if (navigator.geolocation) {
        const watchId = navigator.geolocation.watchPosition(onPosition, onGeoError, {
            enableHighAccuracy: true, maximumAge: 5000, timeout: 20000,
        });
        window.addEventListener('pagehide', () => navigator.geolocation.clearWatch(watchId));
    } else {
        onGeoError({ code: 2 });
    }

    /* ---- kamera / selfie ---- */
    async function startCamera() {
        try {
            stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: 'user', width: { ideal: 720 }, height: { ideal: 960 } },
                audio: false,
            });
            video.srcObject = stream;
            $('cameraBox').classList.remove('d-none');
            $('startCamera').classList.add('d-none');
        } catch {
            toast('Kamera tidak dapat dibuka. Gunakan tombol "Pilih foto".', 'danger');
            $('fallbackBox').classList.remove('d-none');
        }
    }

    function stopCamera() {
        stream?.getTracks().forEach((track) => track.stop());
        stream = null;
        $('cameraBox').classList.add('d-none');
    }

    function setSelfie(blob) {
        selfieBlob = blob;
        if (preview.dataset.url) URL.revokeObjectURL(preview.dataset.url);
        preview.dataset.url = URL.createObjectURL(blob);
        preview.src = preview.dataset.url;
        $('previewBox').classList.remove('d-none');
        $('startCamera').classList.add('d-none');
        updateSubmit();
    }

    function drawToBlob(source, width, height) {
        const scale = Math.min(1, 720 / Math.max(width, height));
        canvas.width = Math.round(width * scale);
        canvas.height = Math.round(height * scale);
        canvas.getContext('2d').drawImage(source, 0, 0, canvas.width, canvas.height);

        return new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.82));
    }

    $('startCamera')?.addEventListener('click', startCamera);
    $('captureBtn')?.addEventListener('click', async () => {
        if (!video.videoWidth) return;
        const blob = await drawToBlob(video, video.videoWidth, video.videoHeight);
        stopCamera();
        if (blob) setSelfie(blob);
    });
    $('retakeBtn')?.addEventListener('click', () => {
        selfieBlob = null;
        $('previewBox').classList.add('d-none');
        $('startCamera').classList.remove('d-none');
        updateSubmit();
        startCamera();
    });
    $('selfieFile')?.addEventListener('change', async (event) => {
        const file = event.target.files[0];
        if (!file) return;
        try {
            const bitmap = await createImageBitmap(file);
            const blob = await drawToBlob(bitmap, bitmap.width, bitmap.height);
            if (blob) setSelfie(blob);
        } catch {
            toast('Foto tidak dapat dibaca. Pilih file gambar lain.', 'danger');
        }
    });
    window.addEventListener('pagehide', stopCamera);

    /* ---- kirim ---- */
    function showError(message) {
        formError.textContent = message;
        formError.classList.toggle('d-none', !message);
    }

    function updateSubmit() {
        const ready = current && current.inside && (!selfieRequired || selfieBlob) && !busy;
        submitBtn.disabled = !ready;
        $('submitHint').textContent = ready ? '' : hint();
    }

    function hint() {
        if (!current) return 'Menunggu lokasi GPS...';
        if (!current.inside) return 'Anda harus berada di dalam radius lokasi absensi dengan akurasi GPS yang baik.';
        if (selfieRequired && !selfieBlob) return 'Ambil foto selfie terlebih dulu.';
        return '';
    }

    submitBtn.addEventListener('click', async () => {
        if (busy || !current) return;
        busy = true;
        showError('');
        updateSubmit();
        submitBtn.dataset.label ??= submitBtn.textContent;
        submitBtn.textContent = 'Menyimpan...';

        const data = new FormData();
        data.append('latitude', current.lat);
        data.append('longitude', current.lng);
        data.append('accuracy', current.accuracy);
        if (selfieBlob) data.append('selfie', selfieBlob, 'selfie.jpg');

        try {
            const response = await fetch(actionUrl, {
                method: 'POST',
                body: data,
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf },
            });
            const body = await response.json().catch(() => ({}));

            if (response.ok) {
                toast(body.message ?? 'Absensi tersimpan.');
                setTimeout(() => window.location.reload(), 1000);
                return;
            }

            const firstError = body.errors ? Object.values(body.errors)[0]?.[0] : null;
            showError(body.message ?? firstError ?? 'Absensi gagal disimpan. Coba lagi.');
        } catch {
            showError('Koneksi bermasalah. Periksa jaringan Anda lalu coba lagi.');
        } finally {
            busy = false;
            submitBtn.textContent = submitBtn.dataset.label;
            updateSubmit();
        }
    });

    updateSubmit();
}
