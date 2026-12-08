/** Admin live map: polls data-url and redraws drivers and active rides, with a countdown to the next update. */
import { createMap, dot, L } from './map';

const COLORS = { free: '#10b981', on_trip: '#3b82f6', stale: '#9ca3af', searching: '#f59e0b', ride: '#8b5cf6' };
const TICK_MS = 1000;

const element = document.getElementById('live-map');
if (element) {
    const map = createMap(element, JSON.parse(element.dataset.center), 12);
    const layer = L.layerGroup().addTo(map);
    const counters = document.querySelectorAll('[data-counter]');
    const countdown = document.querySelector('[data-countdown]');
    const countdownIcon = document.querySelector('[data-countdown-icon]');
    const refreshSeconds = Number(element.dataset.refreshSeconds);

    // Built from text nodes: names and vehicle details are user-entered, so never parse them as HTML.
    const popup = (title, detail, url) => {
        const heading = document.createElement('b');
        heading.textContent = title;
        const link = document.createElement('a');
        link.href = url;
        link.textContent = element.dataset.viewLabel;
        const content = document.createElement('div');
        content.append(heading, document.createElement('br'), detail ?? '', document.createElement('br'), link);
        return content;
    };

    const refresh = async () => {
        const response = await fetch(element.dataset.url, { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error(`Live map update failed (HTTP ${response.status})`);
        const data = await response.json();

        layer.clearLayers();
        data.drivers.forEach((d) => {
            L.marker([d.lat, d.lng], { icon: dot(COLORS[d.state]) })
                .bindPopup(popup(d.name, d.vehicle, d.url))
                .addTo(layer);
        });
        data.rides.forEach((r) => {
            L.marker([r.lat, r.lng], { icon: dot(r.status === 'searching' ? COLORS.searching : COLORS.ride, 10) })
                .bindPopup(popup(r.booking_number, r.status_label, r.url))
                .addTo(layer);
        });
        counters.forEach((el) => (el.textContent = data.counts[el.dataset.counter] ?? 0));
    };

    // One timer drives both the countdown and the refresh, so the number shown is always the real wait.
    let remaining = 0;
    let failed = false;
    const tick = async () => {
        if (remaining <= 0) {
            countdown.textContent = element.dataset.updatingLabel;
            countdownIcon.classList.add('animate-spin');
            try {
                await refresh();
                failed = false;
            } catch (error) {
                console.error(error); // e.g. an expired admin session: keep retrying and say so on the page
                failed = true;
            }
            countdownIcon.classList.remove('animate-spin');
            remaining = refreshSeconds;
        }
        countdown.textContent = (failed ? element.dataset.failedLabel : element.dataset.nextLabel).replace(':s', remaining);
        remaining -= 1;
        setTimeout(tick, TICK_MS);
    };
    tick();
}
