<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../app/controllers/AdminController.php';

$mensaje = '';
$error = '';

$licenciasPermitidas = AdminController::LICENCIAS_PERMITIDAS;
$departamentos = (new AdminModel($pdo))->departamentos();
$idsDepartamentos = array_map(static fn($d) => (int)$d['id_departamento'], $departamentos);
$nombresDepartamentos = array_column($departamentos, 'nombre', 'id_departamento');
$patronNombre = "\p{L}+(?:[ '\-]\p{L}+)*";
$enviado = $_POST;

const MAX_LICENCIA_BYTES = 5 * 1024 * 1024; // 5 MB

/**
 * Valida que el archivo subido sea una imagen real permitida y devuelve sus datos.
 *
 * @return array{0: ?string, 1: ?array} [error, ['tmp_path' => ..., 'mime' => ..., 'ext' => ..., 'nombre_archivo' => ...]]
 */
function validarFotoLicencia(array $archivo): array
{
    $code = $archivo['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($code === UPLOAD_ERR_NO_FILE) {
        return ['Debes subir una foto o tomar una foto en tiempo real de tu licencia.', null];
    }
    if ($code !== UPLOAD_ERR_OK) {
        return ['Error al recibir la foto de la licencia (código ' . (int)$code . ').', null];
    }

    $tmpPath = (string)($archivo['tmp_name'] ?? '');
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        return ['Archivo de licencia no válido.', null];
    }

    $size = (int)($archivo['size'] ?? 0);
    if ($size <= 0 || $size > MAX_LICENCIA_BYTES) {
        return ['La foto de la licencia debe pesar entre 1 KB y 5 MB.', null];
    }

    $infoImagen = @getimagesize($tmpPath);
    if ($infoImagen === false || empty($infoImagen[0]) || empty($infoImagen[1])) {
        return ['El archivo seleccionado no es una imagen válida. Sube una foto real de tu licencia.', null];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string)$finfo->file($tmpPath);

    $permitidos = [
        'image/jpeg' => 'jpg',
        'image/pjpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    if (!isset($permitidos[$mime])) {
        return ['Formato no permitido. Usa JPG, PNG o WEBP.', null];
    }

    $ext = $permitidos[$mime];
    $nombreLimpio = 'licencia_conductor.' . $ext;

    return [null, [
        'tmp_path'       => $tmpPath,
        'mime'           => $mime === 'image/pjpeg' ? 'image/jpeg' : $mime,
        'ext'            => $ext,
        'nombre_archivo' => $nombreLimpio,
    ]];
}

/**
 * Envía correo en texto plano + imagen adjunta en base64.
 */
function enviarCorreoConAdjunto(
    string $para,
    string $asunto,
    string $textoPlano,
    string $replyTo,
    array $adjunto
): bool {
    $contenidoBinario = @file_get_contents($adjunto['tmp_path']);
    if ($contenidoBinario === false || $contenidoBinario === '') {
        return false;
    }

    $boundary = '==MANA_BOUNDARY_' . bin2hex(random_bytes(12));
    $from = 'proyectogrupomana@gmail.com';
    $safeReplyTo = str_replace(["\r", "\n"], '', $replyTo);
    $safeAsunto = '=?UTF-8?B?' . base64_encode($asunto) . '?=';
    $adjuntoBase64 = chunk_split(base64_encode($contenidoBinario));

    $headers = "From: {$from}\r\n";
    $headers .= "Reply-To: {$safeReplyTo}\r\n";
    $headers .= "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: multipart/mixed; boundary=\"{$boundary}\"\r\n";

    $cuerpo = "--{$boundary}\r\n";
    $cuerpo .= "Content-Type: text/plain; charset=UTF-8\r\n";
    $cuerpo .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
    $cuerpo .= $textoPlano . "\r\n\r\n";

    $cuerpo .= "--{$boundary}\r\n";
    $cuerpo .= "Content-Type: {$adjunto['mime']}; name=\"{$adjunto['nombre_archivo']}\"\r\n";
    $cuerpo .= "Content-Transfer-Encoding: base64\r\n";
    $cuerpo .= "Content-Disposition: attachment; filename=\"{$adjunto['nombre_archivo']}\"\r\n\r\n";
    $cuerpo .= $adjuntoBase64 . "\r\n";
    $cuerpo .= "--{$boundary}--\r\n";

    return @mail($para, $safeAsunto, $cuerpo, $headers);
}

/**
 * Guarda la imagen validada en storage/licencias y registra la solicitud en BD.
 *
 * @return array{0: ?string, 1: ?int} [error, id_solicitud]
 */
function guardarSolicitudEnBaseDatos(
    PDO $pdo,
    array $persona,
    string $tipoLicencia,
    array $adjuntoFoto
): array {
    $dirRelativo = 'storage/licencias';
    $dirAbsoluto = __DIR__ . '/../../' . $dirRelativo;

    if (!is_dir($dirAbsoluto) && !@mkdir($dirAbsoluto, 0755, true) && !is_dir($dirAbsoluto)) {
        return ['No se pudo crear la carpeta para almacenar la foto de la licencia.', null];
    }

    $nombreUnico = 'lic_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $adjuntoFoto['ext'];
    $destinoAbsoluto = $dirAbsoluto . '/' . $nombreUnico;
    $rutaRelativa = $dirRelativo . '/' . $nombreUnico;

    if (!@copy($adjuntoFoto['tmp_path'], $destinoAbsoluto)) {
        return ['No se pudo guardar la foto de la licencia en el servidor.', null];
    }

    $sql = "INSERT INTO solicitudes_conductor
                (nombres, apellido_paterno, apellido_materno, id_departamento,
                 celular, direccion, correo, tipo_licencia, foto_licencia,
                 estado, correo_enviado)
            VALUES
                (:nombres, :apellido_paterno, :apellido_materno, :id_departamento,
                 :celular, :direccion, :correo, :tipo_licencia, :foto_licencia,
                 'PENDIENTE', 0)";

    $st = $pdo->prepare($sql);
    $st->execute([
        ':nombres'          => $persona['nombres'],
        ':apellido_paterno' => $persona['apellido_paterno'],
        ':apellido_materno' => $persona['apellido_materno'],
        ':id_departamento'  => (int)$persona['id_departamento'],
        ':celular'          => $persona['celular'],
        ':direccion'        => $persona['direccion'],
        ':correo'           => $persona['correo'],
        ':tipo_licencia'   => $tipoLicencia,
        ':foto_licencia'    => $rutaRelativa,
    ]);

    return [null, (int)$pdo->lastInsertId()];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tipoLicencia = trim($_POST['tipo_licencia'] ?? '');
    [$errorPersona, $persona] = validarDatosPersona($_POST, $idsDepartamentos);
    [$errorFoto, $adjuntoFoto] = validarFotoLicencia($_FILES['foto_licencia'] ?? []);

    if ($errorPersona !== null) {
        $error = $errorPersona;
    } elseif (!in_array($tipoLicencia, $licenciasPermitidas, true)) {
        $error = 'Selecciona tu tipo de licencia.';
    } elseif ($errorFoto !== null) {
        $error = $errorFoto;
    } else {
        try {
            [$errorBd, $idSolicitud] = guardarSolicitudEnBaseDatos($pdo, $persona, $tipoLicencia, $adjuntoFoto);

            if ($errorBd !== null || $idSolicitud === null) {
                $error = $errorBd ?? 'No se pudo guardar la solicitud en la base de datos.';
            } else {
                $correo = $persona['correo'];
                $para = 'proyectogrupomana@gmail.com';
                $asunto = 'Nueva solicitud para ser conductor';

                $texto = "Una persona solicitó ser conductor en MANA.\n\n";
                $texto .= "Folio de solicitud: #" . $idSolicitud . "\n";
                $texto .= "Nombre(s): " . $persona['nombres'] . "\n";
                $texto .= "Apellido paterno: " . $persona['apellido_paterno'] . "\n";
                $texto .= "Apellido materno: " . $persona['apellido_materno'] . "\n";
                $texto .= "Correo: " . $correo . "\n";
                $texto .= "Celular: " . $persona['celular'] . "\n";
                $texto .= "Departamento: " . ($nombresDepartamentos[$persona['id_departamento']] ?? '') . "\n";
                $texto .= "Dirección: " . $persona['direccion'] . "\n";
                $texto .= "Tipo de licencia: " . $tipoLicencia . "\n";
                $texto .= "Documento adjunto: Foto de licencia (" . $adjuntoFoto['nombre_archivo'] . ")\n";

                $correoEnviado = enviarCorreoConAdjunto($para, $asunto, $texto, $correo, $adjuntoFoto);

                if ($correoEnviado) {
                    $stCorreo = $pdo->prepare('UPDATE solicitudes_conductor SET correo_enviado = 1 WHERE id_solicitud = :id');
                    $stCorreo->execute([':id' => $idSolicitud]);
                    $mensaje = 'Tu solicitud y la foto de tu licencia fueron enviadas por correo y registradas en el sistema.';
                } else {
                    $mensaje = 'Tu solicitud quedó registrada en el sistema. (Nota: el envío por correo no está configurado o falló en este entorno).';
                }
                $enviado = [];
            }
        } catch (Throwable $e) {
            error_log('[MANA SOLICITUD BD] ' . $e->getMessage());
            $error = 'No se pudo guardar la solicitud. Revisa que el servicio de base de datos esté activo e inténtalo de nuevo.';
        }
    }
}

$pageTitle = 'Solicitar ser conductor';
require __DIR__ . '/../layouts/header.php';
?>

<link rel="stylesheet" href="../../public/css/auth_split.css?v=<?= filemtime(__DIR__ . '/../../public/css/auth_split.css') ?>">

<div class="split-container auth-login">

  <div class="split-left" style="background-image: url('../../public/img/solicitar_conductor.jpg');">
    <div class="split-left-top">
      <span class="split-marca">MANA</span>
      <a class="split-volver" href="login.php">Volver <span aria-hidden="true">→</span></a>
    </div>
    <div class="split-left-content">
      <span class="split-badge">Conducción Segura MANA</span>
      <h2>Únete a la red de <span>conductores protegidos</span></h2>
      <p>Envía tus datos para habilitar tu acceso al sistema de detección temprana de fatiga y microsueños en ruta.</p>
    </div>
  </div>

  <div class="split-right">
    <div class="card panel-card p-4 shadow-sm">
      <h2 class="fw-bold mb-1">Solicitar ser conductor</h2>
      <p class="muted">Escribe tus datos y te contactaremos.</p>

      <?php if ($mensaje): ?><div class="alert alert-success"><?= htmlspecialchars($mensaje) ?></div><?php endif; ?>
      <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>

      <form id="form-solicitud-conductor" method="post" action="" enctype="multipart/form-data">
        <label class="form-label" for="nombres">Nombre(s)</label>
        <input id="nombres" class="form-control mb-3" name="nombres" maxlength="80" pattern="<?= htmlspecialchars($patronNombre) ?>" title="Solo letras, sin números ni símbolos." data-solo-letras value="<?= htmlspecialchars($enviado['nombres'] ?? '') ?>" autocomplete="given-name" required>

        <div class="row g-2">
          <div class="col-sm-6">
            <label class="form-label" for="apellido_paterno">Apellido paterno</label>
            <input id="apellido_paterno" class="form-control mb-3" name="apellido_paterno" maxlength="60" pattern="<?= htmlspecialchars($patronNombre) ?>" title="Solo letras, sin números ni símbolos." data-solo-letras value="<?= htmlspecialchars($enviado['apellido_paterno'] ?? '') ?>" autocomplete="family-name" required>
          </div>
          <div class="col-sm-6">
            <label class="form-label" for="apellido_materno">Apellido materno</label>
            <input id="apellido_materno" class="form-control mb-3" name="apellido_materno" maxlength="60" pattern="<?= htmlspecialchars($patronNombre) ?>" title="Solo letras, sin números ni símbolos." data-solo-letras value="<?= htmlspecialchars($enviado['apellido_materno'] ?? '') ?>" required>
          </div>
        </div>

        <div class="row g-2">
          <div class="col-sm-6">
            <label class="form-label" for="id_departamento">Departamento</label>
            <select id="id_departamento" class="form-select mb-3" name="id_departamento" required>
              <option value="">Selecciona...</option>
              <?php foreach ($departamentos as $d): ?>
                <option value="<?= (int)$d['id_departamento'] ?>" <?= ((int)($enviado['id_departamento'] ?? 0) === (int)$d['id_departamento']) ? 'selected' : '' ?>><?= htmlspecialchars($d['nombre']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-sm-6">
            <label class="form-label" for="celular">Celular</label>
            <input id="celular" class="form-control mb-3" name="celular" inputmode="numeric" maxlength="8" pattern="[67][0-9]{7}" title="8 dígitos que empiecen con 6 o 7." placeholder="Ej. 71234567" data-celular value="<?= htmlspecialchars($enviado['celular'] ?? '') ?>" autocomplete="tel-national" required>
          </div>
        </div>

        <label class="form-label" for="direccion">Dirección (zona, calle y número)</label>
        <input id="direccion" class="form-control mb-3" name="direccion" minlength="5" maxlength="200" placeholder="Ej. Zona Sopocachi, calle Ecuador #123" value="<?= htmlspecialchars($enviado['direccion'] ?? '') ?>" autocomplete="street-address" required>

        <label class="form-label" for="correo">Correo electrónico</label>
        <input id="correo" class="form-control mb-3" type="email" name="correo" maxlength="120" value="<?= htmlspecialchars($enviado['correo'] ?? '') ?>" autocomplete="email" required>

        <label class="form-label" for="tipo_licencia">Tipo de licencia</label>
        <select id="tipo_licencia" class="form-select mb-3" name="tipo_licencia" required>
          <option value="">Selecciona una categoría...</option>
          <?php foreach ($licenciasPermitidas as $lic): ?>
            <option value="<?= htmlspecialchars($lic) ?>" <?= (($enviado['tipo_licencia'] ?? '') === $lic) ? 'selected' : '' ?>>
              <?= htmlspecialchars($lic) ?>
            </option>
          <?php endforeach; ?>
        </select>

        <!-- Documento: Foto de licencia (Subir archivo o Tomar foto en tiempo real) -->
        <div class="mb-4 p-3 rounded border border-secondary-subtle">
          <label class="form-label fw-semibold mb-1" for="foto_licencia">Foto de licencia de conducir</label>
          <div class="small muted mb-2">Sube una imagen clara (JPG, PNG o WEBP, máx. 5 MB) o captura una foto en tiempo real.</div>

          <div class="d-flex flex-wrap gap-2 mb-2">
            <input id="foto_licencia" class="form-control" type="file" name="foto_licencia" accept="image/jpeg,image/png,image/webp" required>
            <button id="btn-abrir-camara" class="btn btn-outline-info btn-sm" type="button">Tomar foto en tiempo real</button>
            <button id="btn-cerrar-camara" class="btn btn-outline-secondary btn-sm d-none" type="button">Cerrar cámara</button>
          </div>

          <div id="contenedor-camara" class="d-none mb-2">
            <video id="video-licencia" class="w-100 rounded bg-dark" autoplay playsinline style="max-height:240px;object-fit:cover;"></video>
            <button id="btn-capturar-foto" class="btn btn-success btn-sm mt-2" type="button">Capturar foto</button>
          </div>

          <div id="contenedor-preview" class="d-none mt-2 text-center">
            <div class="small text-success mb-1">Vista previa de la licencia:</div>
            <img id="img-preview-licencia" alt="Vista previa de la licencia" class="img-fluid rounded border" style="max-height:220px;object-fit:contain;">
            <div id="estado-archivo-licencia" class="small muted mt-1"></div>
          </div>
        </div>

        <button class="btn btn-vigia w-100 btn-lg" type="submit">Enviar solicitud</button>
      </form>

      <a class="d-block text-center mt-3 small solo-movil" href="login.php">Volver</a>
    </div>
  </div>

</div>

<script src="../../public/css/js/validar_persona.js"></script>
<script>
(function () {
  const inputArchivo = document.getElementById('foto_licencia');
  const btnAbrirCamara = document.getElementById('btn-abrir-camara');
  const btnCerrarCamara = document.getElementById('btn-cerrar-camara');
  const btnCapturar = document.getElementById('btn-capturar-foto');
  const contenedorCamara = document.getElementById('contenedor-camara');
  const videoEl = document.getElementById('video-licencia');
  const contenedorPreview = document.getElementById('contenedor-preview');
  const imgPreview = document.getElementById('img-preview-licencia');
  const estadoArchivo = document.getElementById('estado-archivo-licencia');

  let streamActivo = null;
  let objectUrlActual = null;

  function mostrarPreviewDesdeArchivo(file) {
    if (!file) return;
    if (!file.type || !file.type.startsWith('image/')) {
      alert('Selecciona un archivo de imagen válido.');
      inputArchivo.value = '';
      return;
    }
    if (file.size > 5 * 1024 * 1024) {
      alert('La imagen supera el límite de 5 MB.');
      inputArchivo.value = '';
      return;
    }

    if (objectUrlActual) {
      URL.revokeObjectURL(objectUrlActual);
    }
    objectUrlActual = URL.createObjectURL(file);
    imgPreview.src = objectUrlActual;
    contenedorPreview.classList.remove('d-none');
    const kb = Math.max(1, Math.round(file.size / 1024));
    estadoArchivo.textContent = `${file.name} (${kb} KB)`;
  }

  function detenerCamara() {
    if (streamActivo) {
      streamActivo.getTracks().forEach(track => track.stop());
      streamActivo = null;
    }
    videoEl.srcObject = null;
    contenedorCamara.classList.add('d-none');
    btnCerrarCamara.classList.add('d-none');
    btnAbrirCamara.classList.remove('d-none');
  }

  inputArchivo.addEventListener('change', function () {
    if (this.files && this.files[0]) {
      detenerCamara();
      mostrarPreviewDesdeArchivo(this.files[0]);
    }
  });

  btnAbrirCamara.addEventListener('click', async function () {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      alert('Tu navegador no permite usar la cámara directamente. Sube la foto desde tu dispositivo.');
      return;
    }
    try {
      detenerCamara();
      streamActivo = await navigator.mediaDevices.getUserMedia({
        video: { facingMode: { ideal: 'environment' } },
        audio: false
      });
      videoEl.srcObject = streamActivo;
      contenedorCamara.classList.remove('d-none');
      btnAbrirCamara.classList.add('d-none');
      btnCerrarCamara.classList.remove('d-none');
    } catch (e) {
      alert('No se pudo acceder a la cámara. Revisa los permisos del navegador o sube el archivo desde Descargas.');
    }
  });

  btnCerrarCamara.addEventListener('click', detenerCamara);

  btnCapturar.addEventListener('click', function () {
    if (!streamActivo || !videoEl.videoWidth || !videoEl.videoHeight) {
      alert('Espera un momento a que cargue la imagen de la cámara.');
      return;
    }
    const canvas = document.createElement('canvas');
    canvas.width = videoEl.videoWidth;
    canvas.height = videoEl.videoHeight;
    const ctx = canvas.getContext('2d');
    ctx.drawImage(videoEl, 0, 0, canvas.width, canvas.height);

    canvas.toBlob(function (blob) {
      if (!blob) {
        alert('No se pudo capturar la imagen.');
        return;
      }
      const archivoCapturado = new File([blob], 'licencia_camara.jpg', { type: 'image/jpeg' });
      if (typeof DataTransfer !== 'undefined') {
        const dt = new DataTransfer();
        dt.items.add(archivoCapturado);
        inputArchivo.files = dt.files;
      }
      mostrarPreviewDesdeArchivo(archivoCapturado);
      detenerCamara();
    }, 'image/jpeg', 0.9);
  });

  window.addEventListener('beforeunload', function () {
    detenerCamara();
    if (objectUrlActual) {
      URL.revokeObjectURL(objectUrlActual);
    }
  });
})();
</script>

<?php require __DIR__ . '/../layouts/footer.php'; ?>