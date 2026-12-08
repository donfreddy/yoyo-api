/** Public trip-share page: follows the driver until the trip ends. */
import { createMap, dot, L } from './map';

const element = document.getElementById('trip-map');
if (element) {
    const status = document.getElementById('trip-status');
    const vehicle = document.getElementById('trip-vehicle');
    let map;
    let driverMarker;

    const refresh = async () => {
        const response = await fetch(element.dataset.url, { headers: { Accept: 'application/json' } });
        const body = await response.json();

        if (!response.ok) {
            status.textContent = body.message;
            element.classList.add('opacity-40');
            return false;
        }

        const trip = body.data;
        if (!map) {
            map = createMap(element, [trip.pickup.lat, trip.pickup.lng], 14);
            L.marker([trip.pickup.lat, trip.pickup.lng], { icon: dot('#10b981') }).addTo(map);
            if (trip.drop) L.marker([trip.drop.lat, trip.drop.lng], { icon: dot('#ef4444') }).addTo(map);
        }

        status.textContent = element.dataset[`status${trip.status.charAt(0).toUpperCase()}${trip.status.slice(1)}`] ?? trip.status;
        vehicle.textContent = trip.vehicle ? `${trip.driver?.first_name ?? ''} · ${trip.vehicle.display_name} · ${trip.vehicle.plate_number}` : '';

        if (trip.driver?.lat) {
            const position = [trip.driver.lat, trip.driver.lng];
            driverMarker ??= L.marker(position, { icon: dot('#3b82f6', 18) }).addTo(map);
            driverMarker.setLatLng(position);
            map.panTo(position);
        }

        return trip.refresh_seconds;
    };

    const loop = async () => {
        const seconds = await refresh();
        if (seconds) setTimeout(loop, seconds * 1000);
    };
    loop();
}
