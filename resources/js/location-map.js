import { L, addTiles } from './map-setup';
import { toast } from './ui';

const mapEl = document.getElementById('locationMap');
const latInput = document.getElementById('latitude');
const lngInput = document.getElementById('longitude');
const radiusInput = document.getElementById('radius_m');

if (mapEl && latInput && lngInput && radiusInput) {
    const initialLat = parseFloat(latInput.value);
    const initialLng = parseFloat(lngInput.value);
    const hasPoint = Number.isFinite(initialLat) && Number.isFinite(initialLng);

    const map = L.map(mapEl).setView(hasPoint ? [initialLat, initialLng] : [-2.5, 118], hasPoint ? 17 : 5);
    addTiles(map);

    let marker = null;
    let circle = null;

    const radius = () => {
        const value = parseInt(radiusInput.value, 10);
        return Number.isFinite(value) && value > 0 ? value : 100;
    };

    function place(latlng, { fromInputs = false } = {}) {
        if (!marker) {
            marker = L.marker(latlng, { draggable: true }).addTo(map);
            circle = L.circle(latlng, { radius: radius(), color: '#0e5a4b', fillColor: '#0e5a4b', fillOpacity: 0.15 }).addTo(map);
            marker.on('drag', (event) => place(event.target.getLatLng()));
        } else {
            marker.setLatLng(latlng);
            circle.setLatLng(latlng);
        }

        if (!fromInputs) {
            latInput.value = latlng.lat.toFixed(7);
            lngInput.value = latlng.lng.toFixed(7);
        }
    }

    if (hasPoint) place(L.latLng(initialLat, initialLng), { fromInputs: true });

    map.on('click', (event) => place(event.latlng));

    const syncFromInputs = () => {
        const lat = parseFloat(latInput.value);
        const lng = parseFloat(lngInput.value);
        if (Number.isFinite(lat) && Number.isFinite(lng) && Math.abs(lat) <= 90 && Math.abs(lng) <= 180) {
            const latlng = L.latLng(lat, lng);
            place(latlng, { fromInputs: true });
            map.setView(latlng, Math.max(map.getZoom(), 16));
        }
    };
    latInput.addEventListener('change', syncFromInputs);
    lngInput.addEventListener('change', syncFromInputs);
    radiusInput.addEventListener('input', () => circle?.setRadius(radius()));

    document.getElementById('useMyLocation')?.addEventListener('click', () => {
        if (!navigator.geolocation) {
            toast('Browser Anda tidak mendukung GPS.', 'danger');
            return;
        }
        navigator.geolocation.getCurrentPosition(
            (position) => {
                const latlng = L.latLng(position.coords.latitude, position.coords.longitude);
                place(latlng);
                map.setView(latlng, 18);
            },
            () => toast('Lokasi tidak dapat diambil. Izinkan akses lokasi di browser.', 'danger'),
            { enableHighAccuracy: true, timeout: 15000 },
        );
    });
}
