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
$tiposFoto = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
$maxFotoMb = 5;

function leerFotoLicencia(string $campo, string $lado, array $tiposFoto, int $maxFotoMb): array
{
    $archivo = $_FILES[$campo] ?? null;
    if (!$archivo || ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ["La foto del $lado de tu licencia es obligatoria.", null];
    }
    if ($archivo['error'] === UPLOAD_ERR_INI_SIZE || $archivo['error'] === UPLOAD_ERR_FORM_SIZE || $archivo['size'] > $maxFotoMb * 1024 * 1024) {
        return ["La foto del $lado de tu licencia supera los $maxFotoMb MB.", null];
    }
    if ($archivo['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($archivo['tmp_name'])) {
        return ["No se pudo subir la foto del $lado de tu licencia. Inténtalo de nuevo.", null];
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($archivo['tmp_name']);
    if (!isset($tiposFoto[$mime]) || @getimagesize($archivo['tmp_name']) === false) {
        return ["La foto del $lado de tu licencia debe ser una imagen JPG, PNG o WEBP.", null];
    }
    return [null, [
        'nombre' => 'licencia_' . $lado . '.' . $tiposFoto[$mime],
        'mime' => $mime,
        'contenido' => file_get_contents($archivo['tmp_name']),
    ]];
}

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
<<<<<<< HEAD
    [$errorFoto, $adjuntoFoto] = validarFotoLicencia($_FILES['foto_licencia'] ?? []);
=======
    [$errorAnverso, $fotoAnverso] = leerFotoLicencia('licencia_anverso', 'anverso', $tiposFoto, $maxFotoMb);
    [$errorReverso, $fotoReverso] = leerFotoLicencia('licencia_reverso', 'reverso', $tiposFoto, $maxFotoMb);
>>>>>>> ac3c0ca01b576e68f9ce09c1369187643a230d85

    if ($errorPersona !== null) {
        $error = $errorPersona;
    } elseif (!in_array($tipoLicencia, $licenciasPermitidas, true)) {
        $error = 'Selecciona tu tipo de licencia.';
<<<<<<< HEAD
    } elseif ($errorFoto !== null) {
        $error = $errorFoto;
=======
    } elseif ($errorAnverso !== null) {
        $error = $errorAnverso;
    } elseif ($errorReverso !== null) {
        $error = $errorReverso;
>>>>>>> ac3c0ca01b576e68f9ce09c1369187643a230d85
    } else {
        try {
            [$errorBd, $idSolicitud] = guardarSolicitudEnBaseDatos($pdo, $persona, $tipoLicencia, $adjuntoFoto);

<<<<<<< HEAD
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
=======
        $texto = "Una persona solicitó ser conductor en MANA.\n\n";
        $texto .= "Nombre(s): " . $persona['nombres'] . "\n";
        $texto .= "Apellido paterno: " . $persona['apellido_paterno'] . "\n";
        $texto .= "Apellido materno: " . $persona['apellido_materno'] . "\n";
        $texto .= "Correo: " . $correo . "\n";
        $texto .= "Celular: " . $persona['celular'] . "\n";
        $texto .= "Departamento: " . ($nombresDepartamentos[$persona['id_departamento']] ?? '') . "\n";
        $texto .= "Dirección: " . $persona['direccion'] . "\n";
        $texto .= "Tipo de licencia: " . $tipoLicencia . "\n\n";
        $texto .= "Se adjuntan las fotos del anverso y del reverso de la licencia.\n";

        $limite = 'mana_' . bin2hex(random_bytes(12));
        $cuerpo = "--$limite\r\n";
        $cuerpo .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $cuerpo .= "Content-Transfer-Encoding: base64\r\n\r\n";
        $cuerpo .= chunk_split(base64_encode($texto));
        foreach ([$fotoAnverso, $fotoReverso] as $foto) {
            $cuerpo .= "--$limite\r\n";
            $cuerpo .= "Content-Type: " . $foto['mime'] . "; name=\"" . $foto['nombre'] . "\"\r\n";
            $cuerpo .= "Content-Transfer-Encoding: base64\r\n";
            $cuerpo .= "Content-Disposition: attachment; filename=\"" . $foto['nombre'] . "\"\r\n\r\n";
            $cuerpo .= chunk_split(base64_encode($foto['contenido']));
        }
        $cuerpo .= "--$limite--\r\n";

        $cabeceras = "From: proyectogrupomana@gmail.com\r\n";
        $cabeceras .= "Reply-To: " . $correo . "\r\n";
        $cabeceras .= "MIME-Version: 1.0\r\n";
        $cabeceras .= "Content-Type: multipart/mixed; boundary=\"$limite\"\r\n";

        if (mail($para, $asunto, $cuerpo, $cabeceras)) {
            $mensaje = 'Tu solicitud fue enviada. Te responderemos a tu correo.';
            $enviado = [];
        } else {
            $error = 'No se pudo enviar la solicitud. Inténtalo más tarde.';
>>>>>>> ac3c0ca01b576e68f9ce09c1369187643a230d85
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
<<<<<<< HEAD

      <form id="form-solicitud-conductor" method="post" action="" enctype="multipart/form-data">
=======
      
      <form method="post" action="" enctype="multipart/form-data">
>>>>>>> ac3c0ca01b576e68f9ce09c1369187643a230d85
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

<<<<<<< HEAD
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
=======
        <span class="form-label d-block">Fotos de tu licencia <span class="text-danger">*</span></span>
        <div class="row g-2">
          <?php foreach (['anverso' => 'Anverso', 'reverso' => 'Reverso'] as $lado => $textoLado): ?>
          <div class="col-6">
            <label class="subir-licencia" for="licencia_<?= $lado ?>">
              <input id="licencia_<?= $lado ?>" class="subir-licencia-input" type="file" name="licencia_<?= $lado ?>" accept="image/jpeg,image/png,image/webp" data-vista-licencia="<?= $lado ?>" required>
              <img id="vista_<?= $lado ?>" class="subir-licencia-vista" alt="Vista previa de la licencia (<?= $lado ?>)">
              <span class="subir-licencia-vacio">
                <svg xmlns="http://www.w3.org/2000/svg" width="26" height="26" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                  <path d="M.5 9.9a.5.5 0 0 1 .5.5v2.5a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-2.5a.5.5 0 0 1 1 0v2.5a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2v-2.5a.5.5 0 0 1 .5-.5"/>
                  <path d="M7.646 1.146a.5.5 0 0 1 .708 0l3 3a.5.5 0 0 1-.708.708L8.5 2.707V11.5a.5.5 0 0 1-1 0V2.707L5.354 4.854a.5.5 0 1 1-.708-.708z"/>
                </svg>
                <span class="subir-licencia-titulo"><?= $textoLado ?></span>
                <span class="subir-licencia-ayuda">Toca para subir la foto</span>
              </span>
            </label>
            <div class="subir-licencia-estado" id="estado_<?= $lado ?>">Campo obligatorio</div>
          </div>
          <?php endforeach; ?>
        </div>
        <div class="small muted mt-2 mb-4">Sube una foto clara de cada lado de tu licencia. JPG, PNG o WEBP, máximo <?= $maxFotoMb ?> MB por foto.</div>
>>>>>>> ac3c0ca01b576e68f9ce09c1369187643a230d85

        <button class="btn btn-vigia w-100 btn-lg" type="submit">Enviar solicitud</button>
      </form>

      <a class="d-block text-center mt-3 small solo-movil" href="login.php">Volver</a>
    </div>
  </div>

</div>

<script src="../../public/css/js/validar_persona.js"></script>
<script>
<<<<<<< HEAD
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
=======
document.querySelectorAll('[data-vista-licencia]').forEach(function (campo) {
    const lado = campo.dataset.vistaLicencia;
    const caja = campo.closest('.subir-licencia');
    const vista = document.getElementById('vista_' + lado);
    const estado = document.getElementById('estado_' + lado);
    const maximo = <?= $maxFotoMb ?> * 1024 * 1024;

    function mostrarEstado(texto, clase) {
        estado.textContent = texto;
        estado.classList.remove('es-listo', 'es-error');
        if (clase) estado.classList.add(clase);
    }

    campo.addEventListener('change', function () {
        const archivo = campo.files && campo.files[0];
        campo.setCustomValidity('');
        if (vista.getAttribute('src')) URL.revokeObjectURL(vista.src);
        vista.removeAttribute('src');
        caja.classList.remove('con-foto', 'con-error');
        if (!archivo) {
            mostrarEstado('Campo obligatorio');
            return;
        }
        if (!['image/jpeg', 'image/png', 'image/webp'].includes(archivo.type)) {
            campo.setCustomValidity('Solo se permiten imágenes JPG, PNG o WEBP.');
            caja.classList.add('con-error');
            mostrarEstado('Solo JPG, PNG o WEBP', 'es-error');
            campo.reportValidity();
        } else if (archivo.size > maximo) {
            campo.setCustomValidity('La foto supera los <?= $maxFotoMb ?> MB.');
            caja.classList.add('con-error');
            mostrarEstado('Supera los <?= $maxFotoMb ?> MB', 'es-error');
            campo.reportValidity();
        } else {
            vista.src = URL.createObjectURL(archivo);
            caja.classList.add('con-foto');
            mostrarEstado('Foto lista ✓', 'es-listo');
        }
    });

    campo.addEventListener('invalid', function () {
        caja.classList.add('con-error');
        if (!campo.files || !campo.files.length) mostrarEstado('Campo obligatorio', 'es-error');
    });
});
>>>>>>> ac3c0ca01b576e68f9ce09c1369187643a230d85
</script>

<?php require __DIR__ . '/../layouts/footer.php'; ?>