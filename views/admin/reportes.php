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

    $mensaje = "*[ALERTA VIAL] REPORTE OFICIAL - SISTEMA MANA*\n"
             . "*Destinatario:* Organismo Operativo de Tránsito - Bolivia\n"
             . "*Conductor:* {$nombreCompleto}\n"
             . "*Cédula de Identidad (CI):* {$ci}\n"
             . "*Tipo de Licencia:* {$licencia}\n"
             . "*Alertas Acumuladas:* {$totalAlertas} alertas de somnolencia\n"
             . "*Ubicación Actual GPS:* {$ubicacionTexto}\n"
             . "*Observación:* {$observacion}";

    // Leer número desde configuracion (si existe) o usar valor por defecto
    try {
        $stmtTel = $pdo->query("SELECT valor FROM configuracion WHERE clave = 'telefono_transito_whatsapp' LIMIT 1");
        $numeroTransito = preg_replace('/\D+/', '', (string)($stmtTel->fetchColumn() ?: '59170000000'));
    } catch (Throwable $e) {
        $numeroTransito = "59170000000";
    }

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

<!-- APARTADO: REPORTAR USUARIOS A TRÁNSITO (> 4 ALERTAS) -->
<div class="card panel-card p-4 mb-4" style="border: 1px solid rgba(239, 68, 68, 0.45);">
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
                                   class="text-info text-decoration-none small d-inline-flex align-items-center gap-1">
                                    <!-- Bootstrap Icon: geo-alt-fill -->
                                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" class="bi bi-geo-alt-fill text-danger" viewBox="0 0 16 16">
                                        <path d="M8 16s6-5.686 6-10A6 6 0 0 0 2 6c0 4.314 6 10 6 10m0-7a3 3 0 1 1 0-6 3 3 0 0 1 0 6"/>
                                    </svg>
                                    <span><?= htmlspecialchars($cc['latitud'] . ', ' . $cc['longitud']) ?></span>
                                </a>
                            <?php else: ?>
                                <span class="muted small">Sin ubicación GPS</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end">
                            <button type="button" 
                                    class="btn btn-danger btn-sm fw-semibold d-inline-flex align-items-center gap-1"
                                    onclick="abrirModalTransito(
                                        <?= (int)$cc['id_usuario'] ?>,
                                        <?= htmlspecialchars(json_encode($nombreFull), ENT_QUOTES) ?>,
                                        <?= htmlspecialchars(json_encode($ciVal), ENT_QUOTES) ?>,
                                        <?= htmlspecialchars(json_encode($licVal), ENT_QUOTES) ?>,
                                        <?= (int)$cc['total_alertas'] ?>,
                                        <?= htmlspecialchars(json_encode($tieneGps ? ($cc['latitud'] . ', ' . $cc['longitud']) : 'Sin GPS registrado'), ENT_QUOTES) ?>
                                    )">
                                <!-- Bootstrap Icon: exclamation-triangle-fill -->
                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" class="bi bi-exclamation-triangle-fill" viewBox="0 0 16 16">
                                    <path d="M8.982 1.566a1.13 1.13 0 0 0-1.96 0L.165 13.233c-.457.778.091 1.767.98 1.767h13.713c.889 0 1.438-.99.98-1.767zM8 5c.535 0 .954.462.9.995l-.35 3.507a.552.552 0 0 1-1.1 0L7.1 5.995A.905.905 0 0 1 8 5m.002 6a1 1 0 1 1 0 2 1 1 0 0 1 0-2"/>
                                </svg>
                                <span>Reportar a Tránsito</span>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- APARTADO: ENLACE A PÁGINA OFICIAL DE FACEBOOK DE LA POLICÍA BOLIVIANA -->
<div class="card panel-card p-4" style="border: 1px solid rgba(59, 130, 246, 0.35);">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
        <div>
            <div class="text-uppercase small fw-bold" style="color: #60a5fa;">Canal Oficial Institucional</div>
            <h5 class="fw-bold mb-1">Página Oficial de Facebook — Policía Boliviana</h5>
            <p class="muted small mb-0">Accede al canal oficial de la Policía Boliviana (Av. 20 de Octubre esq. Lisímaco Gutiérrez Nro. 2541, La Paz) para verificar comunicados y líneas de denuncia vigentes.</p>
        </div>
        <a href="https://www.facebook.com/p/Polic%C3%ADa-Boliviana-100064953363078/" 
           target="_blank" 
           rel="noopener noreferrer" 
           class="btn btn-primary fw-semibold px-4 d-inline-flex align-items-center gap-2">
            <!-- Bootstrap Icon: facebook -->
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-facebook" viewBox="0 0 16 16">
                <path d="M16 8.049c0-4.446-3.582-8.05-8-8.05C3.58 0-.002 3.603-.002 8.05c0 4.017 2.926 7.347 6.75 7.951v-5.625h-2.03V8.05H6.75V6.275c0-2.017 1.195-3.131 3.022-3.131.876 0 1.791.157 1.791.157v1.98h-1.009c-.993 0-1.303.621-1.303 1.258v1.51h2.218l-.354 2.326H9.25V16c3.824-.604 6.75-3.934 6.75-7.951"/>
            </svg>
            <span>Ir a Facebook Oficial</span>
        </a>
    </div>
</div>
</div>

<!-- MODAL DE CONFIRMACIÓN DE REPORTE A TRÁNSITO -->
<div class="modal fade" id="modalTransito" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="background: #0f172a; color: #f8fafc; border: 1px solid rgba(239,68,68,0.5);">
      <div class="modal-header border-secondary">
        <h5 class="modal-title fw-bold text-danger d-flex align-items-center gap-2">
            <!-- Bootstrap Icon: exclamation-triangle-fill -->
            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" class="bi bi-exclamation-triangle-fill" viewBox="0 0 16 16">
                <path d="M8.982 1.566a1.13 1.13 0 0 0-1.96 0L.165 13.233c-.457.778.091 1.767.98 1.767h13.713c.889 0 1.438-.99.98-1.767zM8 5c.535 0 .954.462.9.995l-.35 3.507a.552.552 0 0 1-1.1 0L7.1 5.995A.905.905 0 0 1 8 5m.002 6a1 1 0 1 1 0 2 1 1 0 0 1 0-2"/>
            </svg>
            <span>Reporte Oficial a Tránsito (Bolivia)</span>
        </h5>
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
        <button type="button" id="btnConfirmarTransito" class="btn btn-danger fw-bold d-inline-flex align-items-center gap-2">
            <!-- Bootstrap Icon: send-fill -->
            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" class="bi bi-send-fill" viewBox="0 0 16 16">
                <path d="M15.964.686a.5.5 0 0 0-.65-.65L.767 5.855H.766l-.452.18a.5.5 0 0 0-.082.887l.41.26.001.002 4.995 3.178 3.178 4.995.002.002.26.41a.5.5 0 0 0 .886-.083zm-1.833 1.89L6.637 10.07l-.215-.338a.5.5 0 0 0-.154-.154l-.338-.215 7.494-7.494 1.178-.471z"/>
            </svg>
            <span>Enviar reporte a Tránsito</span>
        </button>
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
    const htmlOriginal = btn.innerHTML;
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
        btn.innerHTML = htmlOriginal;
    }
});
</script>

<?php require __DIR__ . '/../layouts/footer.php'; ?>