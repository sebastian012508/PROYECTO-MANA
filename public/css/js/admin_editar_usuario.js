document.addEventListener('DOMContentLoaded', function () {
    function configurarOjo(idInput, idBoton, idAbrir, idCerrar) {
        const input  = document.getElementById(idInput);
        const btn    = document.getElementById(idBoton);
        const abrir  = document.getElementById(idAbrir);
        const cerrar = document.getElementById(idCerrar);

        if (input && btn) {
            btn.addEventListener('click', function () {
                const esOculto = input.type === 'password';
                input.type = esOculto ? 'text' : 'password';
                if (abrir) abrir.classList.toggle('d-none', esOculto);
                if (cerrar) cerrar.classList.toggle('d-none', !esOculto);
            });
        }
    }

    configurarOjo('delete_password_confirmacion', 'btn-toggle-password-delete', 'icono-ojo-abrir-delete', 'icono-ojo-cerrar-delete');

    const formulario    = document.getElementById('form-conductor');
    const tarjeta       = document.getElementById('tarjeta-form-conductor');
    const titulo        = document.getElementById('titulo-form-conductor');
    const campoAccion   = document.getElementById('form_accion');
    const campoId       = document.getElementById('form_id_usuario');
    const campoNombres  = document.getElementById('crear_nombres');
    const campoPaterno  = document.getElementById('crear_apellido_paterno');
    const campoMaterno  = document.getElementById('crear_apellido_materno');
    const campoUsuario  = document.getElementById('crear_usuario');
    const campoCorreo   = document.getElementById('crear_correo');
    const campoCelular  = document.getElementById('crear_celular');
    const campoDepto    = document.getElementById('crear_departamento');
    const campoDireccion = document.getElementById('crear_direccion');
    const campoLicencia = document.getElementById('crear_tipo_licencia');
    const bloqueEstado  = document.getElementById('bloque_estado');
    const campoActivo   = document.getElementById('crear_activo');
    const campoPassword = document.getElementById('password_conductor');
    const labelPassword = document.getElementById('label_password');
    const ayudaPassword = document.getElementById('ayuda_password');
    const btnEnviar     = document.getElementById('btn-enviar-conductor');
    const btnCancelar   = document.getElementById('btn-cancelar-edicion');
    const ojoAbrir      = document.getElementById('icono-ojo-abrir-admin');
    const ojoCerrar     = document.getElementById('icono-ojo-cerrar-admin');

    if (!formulario) return;

    const textoAyudaCrear = ayudaPassword ? ayudaPassword.innerHTML : '';

    function limpiarPassword() {
        if (campoPassword) {
            campoPassword.value = '';
            campoPassword.type = 'password';
        }
        if (ojoAbrir) ojoAbrir.classList.remove('d-none');
        if (ojoCerrar) ojoCerrar.classList.add('d-none');
    }

    function avisarCambioUsuario(editando) {
        if (campoUsuario) campoUsuario.dispatchEvent(new Event('input', { bubbles: true }));
        if (campoNombres) campoNombres.dispatchEvent(new Event('input', { bubbles: true }));
        const caja = formulario.querySelector('.sugerencias-usuario');
        if (caja) caja.classList.toggle('d-none', editando);
    }

    function modoCrear() {
        formulario.reset();
        campoAccion.value = 'crear';
        campoId.value = '';
        delete formulario.dataset.usuarioOriginal;
        titulo.textContent = 'Registrar conductor';
        btnEnviar.textContent = 'Crear cuenta';
        btnCancelar.classList.add('d-none');
        bloqueEstado.classList.add('d-none');
        campoActivo.disabled = true;
        campoPassword.required = true;
        labelPassword.textContent = 'Contraseña segura';
        ayudaPassword.innerHTML = textoAyudaCrear;
        tarjeta.classList.remove('border', 'border-info');
        document.querySelectorAll('.btn-editar-conductor').forEach(function (b) {
            b.classList.remove('active');
        });
        limpiarPassword();
        avisarCambioUsuario(false);
    }

    function modoEditar(btn) {
        const dato = function (nombre) { return btn.getAttribute(nombre) || ''; };

        campoAccion.value = 'editar';
        campoId.value = dato('data-id');
        campoNombres.value = dato('data-nombres');
        campoPaterno.value = dato('data-apellido-paterno');
        campoMaterno.value = dato('data-apellido-materno');
        campoUsuario.value = dato('data-usuario');
        campoCorreo.value = dato('data-correo');
        campoCelular.value = dato('data-celular');
        const depto = dato('data-departamento');
        campoDepto.value = depto === '0' ? '' : depto;
        campoDireccion.value = dato('data-direccion');
        campoLicencia.value = dato('data-licencia');
        campoActivo.value = dato('data-activo') || '1';
        formulario.dataset.usuarioOriginal = dato('data-usuario').toLowerCase();

        titulo.textContent = 'Editar conductor';
        btnEnviar.textContent = 'Guardar cambios';
        btnCancelar.classList.remove('d-none');
        bloqueEstado.classList.remove('d-none');
        campoActivo.disabled = false;
        campoPassword.required = false;
        labelPassword.textContent = 'Nueva contraseña (opcional)';
        ayudaPassword.textContent = 'Déjalo en blanco si no deseas cambiar la contraseña actual del conductor.';
        tarjeta.classList.add('border', 'border-info');
        document.querySelectorAll('.btn-editar-conductor').forEach(function (b) {
            b.classList.toggle('active', b === btn);
        });
        limpiarPassword();
        avisarCambioUsuario(true);

        tarjeta.scrollIntoView({ behavior: 'smooth', block: 'start' });
        campoNombres.focus({ preventScroll: true });
    }

    document.querySelectorAll('.btn-editar-conductor').forEach(function (btn) {
        btn.addEventListener('click', function () {
            modoEditar(btn);
        });
    });

    if (btnCancelar) btnCancelar.addEventListener('click', modoCrear);

    const botonesEliminar   = document.querySelectorAll('.btn-eliminar-conductor');
    const delCampoId        = document.getElementById('delete_id_usuario');
    const delSpanCuenta     = document.getElementById('delete_nombre_cuenta');
    const delSpanNombre     = document.getElementById('delete_nombre_completo');
    const delInputPass      = document.getElementById('delete_password_confirmacion');
    const ojoAbrirDelete    = document.getElementById('icono-ojo-abrir-delete');
    const ojoCerrarDelete   = document.getElementById('icono-ojo-cerrar-delete');

    botonesEliminar.forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (delCampoId) delCampoId.value = btn.getAttribute('data-id') || '';
            if (delSpanCuenta) delSpanCuenta.textContent = btn.getAttribute('data-usuario') || '';
            if (delSpanNombre) delSpanNombre.textContent = btn.getAttribute('data-nombre') || '';

            if (delInputPass) {
                delInputPass.value = '';
                delInputPass.type = 'password';
            }
            if (ojoAbrirDelete) ojoAbrirDelete.classList.remove('d-none');
            if (ojoCerrarDelete) ojoCerrarDelete.classList.add('d-none');
        });
    });
});
