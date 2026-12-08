/**
 * Zones overview map, the zone polygon editor and the city centre picker. Zone names are admin-entered,
 * so tooltips are built from text nodes, never parsed as HTML.
 */
import { createMap, dot, L } from './map';

const COLORS = { zone: '#0f9d58', airport: '#8b5cf6', inactive: '#9ca3af', editing: '#2563eb' };
const FIT_PADDING = [24, 24];
const DECIMALS = 7;

const latLngs = (points) => points.map((point) => [point.lat, point.lng]);
const label = (text) => Object.assign(document.createElement('span'), { textContent: text });
const zoneStyle = (zone) => {
    const color = !zone.active ? COLORS.inactive : zone.airport ? COLORS.airport : COLORS.zone;
    return { color, weight: 2, fillOpacity: zone.active ? 0.15 : 0.05, dashArray: zone.active ? null : '6 6' };
};

const overview = document.getElementById('zones-map');
if (overview) {
    const map = createMap(overview, JSON.parse(overview.dataset.center), 11);
    const shapes = JSON.parse(overview.dataset.zones).map((zone) => {
        const shape = L.polygon(latLngs(zone.coordinates), zoneStyle(zone)).addTo(map).bindTooltip(label(zone.name), { sticky: true });
        if (zone.url) shape.on('click', () => window.location.assign(zone.url));
        return shape;
    });
    if (shapes.length) map.fitBounds(L.featureGroup(shapes).getBounds(), { padding: FIT_PADDING });
}

const editor = document.getElementById('zone-editor');
if (editor) {
    const input = document.getElementById(editor.dataset.input);
    const maxPoints = Number(editor.dataset.maxPoints);
    const map = createMap(editor, JSON.parse(editor.dataset.center), 12);
    map.doubleClickZoom.disable(); // quick clicks add points; they must not also zoom the map
    let points = JSON.parse(input.value || '[]').map((point) => L.latLng(point.lat, point.lng));

    JSON.parse(editor.dataset.zones).forEach((zone) => {
        L.polygon(latLngs(zone.coordinates), { ...zoneStyle({ ...zone, active: false }), interactive: false }).addTo(map);
    });

    const shape = L.polygon([], { color: COLORS.editing, weight: 2, fillOpacity: 0.15 }).addTo(map);
    const handles = L.layerGroup().addTo(map);
    const save = () => {
        input.value = JSON.stringify(points.map((point) => ({ lat: +point.lat.toFixed(DECIMALS), lng: +point.lng.toFixed(DECIMALS) })));
    };
    const render = () => {
        shape.setLatLngs(points);
        handles.clearLayers();
        points.forEach((point, index) => {
            L.marker(point, { icon: dot(COLORS.editing), draggable: true, title: editor.dataset.pointHint })
                .on('drag', (event) => { points[index] = event.target.getLatLng(); shape.setLatLngs(points); })
                .on('dragend', save)
                .on('click', () => { points.splice(index, 1); render(); save(); })
                .addTo(handles);
        });
    };

    // A new point goes where it lengthens the outline least, so a click near an edge refines that edge.
    const insertAt = (point) => {
        let best = points.length;
        let bestCost = Infinity;
        if (points.length >= 3) {
            points.forEach((from, index) => {
                const to = points[(index + 1) % points.length];
                const cost = map.distance(from, point) + map.distance(point, to) - map.distance(from, to);
                if (cost < bestCost) [best, bestCost] = [index + 1, cost];
            });
        }
        return best;
    };

    map.on('click', (event) => {
        if (points.length >= maxPoints) return;
        points.splice(insertAt(event.latlng), 0, event.latlng);
        render();
        save();
    });

    document.querySelector('[data-zone-clear]')?.addEventListener('click', () => { points = []; render(); save(); });

    const citySelect = document.getElementById(editor.dataset.citySelect);
    const cityCenters = JSON.parse(editor.dataset.cityCenters);
    citySelect?.addEventListener('change', () => {
        if (!points.length && cityCenters[citySelect.value]) map.setView(cityCenters[citySelect.value], 12);
    });

    render();
    if (points.length) map.fitBounds(L.latLngBounds(points), { padding: FIT_PADDING });
}

const picker = document.getElementById('city-center-picker');
if (picker) {
    const [latInput, lngInput] = [document.getElementById(picker.dataset.latInput), document.getElementById(picker.dataset.lngInput)];
    const current = () => [parseFloat(latInput.value), parseFloat(lngInput.value)];
    const map = createMap(picker, Number.isFinite(current()[0]) && Number.isFinite(current()[1]) ? current() : JSON.parse(picker.dataset.center), 11);
    const marker = L.marker(map.getCenter(), { icon: dot(COLORS.editing, 16), draggable: true }).addTo(map);
    const place = (latLng) => {
        marker.setLatLng(latLng);
        latInput.value = latLng.lat.toFixed(DECIMALS);
        lngInput.value = latLng.lng.toFixed(DECIMALS);
    };

    map.on('click', (event) => place(event.latlng));
    marker.on('dragend', () => place(marker.getLatLng()));
    [latInput, lngInput].forEach((field) => field.addEventListener('change', () => {
        const [lat, lng] = current();
        if (Number.isFinite(lat) && Number.isFinite(lng)) { marker.setLatLng([lat, lng]); map.panTo([lat, lng]); }
    }));
}
