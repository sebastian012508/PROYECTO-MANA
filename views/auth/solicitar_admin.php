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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tipoLicencia = trim($_POST['tipo_licencia'] ?? '');
    [$errorPersona, $persona] = validarDatosPersona($_POST, $idsDepartamentos);

    if ($errorPersona !== null) {
        $error = $errorPersona;
    } elseif (!in_array($tipoLicencia, $licenciasPermitidas, true)) {
        $error = 'Selecciona tu tipo de licencia.';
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
        $texto .= "Tipo de licencia: " . $tipoLicencia . "\n";

        $cabeceras = "From: proyectogrupomana@gmail.com\r\n";
        $cabeceras .= "Reply-To: " . $correo . "\r\n";
        $cabeceras .= "Content-Type: text/plain; charset=UTF-8\r\n";

        if (mail($para, $asunto, $texto, $cabeceras)) {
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
      
      <form method="post" action="">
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
        <select id="tipo_licencia" class="form-select mb-4" name="tipo_licencia" required>
          <option value="">Selecciona una categoría...</option>
          <?php foreach ($licenciasPermitidas as $lic): ?>
            <option value="<?= htmlspecialchars($lic) ?>" <?= (($enviado['tipo_licencia'] ?? '') === $lic) ? 'selected' : '' ?>>
              <?= htmlspecialchars($lic) ?>
            </option>
          <?php endforeach; ?>
        </select>

        <button class="btn btn-vigia w-100 btn-lg" type="submit">Enviar solicitud</button>
      </form>

      <a class="d-block text-center mt-3 small solo-movil" href="login.php">Volver</a>
    </div>
  </div>

</div>

<script src="../../public/css/js/validar_persona.js"></script>

<?php require __DIR__ . '/../layouts/footer.php'; ?>