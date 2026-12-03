(function () {
    function limpiar(texto) {
        return texto
            .normalize('NFD')
            .replace(/[̀-ͯ]/g, '')
            .toLowerCase()
            .replace(/[^a-z0-9\s]/g, ' ')
            .trim();
    }

    function generarSugerencias(nombres, paterno, materno, ocupados) {
        const listaNombres = limpiar(nombres).split(/\s+/).filter(Boolean);
        if (!listaNombres.length) return [];

        const nombre = listaNombres[0];
        const segundoNombre = listaNombres[1] || '';
        const apellido = limpiar(paterno).replace(/\s+/g, '');
        const inicialMaterno = limpiar(materno).charAt(0);

        const bases = [];
        if (apellido) {
            bases.push(nombre.charAt(0) + apellido);
            bases.push(nombre + '.' + apellido);
            bases.push(nombre + apellido.charAt(0));
            if (segundoNombre) bases.push(nombre.charAt(0) + segundoNombre.charAt(0) + apellido);
            if (inicialMaterno) bases.push(nombre.charAt(0) + apellido + inicialMaterno);
            bases.push(nombre + apellido);
        } else {
            bases.push(nombre);
        }

        const anio = String(new Date().getFullYear()).slice(-2);
        const resultado = [];
        const agregar = function (candidato) {
            const valor = candidato.slice(0, 50);
            if (valor.length >= 3 && !ocupados.has(valor) && !resultado.includes(valor)) {
                resultado.push(valor);
            }
        };

        bases.forEach(agregar);
        bases.forEach(function (base) { agregar(base + anio); });
        for (let i = 1; resultado.length < 4 && i <= 99; i++) {
            agregar(bases[0] + i);
        }
        return resultado.slice(0, 4);
    }

    document.addEventListener('DOMContentLoaded', function () {
        const accion = document.querySelector('form input[name="accion"][value="crear"]');
        if (!accion) return;
        const formulario = accion.closest('form');
        const campoNombres = formulario.querySelector('input[name="nombres"]');
        const campoPaterno = formulario.querySelector('input[name="apellido_paterno"]');
        const campoMaterno = formulario.querySelector('input[name="apellido_materno"]');
        const campoUsuario = formulario.querySelector('input[name="usuario"]');
        if (!campoNombres || !campoPaterno || !campoMaterno || !campoUsuario) return;

        const ocupados = new Set((window.usuariosOcupados || []).map(function (u) {
            return String(u).toLowerCase();
        }));

        const caja = document.createElement('div');
        caja.className = 'sugerencias-usuario';
        caja.setAttribute('aria-live', 'polite');
        campoUsuario.insertAdjacentElement('afterend', caja);

        const aviso = document.createElement('div');
        aviso.className = 'aviso-usuario small';
        caja.insertAdjacentElement('afterend', aviso);

        function mostrarSugerencias() {
            const sugerencias = generarSugerencias(campoNombres.value, campoPaterno.value, campoMaterno.value, ocupados);
            caja.innerHTML = '';
            if (!sugerencias.length) return;

            const titulo = document.createElement('span');
            titulo.className = 'sugerencias-titulo';
            titulo.textContent = 'Sugerencias:';
            caja.appendChild(titulo);

            sugerencias.forEach(function (sugerencia) {
                const boton = document.createElement('button');
                boton.type = 'button';
                boton.className = 'sugerencia-usuario';
                boton.textContent = sugerencia;
                boton.addEventListener('click', function () {
                    campoUsuario.value = sugerencia;
                    revisarUsuario();
                    campoUsuario.focus();
                });
                caja.appendChild(boton);
            });
        }

        function revisarUsuario() {
            const valor = campoUsuario.value.trim().toLowerCase();
            const propio = formulario.dataset.usuarioOriginal || '';
            if (valor !== '' && valor !== propio && ocupados.has(valor)) {
                aviso.textContent = 'Ese usuario ya existe. Elige otro o usa una sugerencia.';
                campoUsuario.setCustomValidity('Ese usuario ya existe.');
            } else {
                aviso.textContent = '';
                campoUsuario.setCustomValidity('');
            }
        }

        [campoNombres, campoPaterno, campoMaterno].forEach(function (campo) {
            campo.addEventListener('input', mostrarSugerencias);
        });
        campoUsuario.addEventListener('input', revisarUsuario);
        mostrarSugerencias();
    });
})();
