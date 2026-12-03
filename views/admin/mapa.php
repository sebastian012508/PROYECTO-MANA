<?php
require_once __DIR__ . '/../../app/helpers/auth.php';
require_role('ADMIN');
require_once __DIR__ . '/../../config/app.php';

$pageTitle = 'Mapa de conductores';
require __DIR__ . '/../layouts/header.php';
?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<link rel="stylesheet" href="<?= htmlspecialchars(APP_BASE_URL) ?>/public/css/admin_neon.css">

<div class="admin-neon-green">
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
 <div>
  <div class="text-uppercase small text-success fw-bold">Administración</div>
  <h1 class="fw-bold">Mapa de conductores</h1>
  <p class="muted mb-0">Ubicación compartida y rutas designadas por los conductores.</p>
 </div>
 <a href="index.php" class="btn btn-outline-secondary">Volver al panel</a>
</div>

<div class="row g-3">
 <div class="col-lg-9">
  <div class="card panel-card p-2">
   <div id="mapa" style="height:70vh;border-radius:14px"></div>
  </div>
 </div>
 <div class="col-lg-3">
  <div class="card panel-card p-3">
   <h5 class="mb-1">Conductores</h5>
   <div id="actualizado" class="small muted mb-2">Cargando…</div>
   <div class="small muted mb-3">
    <span style="color:#00ff88">●</span> Ubicación actual &nbsp;
    <span style="color:#22c55e">●</span> Inicio &nbsp;
    <span style="color:#ef4444">●</span> Llegada
   </div>
   <div id="lista" class="d-grid gap-2"></div>
  </div>
 </div>
</div>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
(function () {
    const URL_DATOS = 'ubicaciones.php';
    const URL_RUTAS = 'rutas_activas.php';
    const REFRESCO_MS = 10000;
    const ACTIVO_SEG = 120;
    const ALERTA_SEG = 120;

    const mapa = L.map('mapa').setView([-16.5, -68.15], 12);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; Colaboradores de <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
    }).addTo(mapa);

    const marcadores = {};
    const rutas = {};
    const capasRutaDesignada = {};
    const cacheOsrm = {};
    let rutasPorUsuario = {};
    let primeraCarga = true;

    function esc(t) {
        const d = document.createElement('div');
        d.textContent = (t === null || t === undefined) ? '' : t;
        return d.innerHTML;
    }
    function hace(seg) {
        seg = Number(seg) || 0;
        if (seg < 60) return 'hace ' + seg + ' s';
        if (seg < 3600) return 'hace ' + Math.floor(seg / 60) + ' min';
        return 'hace ' + Math.floor(seg / 3600) + ' h';
    }

    async function obtenerGeometriaRuta(oLat, oLng, dLat, dLng) {
        const key = `${oLat},${oLng};${dLat},${dLng}`;
        if (cacheOsrm[key]) return cacheOsrm[key];
        const fallback = [[oLat, oLng], [dLat, dLng]];
        try {
            const url = `https://router.project-osrm.org/route/v1/driving/${oLng},${oLat};${dLng},${dLat}?overview=full&geometries=geojson`;
            const resp = await fetch(url);
            const data = await resp.json();
            if (data.code === 'Ok' && data.routes && data.routes[0] && data.routes[0].geometry) {
                const coords = data.routes[0].geometry.coordinates.map(c => [c[1], c[0]]);
                cacheOsrm[key] = coords;
                return coords;
            }
        } catch (e) {
            // Si OSRM no responde, se usa línea directa
        }
        return fallback;
    }

    async function sincronizarRutasDesignadas(rutasLista, puntosValidos) {
        const mapaRutas = {};
        (rutasLista || []).forEach(r => {
            mapaRutas[String(r.id_usuario)] = r;
        });
        rutasPorUsuario = mapaRutas;

        // Elimina capas de rutas ya finalizadas
        Object.keys(capasRutaDesignada).forEach(id => {
            if (!mapaRutas[id]) {
                const capa = capasRutaDesignada[id];
                if (capa.inicio) mapa.removeLayer(capa.inicio);
                if (capa.llegada) mapa.removeLayer(capa.llegada);
                if (capa.linea) mapa.removeLayer(capa.linea);
                delete capasRutaDesignada[id];
            }
        });

        // Dibuja o actualiza rutas activas
        for (const id of Object.keys(mapaRutas)) {
            const r = mapaRutas[id];
            const oLat = Number(r.origen_lat);
            const oLng = Number(r.origen_lng);
            const dLat = Number(r.destino_lat);
            const dLng = Number(r.destino_lng);
            if (!isFinite(oLat) || !isFinite(oLng) || !isFinite(dLat) || !isFinite(dLng)) continue;

            const inicioPos = [oLat, oLng];
            const llegadaPos = [dLat, dLng];
            puntosValidos.push(inicioPos, llegadaPos);

            const coordsRuta = await obtenerGeometriaRuta(oLat, oLng, dLat, dLng);

            if (!capasRutaDesignada[id]) {
                capasRutaDesignada[id] = {
                    inicio: L.circleMarker(inicioPos, {
                        radius: 8, weight: 2, color: '#052e16', fillColor: '#22c55e', fillOpacity: 1
                    }).addTo(mapa).bindTooltip('Inicio · ' + esc(r.nombre), {direction: 'top'}),
                    llegada: L.circleMarker(llegadaPos, {
                        radius: 8, weight: 2, color: '#450a0a', fillColor: '#ef4444', fillOpacity: 1
                    }).addTo(mapa).bindTooltip('Llegada · ' + esc(r.nombre), {direction: 'top'}),
                    linea: L.polyline(coordsRuta, {
                        color: '#38bdf8', weight: 4, opacity: 0.9, dashArray: '8, 6'
                    }).addTo(mapa)
                };
            } else {
                capasRutaDesignada[id].inicio.setLatLng(inicioPos);
                capasRutaDesignada[id].llegada.setLatLng(llegadaPos);
                capasRutaDesignada[id].linea.setLatLngs(coordsRuta);
            }
        }
    }

    async function cargar() {
        const lista = document.getElementById('lista');
        const estado = document.getElementById('actualizado');
        try {
            const [rUbi, rRutas] = await Promise.all([
                fetch(URL_DATOS, {cache: 'no-store', credentials: 'same-origin'}),
                fetch(URL_RUTAS, {cache: 'no-store', credentials: 'same-origin'}).catch(() => null)
            ]);
            const datos = await rUbi.json();
            if (!datos.ok) throw new Error(datos.message || 'Error');

            let datosRutas = {ok: true, rutas: []};
            if (rRutas && rRutas.ok) {
                try { datosRutas = await rRutas.json(); } catch (e) {}
            }

            const vistos = new Set();
            const puntosValidos = [];
            lista.innerHTML = '';

            if (datosRutas && datosRutas.ok) {
                await sincronizarRutasDesignadas(datosRutas.rutas || [], puntosValidos);
            }

            (datos.conductores || []).forEach(c => {
                const id = String(c.id_usuario);
                const lat = Number(c.latitud);
                const lng = Number(c.longitud);
                if (!isFinite(lat) || !isFinite(lng)) return;

                vistos.add(id);
                const segundos = Number(c.segundos) || 0;
                const activo = segundos <= ACTIVO_SEG;
                const segAlerta = c.segundos_alerta === null || c.segundos_alerta === undefined ? null : Number(c.segundos_alerta);
                const enAlerta = segAlerta !== null && segAlerta <= ALERTA_SEG;
                const color = enAlerta ? '#ff3b3b' : (activo ? '#00ff88' : '#8a94a6');
                const pos = [lat, lng];
                const rutaActiva = rutasPorUsuario[id] || null;
                const infoRutaPopup = rutaActiva
                    ? '<br><span style="color:#38bdf8">Ruta designada:</span> ' +
                      (rutaActiva.distancia_km ? Number(rutaActiva.distancia_km) + ' km' : 'Activa')
                    : '';
                const detalle = esc(c.nombre) + '<br>Última señal: ' + hace(segundos) +
                    (enAlerta ? '<br><strong style="color:#ff3b3b">Alerta de somnolencia ' + hace(segAlerta) + '</strong>' : '') +
                    infoRutaPopup;
                const ruta = (Array.isArray(c.ruta) && c.ruta.length) ? c.ruta : [pos];
                puntosValidos.push(pos);

                if (!marcadores[id]) {
                    marcadores[id] = L.circleMarker(pos, {radius: 11, weight: 3, color: '#050806', fillOpacity: 1})
                        .addTo(mapa)
                        .bindTooltip(esc(c.nombre), {permanent: true, direction: 'top', offset: [0, -10]})
                        .bindPopup(detalle);
                    rutas[id] = L.polyline([], {weight: 4, opacity: 0.8}).addTo(mapa);
                }
                marcadores[id].setLatLng(pos).setStyle({fillColor: color});
                marcadores[id].setPopupContent(detalle);
                rutas[id].setLatLngs(ruta).setStyle({color: color});

                const badgeRuta = rutaActiva
                    ? '<br><span class="badge bg-info text-dark mt-1">Ruta designada' +
                      (rutaActiva.distancia_km ? ' · ' + Number(rutaActiva.distancia_km) + ' km' : '') +
                      '</span>'
                    : '';

                const item = document.createElement('button');
                item.type = 'button';
                item.className = 'btn btn-light text-start border';
                item.innerHTML = '<span class="fw-bold">' + esc(c.nombre) + '</span><br>' +
                    '<span class="small" style="color:' + color + '">' + (enAlerta ? '● Alerta de somnolencia' : (activo ? '● En línea' : '● Sin señal')) + '</span>' +
                    ' <span class="small muted">· ' + hace(segundos) + '</span>' +
                    badgeRuta;
                item.addEventListener('click', () => {
                    if (capasRutaDesignada[id] && capasRutaDesignada[id].linea) {
                        const bounds = capasRutaDesignada[id].linea.getBounds().extend(pos);
                        mapa.fitBounds(bounds, {padding: [50, 50], maxZoom: 16});
                    } else {
                        mapa.flyTo(pos, 16);
                    }
                    marcadores[id].openPopup();
                });
                lista.appendChild(item);
            });

            Object.keys(marcadores).forEach(id => {
                if (!vistos.has(id)) {
                    mapa.removeLayer(marcadores[id]);
                    mapa.removeLayer(rutas[id]);
                    delete marcadores[id];
                    delete rutas[id];
                }
            });

            if (!puntosValidos.length) {
                lista.innerHTML = '<div class="muted small">Ningún conductor ha compartido su ubicación en las últimas 6 horas.</div>';
            } else if (primeraCarga) {
                mapa.fitBounds(puntosValidos, {padding: [60, 60], maxZoom: 16});
                primeraCarga = false;
            }
            estado.textContent = 'Actualizado ' + new Date().toLocaleTimeString();
        } catch (e) {
            estado.textContent = 'No se pudo actualizar: ' + e.message;
        } finally {
            setTimeout(cargar, REFRESCO_MS);
        }
    }

    cargar();
})();
</script>
<?php require __DIR__ . '/../layouts/footer.php'; ?>