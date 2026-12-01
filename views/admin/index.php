<?php
require_once __DIR__ . '/../../app/helpers/auth.php';
require_role('ADMIN');
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../app/controllers/AdminController.php';

$controller = new AdminController(new AdminModel($pdo));
$data = $controller->panel();
$resumen = $data['resumen'];
$sesiones = $data['sesiones'];
$pageTitle = 'Panel administrador';
require __DIR__ . '/../layouts/header.php';
?>

<!-- Estilos Neón exclusivos para el panel administrador -->
<link rel="stylesheet" href="<?= htmlspecialchars(APP_BASE_URL) ?>/public/css/admin_neon.css">

<style>
    .btn-toggle-sesiones .chevron-icon {
        transition: transform 0.25s ease;
    }
    .btn-toggle-sesiones[aria-expanded="false"] .chevron-icon {
        transform: rotate(-90deg);
    }
</style>

<!-- Contenedor flotante derecho para notificaciones de somnolencia en tiempo real -->
<div id="contenedor-notificaciones-realtime"
     data-endpoint="api_alertas_realtime.php"
     style="position: fixed; right: 20px; top: 82px; width: 350px; max-width: calc(100vw - 32px); z-index: 1080;">
</div>

<div class="admin-neon-scope">
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
 <div>
  <div class="text-uppercase small text-success fw-bold">Administración</div>
  <h1 class="fw-bold">Panel general</h1>
  <p class="muted mb-0">Resumen del sistema de monitoreo.</p>
 </div>
 <div class="d-flex flex-wrap gap-2 align-items-center">
  <button type="button" id="btn-estado-audio-alertas" class="btn btn-outline-info">Sonido de alertas: Activado</button>
  <a class="btn btn-vigia" href="usuarios.php">Gestionar conductores</a>
  <a class="btn btn-vigia" href="vehiculos.php">Gestionar Vehículos</a>
  <a class="btn btn-vigia" href="mapa.php">Mapa de conductores</a>
  <a class="btn btn-vigia" href="reportes.php">Reportes</a>
 </div>
</div>

<div class="row g-3 mb-4">
 <div class="col-md-4"><div class="card stat-card p-3"><div class="muted">Conductores</div><div class="display-5 fw-bold"><?= $resumen['conductores'] ?></div></div></div>
 <div class="col-md-4"><div class="card stat-card p-3"><div class="muted">Sesiones</div><div class="display-5 fw-bold"><?= $resumen['sesiones'] ?></div></div></div>
 <div class="col-md-4"><div class="card stat-card p-3"><div class="muted">Alertas</div><div id="kpi-total-alertas" class="display-5 fw-bold"><?= $resumen['alertas'] ?></div></div></div>
</div>

<div class="card panel-card p-3">
 <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
  <div class="d-flex align-items-center gap-2">
   <h5 class="mb-0">Sesiones recientes</h5>
   <span class="badge bg-secondary"><?= count($sesiones) ?></span>
  </div>
  <button type="button"
          class="btn btn-outline-light btn-sm d-inline-flex align-items-center gap-2 btn-toggle-sesiones"
          data-bs-toggle="collapse"
          data-bs-target="#collapseSesionesRecientes"
          aria-expanded="true"
          aria-controls="collapseSesionesRecientes"
          id="btnToggleSesiones">
   <span id="textoToggleSesiones">Ocultar lista</span>
   <!-- Bootstrap Icon: chevron-down -->
   <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" class="bi bi-chevron-down chevron-icon" viewBox="0 0 16 16">
    <path fill-rule="evenodd" d="M1.646 4.646a.5.5 0 0 1 .708 0L8 10.293l5.646-5.647a.5.5 0 0 1 .708.708l-6 6a.5.5 0 0 1-.708 0l-6-6a.5.5 0 0 1 0-.708"/>
   </svg>
  </button>
 </div>

 <div class="collapse show mt-3" id="collapseSesionesRecientes">
  <?php if ($sesiones): ?>
   <div class="mb-2">
    <input type="text" id="filtroSesionesRecientes" class="form-control form-control-sm" placeholder="Filtrar por conductor, ID o estado...">
   </div>
  <?php endif; ?>

  <div class="table-responsive" style="max-height: 420px; overflow-y: auto;">
   <table class="table align-middle mb-0" id="tablaSesionesRecientes">
    <thead style="position: sticky; top: 0; background: #0f172a; z-index: 1;">
     <tr>
      <th>ID</th>
      <th>Conductor</th>
      <th>Inicio</th>
      <th>Duración (s)</th>
      <th>Alertas</th>
      <th>Estado</th>
     </tr>
    </thead>
    <tbody>
     <?php foreach ($sesiones as $s): ?>
      <tr>
       <td>#<?= (int)$s['id_sesion'] ?></td>
       <td><?= htmlspecialchars($s['nombre']) ?></td>
       <td><?= htmlspecialchars($s['fecha_inicio']) ?></td>
       <td><?= $s['duracion_segundos'] === null ? '—' : (int)$s['duracion_segundos'] ?></td>
       <td><?= (int)$s['cantidad_alertas'] ?></td>
       <td><span class="pill"><?= htmlspecialchars($s['estado']) ?></span></td>
      </tr>
     <?php endforeach; ?>
     <?php if (!$sesiones): ?>
      <tr><td colspan="6" class="text-center muted">Todavía no hay sesiones registradas.</td></tr>
     <?php endif; ?>
    </tbody>
   </table>
  </div>
 </div>
</div>
</div>

<script>
// Cambiar etiqueta del botón al desplegar o contraer Sesiones recientes
const collapseSesiones = document.getElementById('collapseSesionesRecientes');
const textoToggleSesiones = document.getElementById('textoToggleSesiones');
if (collapseSesiones && textoToggleSesiones) {
    collapseSesiones.addEventListener('show.bs.collapse', () => {
        textoToggleSesiones.textContent = 'Ocultar lista';
    });
    collapseSesiones.addEventListener('hide.bs.collapse', () => {
        textoToggleSesiones.textContent = 'Mostrar lista';
    });
}

// Buscador rápido dentro de la tabla de sesiones
document.getElementById('filtroSesionesRecientes')?.addEventListener('input', function () {
    const filtro = this.value.toLowerCase().trim();
    document.querySelectorAll('#tablaSesionesRecientes tbody tr').forEach(fila => {
        const texto = fila.textContent.toLowerCase();
        fila.style.display = texto.includes(filtro) ? '' : 'none';
    });
});
</script>

<script src="<?= htmlspecialchars(APP_BASE_URL) ?>/public/css/js/admin_alertas_realtime.js"></script>

<?php require __DIR__ . '/../layouts/footer.php'; ?>