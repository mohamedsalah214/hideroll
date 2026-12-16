/**
 * Photos on a map. Places come from EXIF and are decrypted in the browser;
 * only map tiles are fetched from the tile server (set HIDEROLL_MAP_TILES).
 */
import L from 'leaflet';
import { tc } from './i18n.js';

export function mapPage(tiles) {
    let map = null;
    let layer = null;

    return {
        selected: [],
        open: null,
        original: null,

        get lib() {
            return this.$store.library;
        },

        get located() {
            this.lib.version;
            return this.lib.list('all').filter((item) => item.meta.lat !== null && item.meta.lat !== undefined);
        },

        init() {
            this.$watch('$store.library.state', (state) => state === 'ready' && this.draw());
            if (this.lib.state === 'ready') this.$nextTick(() => this.draw());
        },

        draw() {
            if (!map) {
                L.Icon.Default.imagePath = '/vendor/leaflet/images/';
                map = L.map(this.$refs.map, { zoomControl: true, worldCopyJump: true }).setView([26.8, 30.8], 3);
                L.tileLayer(tiles.url, { maxZoom: 19, attribution: tiles.attribution }).addTo(map);
            }

            layer?.remove();
            layer = L.layerGroup().addTo(map);

            // One marker per place (rounded to ~100 m), sized by how many photos it holds.
            const places = new Map();
            for (const item of this.located) {
                const key = `${item.meta.lat.toFixed(3)},${item.meta.lng.toFixed(3)}`;
                if (!places.has(key)) places.set(key, { lat: item.meta.lat, lng: item.meta.lng, items: [] });
                places.get(key).items.push(item);
            }

            for (const place of places.values()) {
                const size = Math.min(54, 30 + Math.log2(place.items.length) * 6);
                const icon = L.divIcon({
                    className: '',
                    iconSize: [size, size],
                    html: `<span class="flex size-full items-center justify-center rounded-full border-[3px] border-white bg-gradient-to-br from-brand-500 to-fuchsia-500 text-xs font-bold text-white shadow-lg">${place.items.length}</span>`,
                });
                L.marker([place.lat, place.lng], { icon }).addTo(layer).on('click', () => (this.selected = place.items));
            }

            const focus = location.hash.slice(1).split(',').map(Number);
            if (focus.length === 2 && focus.every(Number.isFinite)) {
                map.setView(focus, 15);
            } else if (places.size) {
                map.fitBounds(L.latLngBounds([...places.values()].map((p) => [p.lat, p.lng])).pad(0.2), { maxZoom: 13 });
            }
        },

        countLabel() {
            return tc('{0} No photos with a place yet|{1} :count photo with a place|[2,*] :count photos with a place', this.located.length);
        },

        thumb(el, item) {
            this.lib.thumbUrl(item).then((url) => url && ((el.src = url), el.classList.remove('opacity-0')));
        },

        async show(item) {
            this.open = item;
            this.original = null;
            this.original = await this.lib.originalUrl(item);
        },
    };
}
