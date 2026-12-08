/** Shared Leaflet helpers for the admin live map and the public trip-share page. */
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

/** Tiles come from the element's data-tile-url / data-tile-attribution (config ridex.map.tile_*). */
export function createMap(element, center, zoom = 13) {
    const map = L.map(element, { zoomControl: true }).setView(center, zoom);
    L.tileLayer(element.dataset.tileUrl, {
        maxZoom: 19,
        attribution: element.dataset.tileAttribution,
    }).addTo(map);

    return map;
}

export function dot(color, size = 14) {
    return L.divIcon({
        className: '',
        html: `<span style="display:block;width:${size}px;height:${size}px;border-radius:50%;background:${color};border:2px solid #fff;box-shadow:0 0 0 1px rgba(0,0,0,.25)"></span>`,
        iconSize: [size, size],
        iconAnchor: [size / 2, size / 2],
    });
}

export { L };
