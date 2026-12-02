(function () {
    function soloLetras(campo) {
        campo.addEventListener('input', function () {
            const limpio = campo.value
                .replace(/[^\p{L} '\-]/gu, '')
                .replace(/\s{2,}/g, ' ');
            if (limpio !== campo.value) {
                const posicion = campo.selectionStart - (campo.value.length - limpio.length);
                campo.value = limpio;
                campo.setSelectionRange(posicion, posicion);
            }
        });
    }

    function soloCelular(campo) {
        campo.addEventListener('input', function () {
            const limpio = campo.value.replace(/\D/g, '').slice(0, 8);
            if (limpio !== campo.value) {
                campo.value = limpio;
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-solo-letras]').forEach(soloLetras);
        document.querySelectorAll('[data-celular]').forEach(soloCelular);
    });
})();
