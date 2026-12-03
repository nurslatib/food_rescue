import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import markerIcon from 'leaflet/dist/images/marker-icon.png';
import markerIcon2x from 'leaflet/dist/images/marker-icon-2x.png';
import markerShadow from 'leaflet/dist/images/marker-shadow.png';

// Leaflet ищет картинки маркера рядом со своим CSS. После сборки Vite
// файлы лежат в другом месте, поэтому пути указываем явно.
delete L.Icon.Default.prototype._getIconUrl;
L.Icon.Default.mergeOptions({
    iconUrl: markerIcon,
    iconRetinaUrl: markerIcon2x,
    shadowUrl: markerShadow,
});

function addOsmTiles(map) {
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
    }).addTo(map);
}

document.addEventListener('alpine:init', () => {
    // Выбор точки заведения: маркер можно перетащить, кликнуть по карте
    // или взять координаты из браузера.
    window.Alpine.data('locationPicker', ({ lat, lng, zoom, deniedMessage }) => {
        // Карту и маркер держим вне реактивных данных Alpine:
        // Alpine оборачивает свойства в Proxy, а Leaflet с этим ломается.
        let map = null;
        let marker = null;

        return {
            error: '',
            locating: false,

            init() {
                map = L.map(this.$refs.map).setView([lat, lng], zoom);
                addOsmTiles(map);

                marker = L.marker([lat, lng], { draggable: true }).addTo(map);
                marker.on('dragend', () => this.save(marker.getLatLng()));
                map.on('click', (event) => this.moveTo(event.latlng, map.getZoom()));
            },

            destroy() {
                map?.remove();
            },

            moveTo(latlng, newZoom) {
                marker.setLatLng(latlng);
                map.setView(latlng, newZoom);
                this.save(latlng);
            },

            save(latlng) {
                // 6 знаков после запятой — столько хранит колонка decimal(9,6), это ~10 см.
                this.$wire.lat = Number(latlng.lat.toFixed(6));
                this.$wire.lng = Number(latlng.lng.toFixed(6));
            },

            useMyLocation() {
                if (!navigator.geolocation) {
                    this.error = deniedMessage;
                    return;
                }

                this.error = '';
                this.locating = true;

                navigator.geolocation.getCurrentPosition(
                    (position) => {
                        this.locating = false;
                        this.moveTo({ lat: position.coords.latitude, lng: position.coords.longitude }, 17);
                    },
                    () => {
                        this.locating = false;
                        this.error = deniedMessage;
                    },
                    { enableHighAccuracy: true, timeout: 10000 },
                );
            },
        };
    });
});
