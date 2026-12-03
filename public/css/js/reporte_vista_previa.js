(function () {
    function crearVentana() {
        const ventana = document.createElement('div');
        ventana.className = 'modal fade';
        ventana.id = 'vista-previa-reporte';
        ventana.tabIndex = -1;
        ventana.setAttribute('aria-labelledby', 'vista-previa-titulo');
        ventana.setAttribute('aria-hidden', 'true');
        ventana.innerHTML =
            '<div class="modal-dialog modal-xl modal-dialog-centered">' +
                '<div class="modal-content" style="background:#0f1c2e;color:#fff;border:1px solid rgba(255,255,255,0.12);border-radius:16px;">' +
                    '<div class="modal-header" style="border-bottom:1px solid rgba(255,255,255,0.1);">' +
                        '<h5 class="modal-title" id="vista-previa-titulo">Vista previa del reporte</h5>' +
                        '<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>' +
                    '</div>' +
                    '<div class="modal-body p-0" style="position:relative;background:#525659;">' +
                        '<div class="vista-previa-cargando" style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;color:#fff;">Generando vista previa...</div>' +
                        '<iframe title="Vista previa del reporte en PDF" style="display:block;width:100%;height:75vh;border:0;position:relative;"></iframe>' +
                    '</div>' +
                    '<div class="modal-footer" style="border-top:1px solid rgba(255,255,255,0.1);">' +
                        '<button type="button" class="btn btn-outline-light" data-bs-dismiss="modal">Cerrar</button>' +
                        '<button type="button" class="btn btn-vigia vista-previa-descargar">Descargar PDF</button>' +
                    '</div>' +
                '</div>' +
            '</div>';
        document.body.appendChild(ventana);
        return ventana;
    }

    function direccion(formulario, verEnLinea) {
        const datos = new URLSearchParams(new FormData(formulario));
        if (verEnLinea) {
            datos.set('ver', '1');
        }
        return formulario.action + '?' + datos.toString();
    }

    document.addEventListener('DOMContentLoaded', function () {
        const botones = document.querySelectorAll('[data-vista-previa]');
        if (!botones.length) return;

        let ventana = null;
        let formularioActual = null;

        botones.forEach(function (boton) {
            boton.addEventListener('click', function () {
                formularioActual = boton.closest('form');
                if (!formularioActual) return;

                if (!ventana) {
                    ventana = crearVentana();
                    const marco = ventana.querySelector('iframe');
                    const cargando = ventana.querySelector('.vista-previa-cargando');
                    marco.addEventListener('load', function () {
                        cargando.style.display = 'none';
                    });
                    ventana.querySelector('.vista-previa-descargar').addEventListener('click', function () {
                        if (formularioActual) {
                            window.location.href = direccion(formularioActual, false);
                        }
                    });
                    ventana.addEventListener('hidden.bs.modal', function () {
                        marco.src = 'about:blank';
                    });
                }

                ventana.querySelector('.vista-previa-cargando').style.display = 'flex';
                ventana.querySelector('iframe').src = direccion(formularioActual, true);
                bootstrap.Modal.getOrCreateInstance(ventana).show();
            });
        });
    });
})();
