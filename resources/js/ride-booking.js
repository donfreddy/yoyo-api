/**
 * Phone booking map: the selected point (pickup or destination) moves to where the admin clicks, and either marker can be
 * dragged. Each point writes its coordinates into the form's hidden fields.
 */
import { createMap, dot, L } from './map';

const COLORS = { pickup: '#10b981', drop: '#ef4444' };
const ZOOM = 13;
const DECIMALS = 7;

const element = document.getElementById('ride-booking-map');
if (element) {
    const map = createMap(element, JSON.parse(element.dataset.center), ZOOM);
    const fields = (point) => [document.getElementById(`${point}_lat`), document.getElementById(`${point}_lng`)];
    const markers = {};
    let active = 'pickup';

    const place = (point, latLng) => {
        const [lat, lng] = fields(point);
        lat.value = latLng.lat.toFixed(DECIMALS);
        lng.value = latLng.lng.toFixed(DECIMALS);
        if (!markers[point]) {
            markers[point] = L.marker(latLng, { icon: dot(COLORS[point], 18), draggable: true }).addTo(map);
            markers[point].on('dragend', () => place(point, markers[point].getLatLng()));
        } else {
            markers[point].setLatLng(latLng);
        }
    };

    // Points already in the form (validation errors, "Book again") are drawn on load.
    ['pickup', 'drop'].forEach((point) => {
        const [lat, lng] = fields(point);
        if (lat.value && lng.value) place(point, L.latLng(Number(lat.value), Number(lng.value)));
    });
    const bounds = Object.values(markers).map((marker) => marker.getLatLng());
    if (bounds.length > 1) map.fitBounds(L.latLngBounds(bounds), { padding: [32, 32] });

    document.querySelectorAll('[data-booking-point]').forEach((button) => {
        button.addEventListener('click', () => {
            active = button.dataset.bookingPoint;
            document.querySelectorAll('[data-booking-point]').forEach((other) => other.setAttribute('aria-pressed', String(other === button)));
        });
    });
    map.on('click', (event) => place(active, event.latlng));
}
