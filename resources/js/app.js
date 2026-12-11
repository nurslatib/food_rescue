import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import markerIcon from 'leaflet/dist/images/marker-icon.png';
import markerIcon2x from 'leaflet/dist/images/marker-icon-2x.png';
import markerShadow from 'leaflet/dist/images/marker-shadow.png';
import './video-background';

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

/**
 * Подпись маркера собираем через DOM и textContent, а не строкой HTML:
 * названия заведений вводят люди, и в них может оказаться разметка.
 */
function offerPopup(point, linkText) {
    const box = document.createElement('div');

    const partner = document.createElement('div');
    partner.className = 'text-xs text-zinc-500';
    partner.textContent = point.partner;

    const title = document.createElement('div');
    title.className = 'font-semibold';
    title.textContent = `${point.title} · ${point.price}`;

    const link = document.createElement('a');
    link.href = point.url;
    link.textContent = linkText;

    box.append(partner, title, link);

    return box;
}

document.addEventListener('alpine:init', () => {
    // Карта ленты: маркер на каждый офер, по клику — подпись со ссылкой на карточку.
    window.Alpine.data('offersMap', ({ points, center, zoom, linkText }) => {
        let map = null;

        return {
            init() {
                map = L.map(this.$el).setView(center, zoom);
                addOsmTiles(map);

                const markers = points.map((point) =>
                    L.marker([point.lat, point.lng]).addTo(map).bindPopup(offerPopup(point, linkText)),
                );

                // Показываем все точки сразу, если их больше одной.
                if (markers.length > 1) {
                    map.fitBounds(L.featureGroup(markers).getBounds().pad(0.1));
                }
            },

            destroy() {
                map?.remove();
            },
        };
    });

    // Карта в карточке офера: одна точка, без перетаскивания.
    window.Alpine.data('pointMap', ({ lat, lng, zoom }) => {
        let map = null;

        return {
            init() {
                map = L.map(this.$el).setView([lat, lng], zoom);
                addOsmTiles(map);
                L.marker([lat, lng]).addTo(map);
            },

            destroy() {
                map?.remove();
            },
        };
    });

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
