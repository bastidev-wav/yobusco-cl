<?php

declare(strict_types=1);

// Mensajes de validación en español (Chile).
return [
    // Mensajes del núcleo
    'noRuleSets'      => 'No se especificaron conjuntos de reglas en la configuración de validación.',
    'ruleNotFound'    => '«{0}» no es una regla válida.',
    'groupNotFound'   => '«{0}» no es un grupo de reglas de validación.',
    'groupNotArray'   => 'El grupo de reglas «{0}» debe ser un arreglo.',
    'invalidTemplate' => '«{0}» no es una plantilla de validación válida.',

    // Mensajes de reglas
    'alpha'                 => 'El campo {field} solo puede contener letras.',
    'alpha_dash'            => 'El campo {field} solo puede contener letras, números, guion y guion bajo.',
    'alpha_numeric'         => 'El campo {field} solo puede contener letras y números.',
    'alpha_numeric_punct'   => 'El campo {field} solo puede contener letras, números, espacios y los signos ~ ! # $ % & * - _ + = | : .',
    'alpha_numeric_space'   => 'El campo {field} solo puede contener letras, números y espacios.',
    'alpha_space'           => 'El campo {field} solo puede contener letras y espacios.',
    'decimal'               => 'El campo {field} debe ser un número decimal.',
    'differs'               => 'El campo {field} debe ser distinto de {param}.',
    'equals'                => 'El campo {field} debe ser exactamente: {param}.',
    'exact_length'          => 'El campo {field} debe tener exactamente {param} caracteres.',
    'field_exists'          => 'El campo {field} debe existir.',
    'greater_than'          => 'El campo {field} debe ser un número mayor que {param}.',
    'greater_than_equal_to' => 'El campo {field} debe ser un número mayor o igual a {param}.',
    'hex'                   => 'El campo {field} solo puede contener caracteres hexadecimales.',
    'in_list'               => 'El campo {field} debe ser uno de: {param}.',
    'integer'               => 'El campo {field} debe ser un número entero.',
    'is_natural'            => 'El campo {field} solo puede contener dígitos.',
    'is_natural_no_zero'    => 'El campo {field} solo puede contener dígitos y debe ser mayor que cero.',
    'is_not_unique'         => 'El valor del campo {field} no existe en nuestros registros.',
    'is_unique'             => 'Ese valor de {field} ya está en uso.',
    'less_than'             => 'El campo {field} debe ser un número menor que {param}.',
    'less_than_equal_to'    => 'El campo {field} debe ser un número menor o igual a {param}.',
    'matches'               => 'El campo {field} no coincide con {param}.',
    'max_length'            => 'El campo {field} no puede superar los {param} caracteres.',
    'min_length'            => 'El campo {field} debe tener al menos {param} caracteres.',
    'not_equals'            => 'El campo {field} no puede ser: {param}.',
    'not_in_list'           => 'El campo {field} no puede ser uno de: {param}.',
    'numeric'               => 'El campo {field} solo puede contener números.',
    'regex_match'           => 'El campo {field} no tiene un formato válido.',
    'required'              => 'El campo {field} es obligatorio.',
    'required_with'         => 'El campo {field} es obligatorio cuando se indica {param}.',
    'required_without'      => 'El campo {field} es obligatorio cuando no se indica {param}.',
    'string'                => 'El campo {field} debe ser un texto válido.',
    'timezone'              => 'El campo {field} debe ser una zona horaria válida.',
    'valid_base64'          => 'El campo {field} debe ser una cadena base64 válida.',
    'valid_email'           => 'Ingresa un correo electrónico válido en {field}.',
    'valid_emails'          => 'El campo {field} debe contener correos electrónicos válidos.',
    'valid_ip'              => 'El campo {field} debe contener una IP válida.',
    'valid_url'             => 'El campo {field} debe contener una URL válida.',
    'valid_url_strict'      => 'El campo {field} debe contener una URL válida.',
    'valid_date'            => 'El campo {field} debe contener una fecha válida.',
    'valid_json'            => 'El campo {field} debe contener un JSON válido.',

    // Tarjetas
    'valid_cc_number' => '{field} no parece un número de tarjeta válido.',

    // Archivos
    'uploaded' => '{field} no es un archivo subido válido.',
    'max_size' => '{field} es un archivo demasiado grande.',
    'is_image' => '{field} no es una imagen válida.',
    'mime_in'  => '{field} no tiene un tipo de archivo válido.',
    'ext_in'   => '{field} no tiene una extensión de archivo válida.',
    'max_dims' => '{field} no es una imagen o sus dimensiones son demasiado grandes.',
    'min_dims' => '{field} no es una imagen o sus dimensiones son demasiado pequeñas.',

    // Reglas propias de YoBusco
    'valid_rut'       => 'El RUT ingresado no es válido.',
    'valid_cl_phone'  => 'Ingresa un teléfono chileno válido (ej. +56 9 1234 5678).',
    'strong_password' => 'La contraseña no cumple los requisitos de seguridad.',
];
