<?php
require_once __DIR__ . '/../../app/helpers/auth.php';
require_role('ADMIN');
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/app.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$mensaje = '';
$error = '';

/**
 * Envía correo de notificación al postulante cuando su solicitud es rechazada.
 */
function enviarCorreoRechazoPostulante(
    string $correoPostulante,
    string $nombreCompleto,
    string $motivoRechazo
): bool {
    $correoLimpio = trim($correoPostulante);
    if ($correoLimpio === '' || !filter_var($correoLimpio, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $from = 'proyectogrupomana@gmail.com';
    $safeReplyTo = str_replace(["\r", "\n"], '', $from);
    $asunto = 'Actualización de tu solicitud para ser conductor - MANA';
    $safeAsunto = '=?UTF-8?B?' . base64_encode($asunto) . '?=';

    $motivoTexto = $motivoRechazo !== ''
        ? $motivoRechazo
        : 'No se cumplieron los requisitos documentales o de verificación en esta revisión.';

    $cuerpo = "Hola {$nombreCompleto},\n\n";
    $cuerpo .= "Lamentamos informarte que tu solicitud para ser conductor en MANA ha sido marcada como RECHAZADA.\n\n";
    $cuerpo .= "Motivo / observación:\n";
    $cuerpo .= $motivoTexto . "\n\n";
    $cuerpo .= "Si el inconveniente fue por legibilidad, reflejos o ángulo de la fotografía de tu licencia, te invitamos a enviar una nueva solicitud con una foto más clara y nítida de tu documento.\n\n";
    $cuerpo .= "Atentamente,\n";
    $cuerpo .= "Equipo MANA - Conducción Segura";

    $headers = "From: {$from}\r\n";
    $headers .= "Reply-To: {$safeReplyTo}\r\n";
    $headers .= "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";

    return @mail($correoLimpio, $safeAsunto, $cuerpo, $headers);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $idSolicitud = (int)($_POST['id_solicitud'] ?? 0);
    $nuevoEstado = (string)($_POST['estado'] ?? '');
    $motivoRechazo = trim((string)($_POST['motivo_rechazo'] ?? ''));
    if (mb_strlen($motivoRechazo) > 255) {
        $motivoRechazo = mb_substr($motivoRechazo, 0, 255);
    }
    $estadosValidos = ['PENDIENTE', 'APROBADA', 'RECHAZADA'];

    if ($idSolicitud > 0 && in_array($nuevoEstado, $estadosValidos, true)) {
        $stSol = $pdo->prepare("
            SELECT
                id_solicitud,
                nombres,
                apellido_paterno,
                apellido_materno,
                id_departamento,
                celular,
                direccion,
                correo,
                tipo_licencia
            FROM solicitudes_conductor
            WHERE id_solicitud = :id
            LIMIT 1
        ");
        $stSol->execute([':id' => $idSolicitud]);
        $datosSol = $stSol->fetch(PDO::FETCH_ASSOC);

        if (!$datosSol) {
            $error = 'La solicitud indicada no existe.';
        } else {
            $motivoParaGuardar = ($nuevoEstado === 'RECHAZADA' && $motivoRechazo !== '')
                ? $motivoRechazo
                : null;

            $stUpd = $pdo->prepare('
                UPDATE solicitudes_conductor
                SET estado = :estado, motivo_rechazo = :motivo
                WHERE id_solicitud = :id
            ');
            $stUpd->execute([
                ':estado' => $nuevoEstado,
                ':motivo' => $motivoParaGuardar,
                ':id'     => $idSolicitud,
            ]);

            if ($nuevoEstado === 'APROBADA') {
                $_SESSION['solicitud_aprobada_prellenado'] = [
                    'id_solicitud'     => (int)$datosSol['id_solicitud'],
                    'nombres'          => (string)$datosSol['nombres'],
                    'apellido_paterno' => (string)$datosSol['apellido_paterno'],
                    'apellido_materno' => (string)$datosSol['apellido_materno'],
                    'id_departamento'  => (int)$datosSol['id_departamento'],
                    'celular'          => (string)$datosSol['celular'],
                    'direccion'        => (string)$datosSol['direccion'],
                    'correo'           => (string)$datosSol['correo'],
                    'tipo_licencia'   => (string)$datosSol['tipo_licencia'],
                ];

                header('Location: usuarios.php?desde_solicitud=1');
                exit;
            }

            if ($nuevoEstado === 'RECHAZADA') {
                $nombrePostulante = trim(
                    ($datosSol['nombres'] ?? '') . ' ' .
                    ($datosSol['apellido_paterno'] ?? '') . ' ' .
                    ($datosSol['apellido_materno'] ?? '')
                );
                $enviadoPostulante = enviarCorreoRechazoPostulante(
                    (string)($datosSol['correo'] ?? ''),
                    $nombrePostulante !== '' ? $nombrePostulante : 'Postulante',
                    $motivoRechazo
                );

                $mensaje = 'Estado de la solicitud #' . $idSolicitud . ' actualizado a RECHAZADA.';
                if ($enviadoPostulante) {
                    $mensaje .= ' Se envió el correo de notificación al postulante.';
                } else {
                    $mensaje .= ' (Nota: el correo al postulante no pudo enviarse en este entorno).';
                }
            } else {
                $mensaje = 'Estado de la solicitud #' . $idSolicitud . ' actualizado a ' . $nuevoEstado . '.';
            }
        }
    } else {
        $error = 'Solicitud o estado no válido.';
    }
}

$solicitudes = [];
try {
    $solicitudes = $pdo->query("
        SELECT
            s.id_solicitud,
            s.nombres,
            s.apellido_paterno,
            s.apellido_materno,
            d.nombre AS departamento,
            s.celular,
            s.direccion,
            s.correo,
            s.tipo_licencia,
            s.foto_licencia,
            s.estado,
            s.motivo_rechazo,
            s.correo_enviado,
            s.fecha_creacion
        FROM solicitudes_conductor s
        LEFT JOIN departamentos d ON d.id_departamento = s.id_departamento
        ORDER BY s.fecha_creacion DESC, s.id_solicitud DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $error = 'No se pudieron cargar las solicitudes. Verifica que exista la tabla solicitudes_conductor y la columna motivo_rechazo.';
}

$pageTitle = 'Solicitudes de conductores';
require __DIR__ . '/../layouts/header.php';
?>
<link rel="stylesheet" href="<?= htmlspecialchars(APP_BASE_URL) ?>/public/css/admin_neon.css">

<div class="admin-neon-green">
  <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
      <div class="text-uppercase small text-success fw-bold">Administración</div>
      <h1 class="fw-bold">Solicitudes de conductores</h1>
      <p class="muted mb-0">Revisa los postulantes registrados y la foto de su licencia.</p>
    </div>
    <div class="d-flex gap-2">
      <a href="usuarios.php" class="btn btn-outline-info">Conductores</a>
      <a href="index.php" class="btn btn-outline-secondary">Volver al panel</a>
    </div>
  </div>

  <?php if ($mensaje): ?><div class="alert alert-success"><?= htmlspecialchars($mensaje) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>

  <div class="card panel-card p-3">
    <div class="table-responsive">
      <table class="table table-dark table-hover align-middle mb-0">
        <thead>
          <tr>
            <th>#</th>
            <th>Postulante</th>
            <th>Contacto</th>
            <th>Ubicación</th>
            <th>Licencia</th>
            <th>Foto</th>
            <th>Estado</th>
            <th>Acción</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$solicitudes): ?>
            <tr>
              <td colspan="8" class="text-center muted py-4">No hay solicitudes registradas todavía.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($solicitudes as $sol): ?>
              <?php
                $nombreCompleto = trim($sol['nombres'] . ' ' . $sol['apellido_paterno'] . ' ' . $sol['apellido_materno']);
                $rutaFoto = ltrim((string)$sol['foto_licencia'], '/');
                $urlFoto = htmlspecialchars(APP_BASE_URL) . '/' . htmlspecialchars($rutaFoto);
                $badgeClass = match ($sol['estado']) {
                    'APROBADA'  => 'bg-success',
                    'RECHAZADA' => 'bg-danger',
                    default     => 'bg-warning text-dark',
                };
              ?>
              <tr>
                <td><?= (int)$sol['id_solicitud'] ?></td>
                <td>
                  <div class="fw-bold"><?= htmlspecialchars($nombreCompleto) ?></div>
                  <div class="small muted"><?= htmlspecialchars($sol['fecha_creacion']) ?></div>
                </td>
                <td>
                  <div><?= htmlspecialchars($sol['correo']) ?></div>
                  <div class="small muted">Cel: <?= htmlspecialchars($sol['celular']) ?></div>
                </td>
                <td>
                  <div><?= htmlspecialchars($sol['departamento'] ?? '—') ?></div>
                  <div class="small muted"><?= htmlspecialchars($sol['direccion']) ?></div>
                </td>
                <td><span class="badge bg-secondary"><?= htmlspecialchars($sol['tipo_licencia']) ?></span></td>
                <td>
                  <?php if ($rutaFoto !== ''): ?>
                    <a href="<?= $urlFoto ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-info">
                      Ver licencia
                    </a>
                  <?php else: ?>
                    <span class="small muted">Sin foto</span>
                  <?php endif; ?>
                </td>
                <td>
                  <span class="badge <?= $badgeClass ?>"><?= htmlspecialchars($sol['estado']) ?></span>
                  <?php if ($sol['estado'] === 'RECHAZADA' && !empty($sol['motivo_rechazo'])): ?>
                    <div class="small text-danger mt-1">Motivo: <?= htmlspecialchars($sol['motivo_rechazo']) ?></div>
                  <?php endif; ?>
                  <?php if ((int)$sol['correo_enviado'] === 1): ?>
                    <div class="small text-success mt-1">Correo enviado</div>
                  <?php endif; ?>
                </td>
                <td>
                  <form method="post" action="" class="d-flex flex-column gap-1" style="min-width: 210px;">
                    <input type="hidden" name="id_solicitud" value="<?= (int)$sol['id_solicitud'] ?>">
                    <div class="d-flex gap-1">
                      <select name="estado" class="form-select form-select-sm select-estado-solicitud">
                        <?php foreach (['PENDIENTE', 'APROBADA', 'RECHAZADA'] as $est): ?>
                          <option value="<?= $est ?>" <?= $sol['estado'] === $est ? 'selected' : '' ?>><?= $est ?></option>
                        <?php endforeach; ?>
                      </select>
                      <button type="submit" class="btn btn-sm btn-vigia">Guardar</button>
                    </div>
                    <input type="text"
                           name="motivo_rechazo"
                           class="form-control form-control-sm input-motivo-rechazo <?= $sol['estado'] === 'RECHAZADA' ? '' : 'd-none' ?>"
                           maxlength="255"
                           placeholder="Motivo (ej. foto borrosa, categoría...)"
                           value="<?= htmlspecialchars((string)($sol['motivo_rechazo'] ?? '')) ?>">
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
(function () {
  document.querySelectorAll('.select-estado-solicitud').forEach(function (selectEl) {
    const formEl = selectEl.closest('form');
    const inputMotivo = formEl ? formEl.querySelector('.input-motivo-rechazo') : null;
    if (!inputMotivo) return;

    function toggleMotivo() {
      if (selectEl.value === 'RECHAZADA') {
        inputMotivo.classList.remove('d-none');
      } else {
        inputMotivo.classList.add('d-none');
      }
    }

    selectEl.addEventListener('change', toggleMotivo);
    toggleMotivo();
  });
})();
</script>

<?php require __DIR__ . '/../layouts/footer.php'; ?>