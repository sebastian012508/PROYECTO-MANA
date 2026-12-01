<?php
require_once __DIR__ . '/../../app/helpers/auth.php';
require_role('ADMIN');
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../app/controllers/ReporteController.php';

// --- PROCESAR ENVÍO DE REPORTE A TRÁNSITO (AJAX POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'reportar_transito') {
    header('Content-Type: application/json; charset=utf-8');
    $idConductor = (int)($_POST['id_usuario'] ?? 0);
    $totalAlertas = (int)($_POST['total_alertas'] ?? 0);
    $observacion = trim($_POST['observacion'] ?? 'Reincidencia crítica de somnolencia en conducción.');

    $stmtU = $pdo->prepare("SELECT * FROM usuarios WHERE id_usuario = ?");
    $stmtU->execute([$idConductor]);
    $u = $stmtU->fetch(PDO::FETCH_ASSOC);

    if (!$u) {
        echo json_encode(['ok' => false, 'error' => 'Conductor no encontrado.']);
        exit;
    }

    // Última ubicación GPS del conductor
    $stmtGps = $pdo->prepare("
        SELECT id_ubicacion, latitud, longitud, fecha_hora 
        FROM ubicaciones 
        WHERE id_usuario = ? 
        ORDER BY fecha_hora DESC LIMIT 1
    ");
    $stmtGps->execute([$idConductor]);
    $gps = $stmtGps->fetch(PDO::FETCH_ASSOC);

    // Guardar historial en la tabla reportes_transito (si existe)
    try {
        $idAdmin = (int)($_SESSION['user']['id_usuario'] ?? $_SESSION['id_usuario'] ?? 1);
        $stmtIns = $pdo->prepare("
            INSERT INTO reportes_transito (id_usuario_conductor, id_admin_emisor, id_ubicacion, total_alertas, observaciones)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmtIns->execute([
            $idConductor,
            $idAdmin,
            $gps['id_ubicacion'] ?? null,
            $totalAlertas,
            $observacion
        ]);
    } catch (Throwable $e) {
        // Si aún no se creó la tabla, permite generar el mensaje de WhatsApp igual
    }

    // Formatear datos (compatible con esquema actual y esquema normalizado 3FN)
    $nombres   = $u['nombres'] ?? $u['nombre'] ?? 'No registrado';
    $apellidos = trim(($u['apellido_paterno'] ?? '') . ' ' . ($u['apellido_materno'] ?? ''));
    $nombreCompleto = trim($nombres . ' ' . $apellidos);
    $ci        = $u['cedula_identidad'] ?? $u['ci'] ?? 'Sin CI registrado';
    $licencia  = $u['tipo_licencia'] ?: 'Sin registrar';

    if ($gps) {
        $mapsUrl = "https://www.google.com/maps?q={$gps['latitud']},{$gps['longitud']}";
        $ubicacionTexto = "{$gps['latitud']}, {$gps['longitud']} (Mapa: {$mapsUrl})";
    } else {
        $ubicacionTexto = "Sin señal GPS reciente";
    }

    $mensaje = "🚨 *REPORTE DE ALERTA VIAL - SISTEMA MANA* 🚨\n"
             . "*Destinatario:* Organismo Operativo de Tránsito - Bolivia\n"
             . "*Conductor:* {$nombreCompleto}\n"
             . "*Cédula de Identidad (CI):* {$ci}\n"
             . "*Tipo de Licencia:* {$licencia}\n"
             . "*Alertas Acumuladas:* {$totalAlertas} alertas de somnolencia\n"
             . "*Ubicación Actual GPS:* {$ubicacionTexto}\n"
             . "*Observación:* {$observacion}";

    // Número de referencia Tránsito Bolivia (puedes editarlo aquí)
    $numeroTransito = "59170000000";
    $whatsappUrl = "https://wa.me/{$numeroTransito}?text=" . urlencode($mensaje);

    echo json_encode([
        'ok' => true,
        'whatsapp_url' => $whatsappUrl
    ]);
    exit;
}

// --- CONSULTAR CONDUCTORES CON MÁS DE 4 ALERTAS ---
$stmtCriticos = $pdo->query("
    SELECT 
        u.*,
        COUNT(a.id_alerta) AS total_alertas,
        MAX(a.fecha_hora) AS ultima_alerta,
        (SELECT latitud FROM ubicaciones ub WHERE ub.id_usuario = u.id_usuario ORDER BY ub.fecha_hora DESC LIMIT 1) AS latitud,
        (SELECT longitud FROM ubicaciones ub WHERE ub.id_usuario = u.id_usuario ORDER BY ub.fecha_hora DESC LIMIT 1) AS longitud,
        (SELECT fecha_hora FROM ubicaciones ub WHERE ub.id_usuario = u.id_usuario ORDER BY ub.fecha_hora DESC LIMIT 1) AS fecha_gps
    FROM usuarios u
    INNER JOIN sesiones s ON s.id_usuario = u.id_usuario
    INNER JOIN alertas a ON a.id_sesion = s.id_sesion
    WHERE u.rol = 'CONDUCTOR'
    GROUP BY u.id_usuario
    HAVING COUNT(a.id_alerta) > 4
    ORDER BY total_alertas DESC
");
$conductoresCriticos = $stmtCriticos->fetchAll(PDO::FETCH_ASSOC);

$opciones = (new ReporteController(new ReporteModel($pdo)))->opciones();
$pageTitle = 'Reportes';
require __DIR__ . '/../layouts/header.php';
?>

<link rel="stylesheet" href="<?= htmlspecialchars(APP_BASE_URL) ?>/public/css/admin_neon.css">

<div class="admin-neon-scope">
<div class="mb-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div>
        <div class="text-uppercase small text-success fw-bold">Administración</div>
        <h1 class="fw-bold">Reporte de eventos de somnolencia</h1>
        <p class="muted mb-0">Elige los filtros o deja todo vacío para incluir todo el historial. El reporte incluye todos los tipos de alerta y todas las severidades.</p>
    </div>
    <a href="index.php" class="btn btn-outline-secondary">Volver al panel</a>
</div>

<div class="card panel-card p-4 mb-4">
    <form method="get" action="../reportes/eventos.php" class="row g-3">
        <div class="col-md-3">
            <label class="form-label" for="desde">Desde</label>
            <input type="date" id="desde" name="desde" class="form-control">
        </div>
        <div class="col-md-3">
            <label class="form-label" for="hasta">Hasta</label>
            <input type="date" id="hasta" name="hasta" class="form-control">
        </div>
        <div class="col-md-6">
            <label class="form-label" for="chofer">Chofer</label>
            <select id="chofer" name="chofer" class="form-select">
                <option value="">Todos los choferes</option>
                <?php foreach ($opciones['conductores'] as $c): ?>
                    <option value="<?= (int)$c['id_usuario'] ?>"><?= htmlspecialchars($c['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-6">
            <label class="form-label" for="vehiculo">Placa del vehículo</label>
            <select id="vehiculo" name="vehiculo" class="form-select">
                <option value="">Todas las placas</option>
                <?php foreach ($opciones['vehiculos'] as $v): ?>
                    <option value="<?= (int)$v['id_vehiculo'] ?>"><?= htmlspecialchars($v['placa'] . ' (' . $v['codigo_vehiculo'] . ')') ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12">
            <button type="submit" class="btn btn-vigia">Descargar PDF</button>
        </div>
    </form>
</div>

<!-- NUEVO APARTADO: REPORTAR USUARIOS A TRÁNSITO (> 4 ALERTAS) -->
<div class="card panel-card p-4" style="border: 1px solid rgba(239, 68, 68, 0.45);">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <div class="text-uppercase small fw-bold" style="color: #f87171;">Control Vial y Seguridad</div>
            <h4 class="fw-bold mb-1">Reportar usuarios a Tránsito (Bolivia)</h4>
            <p class="muted small mb-0">Conductores que superan el límite crítico de <strong>4 alertas de somnolencia</strong> acumuladas.</p>
        </div>
        <span class="badge bg-danger px-3 py-2"><?= count($conductoresCriticos) ?> conductor(es) en riesgo</span>
    </div>

    <?php if (empty($conductoresCriticos)): ?>
        <div class="alert alert-secondary mb-0" style="background: rgba(255,255,255,0.04); border-color: rgba(255,255,255,0.1); color: #cbd5e1;">
            Ningún conductor supera las 4 alertas acumuladas actualmente.
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-dark table-hover align-middle mb-0" style="background: transparent;">
                <thead>
                    <tr class="text-uppercase small" style="color: #94a3b8; border-bottom: 1px solid rgba(255,255,255,0.12);">
                        <th>Conductor (Nombres y Apellidos)</th>
                        <th>CI</th>
                        <th>Tipo de Licencia</th>
                        <th class="text-center">Alertas</th>
                        <th>Ubicación Actual GPS</th>
                        <th class="text-end">Acción</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($conductoresCriticos as $cc): 
                        $nom = $cc['nombres'] ?? $cc['nombre'] ?? '';
                        $ape = trim(($cc['apellido_paterno'] ?? '') . ' ' . ($cc['apellido_materno'] ?? ''));
                        $nombreFull = trim($nom . ' ' . $ape);
                        $ciVal = $cc['cedula_identidad'] ?? $cc['ci'] ?? 'Sin CI';
                        $licVal = $cc['tipo_licencia'] ?: 'Sin registrar';
                        $tieneGps = !empty($cc['latitud']) && !empty($cc['longitud']);
                    ?>
                    <tr>
                        <td class="fw-semibold"><?= htmlspecialchars($nombreFull) ?></td>
                        <td><?= htmlspecialchars($ciVal) ?></td>
                        <td><span class="badge bg-info text-dark"><?= htmlspecialchars($licVal) ?></span></td>
                        <td class="text-center">
                            <span class="badge bg-danger fs-6"><?= (int)$cc['total_alertas'] ?></span>
                        </td>
                        <td>
                            <?php if ($tieneGps): ?>
                                <a href="https://www.google.com/maps?q=<?= urlencode($cc['latitud'] . ',' . $cc['longitud']) ?>" 
                                   target="_blank" 
                                   class="text-info text-decoration-none small">
                                    📍 <?= htmlspecialchars($cc['latitud'] . ', ' . $cc['longitud']) ?>
                                </a>
                            <?php else: ?>
                                <span class="muted small">Sin ubicación GPS</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end">
                            <button type="button" 
                                    class="btn btn-danger btn-sm fw-semibold"
                                    onclick="abrirModalTransito(
                                        <?= (int)$cc['id_usuario'] ?>,
                                        <?= htmlspecialchars(json_encode($nombreFull), ENT_QUOTES) ?>,
                                        <?= htmlspecialchars(json_encode($ciVal), ENT_QUOTES) ?>,
                                        <?= htmlspecialchars(json_encode($licVal), ENT_QUOTES) ?>,
                                        <?= (int)$cc['total_alertas'] ?>,
                                        <?= htmlspecialchars(json_encode($tieneGps ? ($cc['latitud'] . ', ' . $cc['longitud']) : 'Sin GPS registrado'), ENT_QUOTES) ?>
                                    )">
                                🚨 Reportar a Tránsito
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
</div>

<!-- MODAL DE CONFIRMACIÓN DE REPORTE A TRÁNSITO -->
<div class="modal fade" id="modalTransito" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="background: #0f172a; color: #f8fafc; border: 1px solid rgba(239,68,68,0.5);">
      <div class="modal-header border-secondary">
        <h5 class="modal-title fw-bold text-danger"> Reporte Oficial a Tránsito (Bolivia)</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <div class="modal-body">
        <p class="small text-secondary mb-3">Se enviarán los siguientes datos registrados del conductor al Organismo Operativo de Tránsito:</p>
        <ul class="list-group list-group-flush mb-3" style="border-radius: 8px; overflow: hidden;">
          <li class="list-group-item bg-dark text-light border-secondary"><strong>Conductor:</strong> <span id="rtNombre"></span></li>
          <li class="list-group-item bg-dark text-light border-secondary"><strong>Cédula de Identidad (CI):</strong> <span id="rtCi"></span></li>
          <li class="list-group-item bg-dark text-light border-secondary"><strong>Tipo de Licencia:</strong> <span id="rtLicencia"></span></li>
          <li class="list-group-item bg-dark text-light border-secondary"><strong>Alertas Acumuladas:</strong> <span id="rtAlertas" class="text-danger fw-bold"></span></li>
          <li class="list-group-item bg-dark text-light border-secondary"><strong>Ubicación Actual GPS:</strong> <span id="rtGps" class="text-info"></span></li>
        </ul>
        <div class="mb-2">
          <label for="rtObs" class="form-label small">Observación adicional para Tránsito</label>
          <textarea id="rtObs" class="form-control bg-dark text-light border-secondary" rows="2">Conductor presenta reincidencia crítica de somnolencia en ruta. Se solicita intervención preventiva.</textarea>
        </div>
      </div>
      <div class="modal-footer border-secondary">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
        <button type="button" id="btnConfirmarTransito" class="btn btn-danger fw-bold">Enviar reporte a Tránsito</button>
      </div>
    </div>
  </div>
</div>

<script>
let conductorActualId = 0;
let conductorActualAlertas = 0;

function abrirModalTransito(id, nombre, ci, licencia, alertas, gps) {
    conductorActualId = id;
    conductorActualAlertas = alertas;
    document.getElementById('rtNombre').textContent = nombre;
    document.getElementById('rtCi').textContent = ci;
    document.getElementById('rtLicencia').textContent = licencia;
    document.getElementById('rtAlertas').textContent = alertas + ' alertas detectadas';
    document.getElementById('rtGps').textContent = gps;

    const modal = new bootstrap.Modal(document.getElementById('modalTransito'));
    modal.show();
}

document.getElementById('btnConfirmarTransito')?.addEventListener('click', async function () {
    const btn = this;
    btn.disabled = true;
    btn.textContent = 'Generando reporte...';

    const formData = new FormData();
    formData.append('accion', 'reportar_transito');
    formData.append('id_usuario', conductorActualId);
    formData.append('total_alertas', conductorActualAlertas);
    formData.append('observacion', document.getElementById('rtObs').value);

    try {
        const resp = await fetch('reportes.php', { method: 'POST', body: formData });
        const data = await resp.json();
        if (data.ok && data.whatsapp_url) {
            window.open(data.whatsapp_url, '_blank');
            bootstrap.Modal.getInstance(document.getElementById('modalTransito')).hide();
        } else {
            alert(data.error || 'No se pudo generar el reporte.');
        }
    } catch (e) {
        alert('Error de conexión al registrar el reporte.');
    } finally {
        btn.disabled = false;
        btn.textContent = 'Enviar reporte a Tránsito';
    }
});
</script>

<?php require __DIR__ . '/../layouts/footer.php'; ?>