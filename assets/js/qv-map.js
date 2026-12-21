// Mapa del viaje: soporta Google Maps y OpenStreetMap (Leaflet)
let qvMapaIniciado = false;

const QV_PIN_ORIGEN_COLOR = "#54B435";
const QV_PIN_DESTINO_COLOR = "#D9534F";

function qvPinSvg(color, letra) {
    return '<svg width="32" height="42" viewBox="0 0 32 42" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">' +
        '<path d="M16 1C7.7 1 1 7.7 1 16c0 11 15 25 15 25s15-14 15-25C31 7.7 24.3 1 16 1Z" fill="' + color + '" stroke="#ffffff" stroke-width="2"/>' +
        '<circle cx="16" cy="16" r="9.5" fill="#ffffff"/>' +
        '<text x="16" y="20.5" text-anchor="middle" font-family="Arial, Helvetica, sans-serif" font-size="12" font-weight="700" fill="' + color + '">' + letra + '</text>' +
        '</svg>';
}

function qvLeafletPinIcon(color, letra) {
    return L.divIcon({
        className: "qv-map-pin-icon",
        html: '<div class="qv-map-pin">' + qvPinSvg(color, letra) + '</div>',
        iconSize: [32, 42],
        iconAnchor: [16, 42],
        popupAnchor: [0, -36]
    });
}

function qvGooglePinIcon(color, letra) {
    const svg = qvPinSvg(color, letra);
    return {
        url: "data:image/svg+xml;charset=UTF-8," + encodeURIComponent(svg),
        scaledSize: new google.maps.Size(32, 42),
        anchor: new google.maps.Point(16, 42)
    };
}

function qvProveedorMapa() {
    return (window.qvMapData && qvMapData.provider) || "google";
}

function qvMapaListo() {
    if (qvProveedorMapa() === "osm") {
        return typeof L !== "undefined" && typeof L.map === "function";
    }
    return typeof google !== "undefined" && google.maps && google.maps.LatLngBounds && google.maps.Map;
}

function qvIniciarMapa() {
    if (qvMapaIniciado) return false;
    if (!qvMapaListo()) return false;
    qvMapaIniciado = true;
    if (qvProveedorMapa() === "osm") {
        qvTrazoMapaOsm();
    } else {
        qvTrazoMapa();
    }
    return true;
}

// Callback que Google Maps invoca cuando la API terminó de inicializar (loading=async&callback=qvGmapsCallback)
window.qvGmapsCallback = qvIniciarMapa;

function qvArrancarMapa() {
    qvIniciarMapa();
    // Respaldo por si el callback asíncrono aún no se disparó
    let intentos = 0;
    const intervalo = setInterval(function() {
        if (qvIniciarMapa() || intentos++ > 30) {
            clearInterval(intervalo);
        }
    }, 200);
}

if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", qvArrancarMapa);
} else {
    qvArrancarMapa();
}

function qvLeerCoordenadasMapa(mapContainer) {
    const origenLat = parseFloat(mapContainer.dataset.origenLat);
    const origenLng = parseFloat(mapContainer.dataset.origenLng);
    const destinoLat = parseFloat(mapContainer.dataset.destinoLat);
    const destinoLng = parseFloat(mapContainer.dataset.destinoLng);

    if (!origenLat || !origenLng || !destinoLat || !destinoLng) {
        console.warn("Faltan coordenadas para mostrar el mapa del viaje.");
        return null;
    }
    return { origenLat, origenLng, destinoLat, destinoLng };
}

// ------------------------------------------------------------------
// OpenStreetMap (Leaflet + tiles OSM + ruta por OSRM vía AJAX)
// ------------------------------------------------------------------
function qvTrazoMapaOsm() {
    const mapContainer = document.getElementById("qvChipMap");
    if (!mapContainer) return;

    const coords = qvLeerCoordenadasMapa(mapContainer);
    if (!coords) return;

    const { origenLat, origenLng, destinoLat, destinoLng } = coords;

    const map = L.map(mapContainer, { scrollWheelZoom: false });
    L.tileLayer(
        (window.qvMapData && qvMapData.tilesUrl) || "https://tile.openstreetmap.org/{z}/{x}/{y}.png",
        {
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
            maxZoom: 19
        }
    ).addTo(map);

    L.marker([origenLat, origenLng], { icon: qvLeafletPinIcon(QV_PIN_ORIGEN_COLOR, "A") }).addTo(map).bindPopup("A · Origen");
    L.marker([destinoLat, destinoLng], { icon: qvLeafletPinIcon(QV_PIN_DESTINO_COLOR, "B") }).addTo(map).bindPopup("B · Destino");

    map.fitBounds(L.latLngBounds([origenLat, origenLng], [destinoLat, destinoLng]), { padding: [20, 20] });

    if (!window.qvMapData || !qvMapData.ajaxurl || !qvMapData.nonce) return;

    const body = new FormData();
    body.append("action", "qv_mapa_route");
    body.append("nonce", qvMapData.nonce);
    body.append("origin_lat", origenLat);
    body.append("origin_lng", origenLng);
    body.append("dest_lat", destinoLat);
    body.append("dest_lng", destinoLng);

    fetch(qvMapData.ajaxurl, { method: "POST", credentials: "same-origin", body })
        .then(r => r.json())
        .then(res => {
            if (!res || !res.success || !res.data || !Array.isArray(res.data.geometry)) return;
            const geometry = res.data.geometry;
            if (geometry.length < 2) return;
            const line = L.polyline(geometry, { color: "#007bff", weight: 4 }).addTo(map);
            map.fitBounds(line.getBounds(), { padding: [20, 20] });
        })
        .catch(err => console.error("Error al trazar ruta OSM:", err));
}

// ------------------------------------------------------------------
// Google Maps (Directions + marcadores A/B)
// ------------------------------------------------------------------
function qvTrazoMapa() {
    const mapContainer = document.getElementById("qvChipMap");
    if (!mapContainer) return;

    const coords = qvLeerCoordenadasMapa(mapContainer);
    if (!coords) return;

    const { origenLat, origenLng, destinoLat, destinoLng } = coords;

    // Inicializar el mapa centrado entre ambos puntos
    const bounds = new google.maps.LatLngBounds();
    const map = new google.maps.Map(mapContainer, {
        zoom: 8,
        mapTypeId: "roadmap"
    });

    const origenPos = new google.maps.LatLng(origenLat, origenLng);
    const destinoPos = new google.maps.LatLng(destinoLat, destinoLng);

    // Crear marcadores con pin SVG y etiquetas A/B
    const markerOrigen = new google.maps.Marker({
        position: origenPos,
        map,
        icon: qvGooglePinIcon(QV_PIN_ORIGEN_COLOR, "A"),
        title: "Origen (A)"
    });

    const markerDestino = new google.maps.Marker({
        position: destinoPos,
        map,
        icon: qvGooglePinIcon(QV_PIN_DESTINO_COLOR, "B"),
        title: "Destino (B)"
    });

    bounds.extend(origenPos);
    bounds.extend(destinoPos);
    map.fitBounds(bounds);

    // Trazar la ruta entre origen y destino
    const directionsService = new google.maps.DirectionsService();
    const directionsRenderer = new google.maps.DirectionsRenderer({
        map,
        suppressMarkers: true,
        polylineOptions: { strokeColor: "#007bff", strokeWeight: 4 }
    });

    directionsService.route(
        {
            origin: origenPos,
            destination: destinoPos,
            travelMode: google.maps.TravelMode.DRIVING
        },
        (result, status) => {
            if (status === "OK") {
                directionsRenderer.setDirections(result);
            } else {
                console.error("Error al trazar ruta:", status);
            }
        }
    );
}
