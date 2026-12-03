<?php
declare(strict_types=1);

const PATRON_NOMBRE_PERSONA = "/^\p{L}+(?:[ '\-]\p{L}+)*$/u";
const PATRON_CELULAR_BOLIVIA = '/^[67]\d{7}$/';

function normalizarNombrePersona(string $texto): string
{
    $texto = preg_replace('/\s+/u', ' ', trim($texto)) ?? '';
    return mb_convert_case(mb_strtolower($texto, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
}

function validarDatosPersona(array $datos, array $departamentos): array
{
    $persona = [
        'nombres'          => normalizarNombrePersona((string)($datos['nombres'] ?? '')),
        'apellido_paterno' => normalizarNombrePersona((string)($datos['apellido_paterno'] ?? '')),
        'apellido_materno' => normalizarNombrePersona((string)($datos['apellido_materno'] ?? '')),
        'celular'          => preg_replace('/\D/', '', (string)($datos['celular'] ?? '')) ?? '',
        'id_departamento'  => (int)($datos['id_departamento'] ?? 0),
        'direccion'        => preg_replace('/\s+/u', ' ', trim((string)($datos['direccion'] ?? ''))) ?? '',
        'correo'           => mb_strtolower(trim((string)($datos['correo'] ?? '')), 'UTF-8'),
    ];

    $campos = [
        'nombres'          => ['Nombre(s)', 80],
        'apellido_paterno' => ['Apellido paterno', 60],
        'apellido_materno' => ['Apellido materno', 60],
    ];
    foreach ($campos as $clave => [$etiqueta, $maximo]) {
        $valor = $persona[$clave];
        if ($valor === '') {
            return [$etiqueta . ' es obligatorio.', $persona];
        }
        if (mb_strlen($valor, 'UTF-8') < 2 || mb_strlen($valor, 'UTF-8') > $maximo) {
            return [$etiqueta . " debe tener entre 2 y $maximo letras.", $persona];
        }
        if (!preg_match(PATRON_NOMBRE_PERSONA, $valor)) {
            return [$etiqueta . ' solo puede tener letras (sin números ni símbolos).', $persona];
        }
    }

    if (!in_array($persona['id_departamento'], $departamentos, true)) {
        return ['Selecciona el departamento donde vive.', $persona];
    }

    $largoDireccion = mb_strlen($persona['direccion'], 'UTF-8');
    if ($largoDireccion < 5 || $largoDireccion > 200) {
        return ['Escribe la dirección (zona, calle y número), entre 5 y 200 caracteres.', $persona];
    }

    if (!preg_match(PATRON_CELULAR_BOLIVIA, $persona['celular'])) {
        return ['El celular debe tener 8 dígitos y empezar con 6 o 7 (ej. 71234567).', $persona];
    }

    if ($persona['correo'] === '' || !filter_var($persona['correo'], FILTER_VALIDATE_EMAIL)) {
        return ['El correo electrónico no tiene un formato válido.', $persona];
    }

    return [null, $persona];
}
