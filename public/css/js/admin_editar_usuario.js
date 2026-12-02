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

    configurarOjo('edit_password', 'btn-toggle-password-edit', 'icono-ojo-abrir-edit', 'icono-ojo-cerrar-edit');
    configurarOjo('delete_password_confirmacion', 'btn-toggle-password-delete', 'icono-ojo-abrir-delete', 'icono-ojo-cerrar-delete');

    const botonesEditar = document.querySelectorAll('.btn-editar-conductor');
    const campoId       = document.getElementById('edit_id_usuario');
    const campoNombres  = document.getElementById('edit_nombres');
    const campoPaterno  = document.getElementById('edit_apellido_paterno');
    const campoMaterno  = document.getElementById('edit_apellido_materno');
    const campoUsuario  = document.getElementById('edit_usuario');
    const campoCorreo   = document.getElementById('edit_correo');
    const campoCelular  = document.getElementById('edit_celular');
    const campoDepto    = document.getElementById('edit_departamento');
    const campoDireccion = document.getElementById('edit_direccion');
    const campoLicencia = document.getElementById('edit_tipo_licencia');
    const campoActivo   = document.getElementById('edit_activo');
    const inputPassEdit = document.getElementById('edit_password');
    const ojoAbrirEdit  = document.getElementById('icono-ojo-abrir-edit');
    const ojoCerrarEdit = document.getElementById('icono-ojo-cerrar-edit');

    botonesEditar.forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (campoId) campoId.value = btn.getAttribute('data-id') || '';
            if (campoNombres) campoNombres.value = btn.getAttribute('data-nombres') || '';
            if (campoPaterno) campoPaterno.value = btn.getAttribute('data-apellido-paterno') || '';
            if (campoMaterno) campoMaterno.value = btn.getAttribute('data-apellido-materno') || '';
            if (campoUsuario) campoUsuario.value = btn.getAttribute('data-usuario') || '';
            if (campoCorreo) campoCorreo.value = btn.getAttribute('data-correo') || '';
            if (campoCelular) campoCelular.value = btn.getAttribute('data-celular') || '';
            if (campoDepto) {
                const depto = btn.getAttribute('data-departamento') || '';
                campoDepto.value = depto === '0' ? '' : depto;
            }
            if (campoDireccion) campoDireccion.value = btn.getAttribute('data-direccion') || '';
            if (campoLicencia) campoLicencia.value = btn.getAttribute('data-licencia') || '';
            if (campoActivo) campoActivo.value = btn.getAttribute('data-activo') || '1';

            if (inputPassEdit) {
                inputPassEdit.value = '';
                inputPassEdit.type = 'password';
            }
            if (ojoAbrirEdit) ojoAbrirEdit.classList.remove('d-none');
            if (ojoCerrarEdit) ojoCerrarEdit.classList.add('d-none');
        });
    });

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