<?php
require_once __DIR__ . '/../../app/helpers/auth.php';
require_role('CONDUCTOR');
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../app/controllers/HistorialController.php';
require_once __DIR__ . '/../../app/controllers/DetectorController.php';

$historial = new HistorialController(new HistorialModel($pdo));
$resumen = $historial->resumen((int)$_SESSION['id_usuario']);
$nSesiones = $resumen['sesiones'];
$nAlertas = $resumen['alertas'];

$apiStatus = (new DetectorController())->estado();

$pageTitle = 'Panel conductor';
require __DIR__ . '/../layouts/header.php';
?>

<!-- Leaflet para designar punto de inicio y llegada en el mapa -->
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<!-- Estilos Neón exclusivos para el panel del conductor -->
<link rel="stylesheet" href="<?= htmlspecialchars(APP_BASE_URL) ?>/public/css/conductor_neon.css">

<div class="conductor-neon-scope">
<?php if (!empty($_SESSION['flash'])): ?>
 <div class="alert alert-info"><?= htmlspecialchars($_SESSION['flash']) ?></div>
 <?php unset($_SESSION['flash']); ?>
<?php endif; ?>
<div class="mb-4">
 <div class="text-uppercase small text-success fw-bold">Área del conductor</div>
 <h1 class="fw-bold">Hola, <?= htmlspecialchars($_SESSION['nombre']) ?></h1>
 <p class="muted">Desde aquí puedes iniciar o detener el monitoreo de somnolencia.</p>
</div>
<div class="row g-3 mb-4">
 <div class="col-md-4"><div class="card stat-card p-3"><div class="muted">Mis sesiones</div><div class="display-5 fw-bold"><?= $nSesiones ?></div></div></div>
 <div class="col-md-4"><div class="card stat-card p-3"><div class="muted">Mis alertas</div><div class="display-5 fw-bold"><?= $nAlertas ?></div></div></div>
 <div class="col-md-4"><div class="card stat-card p-3"><div class="muted">Servicio Python</div><div class="fs-5 fw-bold mt-2"><?= htmlspecialchars($apiStatus) ?></div></div></div>
</div>
<div class="card panel-card p-4 mb-4">
 <h4>Monitoreo de somnolencia</h4>
 <p class="muted">Pulsa Iniciar para abrir la cámara y registrar una sesión vinculada a tu usuario. La imagen aparecerá en esta página.</p>
 <div class="d-flex flex-wrap gap-2 mb-3">
  <form method="post" action="control.php"><input type="hidden" name="accion" value="start"><button class="btn btn-vigia btn-lg" type="submit">▶ Iniciar monitoreo</button></form>
  <form method="post" action="control.php"><input type="hidden" name="accion" value="stop"><button class="btn btn-outline-danger btn-lg" type="submit">■ Detener monitoreo</button></form>
  <a class="btn btn-outline-secondary btn-lg" href="historial.php">Ver mi historial</a>
  <a class="btn btn-outline-primary btn-lg" href="seleccionar_vehiculo.php"> Seleccionar Vehículo</a>
  <a class="btn btn-outline-warning btn-lg" href="reportar_vehiculo.php"> Reportar Falla Vehículo</a>
 </div>
 <div class="row g-3 align-items-start">
  <div class="col-lg-8">
   <div class="bg-dark rounded overflow-hidden text-center">
    <div id="camara-mensaje" class="text-white p-5">Pulsa Iniciar monitoreo para activar la cámara.</div>
    <img id="camara-video" alt="Cámara de detección en tiempo real" style="display:none;width:100%;max-height:480px;object-fit:contain;min-height:260px">
   </div>
  </div>
  <div class="col-lg-4">
   <div class="card border-0 bg-light p-3 h-100">
    <div class="small text-uppercase text-secondary fw-bold">Estado del detector</div>
    <h4 id="estado-texto" class="text-secondary mt-2">Esperando inicio</h4>
    <p id="estado-detalle" class="mb-0">EAR: —</p>
    <p id="estado-aviso" class="small text-danger mt-2 mb-0"></p>
   </div>
  </div>
 </div>
</div>
<div class="card panel-card p-4 mb-4">
 <h4>Compartir mi ubicación</h4>
 <p class="muted">Tu administrador no puede ver la cámara, pero sí tu posición en el mapa. Mientras esté activado, tu ubicación se envía cada 15 segundos. Mantén esta página abierta.</p>
 <div class="d-flex flex-wrap gap-2 align-items-center">
  <button id="btn-ubicacion" class="btn btn-vigia btn-lg" type="button"> Compartir mi ubicación</button>
  <button id="btn-designar-ruta" class="btn btn-outline-info btn-lg" type="button">Designar ruta</button>
  <button id="btn-finalizar-recorrido" class="btn btn-outline-warning btn-lg" type="button" disabled>Finalizar recorrido</button>
  <span id="ubicacion-estado" class="small muted">Ubicación apagada.</span>
 </div>
 <div id="ruta-activa-resumen" class="small text-info mt-2">Sin ruta designada actualmente.</div>
</div>
<div class="alert alert-warning mb-0"><strong>Seguridad:</strong> este detector es un prototipo de asistencia. No sustituye el descanso, la supervisión ni las medidas de seguridad vial.</div>
</div>

<!-- MODAL PARA DESIGNAR PUNTO DE INICIO Y PUNTO DE LLEGADA EN EL MAPA -->
<div class="modal fade" id="modalDesignarRuta" tabindex="-1" aria-labelledby="modalDesignarRutaLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content panel-card border border-info">
      <div class="modal-header border-secondary">
        <h5 class="modal-title fw-bold" id="modalDesignarRutaLabel">Designar ruta (Inicio y Llegada)</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <div class="modal-body">
        <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
          <button type="button" id="modo-inicio" class="btn btn-sm btn-success">1. Marcar Inicio</button>
          <button type="button" id="modo-llegada" class="btn btn-sm btn-outline-danger">2. Marcar Llegada</button>
          <button type="button" id="btn-usar-gps-inicio" class="btn btn-sm btn-outline-info">Usar mi GPS como inicio</button>
          <button type="button" id="btn-limpiar-puntos" class="btn btn-sm btn-outline-secondary">Limpiar puntos</button>
        </div>
        <p class="small muted mb-2">Haz clic sobre el mapa para colocar el punto de <strong>Inicio</strong> y el punto de <strong>Llegada</strong>.</p>
        <div id="mapa-designar-ruta" style="height: 360px; border-radius: 12px;"></div>
        <div class="row g-2 mt-2 small">
          <div class="col-md-6"><strong>Inicio:</strong> <span id="texto-punto-inicio">No seleccionado</span></div>
          <div class="col-md-6"><strong>Llegada:</strong> <span id="texto-punto-llegada">No seleccionado</span></div>
          <div class="col-12 text-info" id="texto-distancia-ruta"></div>
        </div>
      </div>
      <div class="modal-footer border-secondary">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
        <button type="button" id="btn-guardar-ruta" class="btn btn-vigia" disabled>Iniciar recorrido con esta ruta</button>
      </div>
    </div>
  </div>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
(function () {
    const api = <?= json_encode(PYTHON_API_URL) ?>;
    const texto = document.getElementById('estado-texto');
    const detalle = document.getElementById('estado-detalle');
    const aviso = document.getElementById('estado-aviso');
    const video = document.getElementById('camara-video');

    const mensajeCamara = document.getElementById('camara-mensaje');
    let reintentoProgramado = false;
    function conectarVideo() {
        if (!video.getAttribute('src')) {
            video.src = api + '/video_feed?t=' + Date.now();
        }
        video.style.display = 'block';
        mensajeCamara.style.display = 'none';
    }
    function desconectarVideo() {
        video.removeAttribute('src');
        video.style.display = 'none';
        mensajeCamara.style.display = 'block';
    }
    video.addEventListener('error', () => {
        aviso.textContent = 'No se recibió video. Se intentará reconectar mientras el detector esté activo.';
        if (!reintentoProgramado) {
            reintentoProgramado = true;
            setTimeout(() => {
                reintentoProgramado = false;
                if (video.style.display !== 'none') { video.src = api + '/video_feed?t=' + Date.now(); }
            }, 3000);
        }
    });

    async function actualizarEstado() {
        try {
            const respuesta = await fetch(api + '/estado', {cache: 'no-store'});
            if (!respuesta.ok) throw new Error('HTTP ' + respuesta.status);
            const e = await respuesta.json();
            aviso.textContent = e.aviso || e.error || '';
            if (e.error) {
                desconectarVideo();
                texto.textContent = 'ERROR';
                texto.className = 'text-danger mt-2';
                detalle.textContent = e.error;
            } else if (!e.activa) {
                desconectarVideo();
                texto.textContent = e.aviso && e.aviso.indexOf('Iniciando') >= 0 ? 'INICIANDO' : 'DETENIDO';
                texto.className = 'text-secondary mt-2';
                detalle.textContent = e.aviso || 'Inicia el monitoreo para comenzar una sesión.';
            } else if (!e.rostro) {
                conectarVideo();
                texto.textContent = 'SIN ROSTRO';
                texto.className = 'text-warning mt-2';
                detalle.textContent = 'Colócate frente a la cámara.';
            } else if (e.alerta) {
                conectarVideo();
                texto.textContent = 'SOMNOLENCIA DETECTADA';
                texto.className = 'text-danger mt-2';
                detalle.textContent = 'EAR: ' + Number(e.ear).toFixed(3) + ' · cierre: ' + e.segundos_cerrados + ' s';
            } else {
                conectarVideo();
                texto.textContent = 'DESPIERTO';
                texto.className = 'text-success mt-2';
                detalle.textContent = 'EAR: ' + Number(e.ear).toFixed(3);
            }
        } catch (error) {
            desconectarVideo();
            texto.textContent = 'SIN CONEXIÓN';
            texto.className = 'text-secondary mt-2';
            detalle.textContent = 'La API Python no responde.';
        }
    }
    actualizarEstado();
    setInterval(actualizarEstado, 700);
})();
</script>
<script>
// Compartir ubicación con el administrador (se envía cada INTERVALO_MS).
(function () {
    const INTERVALO_MS = 15000;
    const btn = document.getElementById('btn-ubicacion');
    const estado = document.getElementById('ubicacion-estado');
    let watchId = null, timer = null, ultima = null;

    window.__vigiaUltimaUbicacion = () => ultima;

    function enviar() {
        if (!ultima) return;
        fetch('ubicacion.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(ultima)
        })
        .then(r => r.json())
        .then(d => {
            estado.textContent = d.ok
                ? 'Ubicación enviada a las ' + new Date().toLocaleTimeString()
                : (d.message || 'No se pudo enviar.');
        })
        .catch(() => { estado.textContent = 'Sin conexión con el servidor. Reintentando…'; });
    }

    function iniciar() {
        if (!navigator.geolocation) {
            estado.textContent = 'Este navegador no soporta ubicación.';
            return;
        }
        estado.textContent = 'Obteniendo ubicación…';
        watchId = navigator.geolocation.watchPosition(
            pos => {
                ultima = {lat: pos.coords.latitude, lng: pos.coords.longitude, precision: pos.coords.accuracy};
                if (!timer) {
                    enviar();
                    timer = setInterval(enviar, INTERVALO_MS);
                }
            },
            err => {
                detener(false);
                estado.textContent = err.code === 1
                    ? 'Permiso denegado. Activa la ubicación para este sitio en el navegador.'
                    : 'No se pudo obtener la ubicación (' + err.message + ').';
            },
            {enableHighAccuracy: true, maximumAge: 5000, timeout: 20000}
        );
        btn.textContent = '■ Dejar de compartir';
        btn.className = 'btn btn-outline-danger btn-lg';
        try { localStorage.setItem('vigia_compartir', '1'); } catch (e) {}
    }

    function detener(mensaje) {
        if (watchId !== null) navigator.geolocation.clearWatch(watchId);
        if (timer) clearInterval(timer);
        watchId = null; timer = null; ultima = null;
        btn.textContent = ' Compartir mi ubicación';
        btn.className = 'btn btn-vigia btn-lg';
        if (mensaje !== false) estado.textContent = 'Ubicación apagada.';
        try { localStorage.removeItem('vigia_compartir'); } catch (e) {}
    }

    btn.addEventListener('click', () => { watchId === null ? iniciar() : detener(); });

    // Si lo tenía activado antes de recargar la página, se reanuda solo.
    try { if (localStorage.getItem('vigia_compartir') === '1') iniciar(); } catch (e) {}
})();
</script>
<script>
// Designar punto de inicio y llegada en el mapa y finalizar recorrido.
(function () {
    const btnDesignar = document.getElementById('btn-designar-ruta');
    const btnFinalizar = document.getElementById('btn-finalizar-recorrido');
    const resumenRuta = document.getElementById('ruta-activa-resumen');
    const modalEl = document.getElementById('modalDesignarRuta');
    const btnModoInicio = document.getElementById('modo-inicio');
    const btnModoLlegada = document.getElementById('modo-llegada');
    const btnGpsInicio = document.getElementById('btn-usar-gps-inicio');
    const btnLimpiar = document.getElementById('btn-limpiar-puntos');
    const btnGuardarRuta = document.getElementById('btn-guardar-ruta');
    const txtInicio = document.getElementById('texto-punto-inicio');
    const txtLlegada = document.getElementById('texto-punto-llegada');
    const txtDistancia = document.getElementById('texto-distancia-ruta');

    let mapaRuta = null;
    let markerInicio = null;
    let markerLlegada = null;
    let lineaRuta = null;
    let modoActual = 'inicio';
    let puntoInicio = null;
    let puntoLlegada = null;
    let metricasRuta = { distancia_km: null, duracion_min: null };
    let modalInst = null;

    function inicializarMapa() {
        if (mapaRuta) return;
        mapaRuta = L.map('mapa-designar-ruta').setView([-16.5, -68.15], 13);
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; OpenStreetMap'
        }).addTo(mapaRuta);

        mapaRuta.on('click', function (e) {
            const coord = { lat: Number(e.latlng.lat.toFixed(6)), lng: Number(e.latlng.lng.toFixed(6)) };
            if (modoActual === 'inicio') {
                setInicio(coord);
                if (!puntoLlegada) setModo('llegada');
            } else {
                setLlegada(coord);
            }
        });
    }

    function setModo(modo) {
        modoActual = modo;
        if (modo === 'inicio') {
            btnModoInicio.className = 'btn btn-sm btn-success';
            btnModoLlegada.className = 'btn btn-sm btn-outline-danger';
        } else {
            btnModoInicio.className = 'btn btn-sm btn-outline-success';
            btnModoLlegada.className = 'btn btn-sm btn-danger';
        }
    }

    function setInicio(coord) {
        puntoInicio = coord;
        txtInicio.textContent = coord.lat + ', ' + coord.lng;
        if (!mapaRuta) return;
        if (!markerInicio) {
            markerInicio = L.circleMarker([coord.lat, coord.lng], { radius: 9, color: '#052e16', fillColor: '#22c55e', fillOpacity: 1, weight: 3 })
                .addTo(mapaRuta).bindTooltip('Inicio', { permanent: true, direction: 'top' });
        } else {
            markerInicio.setLatLng([coord.lat, coord.lng]);
        }
        trazarRuta();
    }

    function setLlegada(coord) {
        puntoLlegada = coord;
        txtLlegada.textContent = coord.lat + ', ' + coord.lng;
        if (!mapaRuta) return;
        if (!markerLlegada) {
            markerLlegada = L.circleMarker([coord.lat, coord.lng], { radius: 9, color: '#450a0a', fillColor: '#ef4444', fillOpacity: 1, weight: 3 })
                .addTo(mapaRuta).bindTooltip('Llegada', { permanent: true, direction: 'top' });
        } else {
            markerLlegada.setLatLng([coord.lat, coord.lng]);
        }
        trazarRuta();
    }

    async function trazarRuta() {
        metricasRuta = { distancia_km: null, duracion_min: null };
        txtDistancia.textContent = '';
        btnGuardarRuta.disabled = !(puntoInicio && puntoLlegada);
        if (!puntoInicio || !puntoLlegada || !mapaRuta) return;

        const puntosDirectos = [[puntoInicio.lat, puntoInicio.lng], [puntoLlegada.lat, puntoLlegada.lng]];
        if (!lineaRuta) {
            lineaRuta = L.polyline(puntosDirectos, { color: '#38bdf8', weight: 4 }).addTo(mapaRuta);
        } else {
            lineaRuta.setLatLngs(puntosDirectos);
        }

        try {
            const url = `https://router.project-osrm.org/route/v1/driving/${puntoInicio.lng},${puntoInicio.lat};${puntoLlegada.lng},${puntoLlegada.lat}?overview=full&geometries=geojson`;
            const resp = await fetch(url);
            const data = await resp.json();
            if (data.code === 'Ok' && data.routes && data.routes[0]) {
                const r = data.routes[0];
                const coords = r.geometry.coordinates.map(c => [c[1], c[0]]);
                lineaRuta.setLatLngs(coords);
                metricasRuta.distancia_km = Number((r.distance / 1000).toFixed(2));
                metricasRuta.duracion_min = Number((r.duration / 60).toFixed(1));
                txtDistancia.textContent = `Distancia estimada: ${metricasRuta.distancia_km} km · Tiempo aprox.: ${metricasRuta.duracion_min} min`;
            }
        } catch (e) {
            // Si no hay conexión con OSRM, conserva la línea directa entre inicio y llegada
        }
    }

    function limpiarPuntos() {
        puntoInicio = null;
        puntoLlegada = null;
        metricasRuta = { distancia_km: null, duracion_min: null };
        txtInicio.textContent = 'No seleccionado';
        txtLlegada.textContent = 'No seleccionado';
        txtDistancia.textContent = '';
        btnGuardarRuta.disabled = true;
        if (mapaRuta) {
            if (markerInicio) { mapaRuta.removeLayer(markerInicio); markerInicio = null; }
            if (markerLlegada) { mapaRuta.removeLayer(markerLlegada); markerLlegada = null; }
            if (lineaRuta) { mapaRuta.removeLayer(lineaRuta); lineaRuta = null; }
        }
        setModo('inicio');
    }

    function refrescarEstadoRuta(ruta) {
        if (ruta && ruta.estado === 'EN_CURSO') {
            btnFinalizar.disabled = false;
            const extraDist = ruta.distancia_km ? ` (${ruta.distancia_km} km aprox.)` : '';
            resumenRuta.textContent = `Ruta en curso · Inicio: ${ruta.origen_lat}, ${ruta.origen_lng} -> Llegada: ${ruta.destino_lat}, ${ruta.destino_lng}${extraDist}`;
        } else {
            btnFinalizar.disabled = true;
            resumenRuta.textContent = 'Sin ruta designada actualmente.';
        }
    }

    btnModoInicio.addEventListener('click', () => setModo('inicio'));
    btnModoLlegada.addEventListener('click', () => setModo('llegada'));
    btnLimpiar.addEventListener('click', limpiarPuntos);

    btnGpsInicio.addEventListener('click', () => {
        const ultima = typeof window.__vigiaUltimaUbicacion === 'function' ? window.__vigiaUltimaUbicacion() : null;
        if (ultima) {
            setInicio({ lat: Number(ultima.lat.toFixed(6)), lng: Number(ultima.lng.toFixed(6)) });
            mapaRuta.setView([ultima.lat, ultima.lng], 14);
            if (!puntoLlegada) setModo('llegada');
            return;
        }
        if (navigator.geolocation) {
            navigator.geolocation.getCurrentPosition(pos => {
                const c = { lat: Number(pos.coords.latitude.toFixed(6)), lng: Number(pos.coords.longitude.toFixed(6)) };
                setInicio(c);
                mapaRuta.setView([c.lat, c.lng], 14);
                if (!puntoLlegada) setModo('llegada');
            });
        }
    });

    btnDesignar.addEventListener('click', () => {
        modalInst = bootstrap.Modal.getOrCreateInstance(modalEl);
        modalInst.show();
    });

    modalEl.addEventListener('shown.bs.modal', () => {
        inicializarMapa();
        setTimeout(() => mapaRuta.invalidateSize(), 120);
    });

    btnGuardarRuta.addEventListener('click', async () => {
        if (!puntoInicio || !puntoLlegada) return;
        btnGuardarRuta.disabled = true;
        try {
            const resp = await fetch('ruta.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    accion: 'iniciar',
                    origen_lat: puntoInicio.lat,
                    origen_lng: puntoInicio.lng,
                    destino_lat: puntoLlegada.lat,
                    destino_lng: puntoLlegada.lng,
                    distancia_km: metricasRuta.distancia_km,
                    duracion_min: metricasRuta.duracion_min
                })
            });
            const data = await resp.json();
            if (data.ok) {
                refrescarEstadoRuta(data.ruta);
                if (modalInst) modalInst.hide();
            } else {
                alert(data.message || 'No se pudo guardar la ruta.');
                btnGuardarRuta.disabled = false;
            }
        } catch (e) {
            alert('Error de conexión al guardar la ruta.');
            btnGuardarRuta.disabled = false;
        }
    });

    btnFinalizar.addEventListener('click', async () => {
        btnFinalizar.disabled = true;
        try {
            const resp = await fetch('ruta.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ accion: 'finalizar' })
            });
            const data = await resp.json();
            if (data.ok) {
                refrescarEstadoRuta(null);
            } else {
                alert(data.message || 'No se pudo finalizar el recorrido.');
                btnFinalizar.disabled = false;
            }
        } catch (e) {
            alert('Error de conexión al finalizar el recorrido.');
            btnFinalizar.disabled = false;
        }
    });

    // Consulta si el conductor ya tiene una ruta activa al cargar la vista
    fetch('ruta.php', { cache: 'no-store', credentials: 'same-origin' })
        .then(r => r.json())
        .then(d => { if (d.ok) refrescarEstadoRuta(d.ruta); })
        .catch(() => {});
})();
</script>
<?php require __DIR__ . '/../layouts/footer.php'; ?>