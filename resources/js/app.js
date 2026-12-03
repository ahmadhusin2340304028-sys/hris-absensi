import './bootstrap';
import * as bootstrap from 'bootstrap';
import 'bootstrap-icons/font/bootstrap-icons.css';
import './ui';

window.bootstrap = bootstrap;

// Modul berat dimuat hanya di halaman yang memakainya.
if (document.getElementById('attendanceChart')) {
    import('./dashboard');
}
if (document.getElementById('locationMap')) {
    import('./location-map');
}
if (document.getElementById('attendanceApp')) {
    import('./attendance');
}
