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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tipoLicencia = trim($_POST['tipo_licencia'] ?? '');
    [$errorPersona, $persona] = validarDatosPersona($_POST, $idsDepartamentos);
    [$errorAnverso, $fotoAnverso] = leerFotoLicencia('licencia_anverso', 'anverso', $tiposFoto, $maxFotoMb);
    [$errorReverso, $fotoReverso] = leerFotoLicencia('licencia_reverso', 'reverso', $tiposFoto, $maxFotoMb);

    if ($errorPersona !== null) {
        $error = $errorPersona;
    } elseif (!in_array($tipoLicencia, $licenciasPermitidas, true)) {
        $error = 'Selecciona tu tipo de licencia.';
    } elseif ($errorAnverso !== null) {
        $error = $errorAnverso;
    } elseif ($errorReverso !== null) {
        $error = $errorReverso;
    } else {
        $correo = $persona['correo'];
        $para = 'proyectogrupomana@gmail.com';
        $asunto = 'Nueva solicitud para ser conductor';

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
      
      <form method="post" action="" enctype="multipart/form-data">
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

        <button class="btn btn-vigia w-100 btn-lg" type="submit">Enviar solicitud</button>
      </form>

      <a class="d-block text-center mt-3 small solo-movil" href="login.php">Volver</a>
    </div>
  </div>

</div>

<script src="../../public/css/js/validar_persona.js"></script>
<script>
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
</script>

<?php require __DIR__ . '/../layouts/footer.php'; ?>