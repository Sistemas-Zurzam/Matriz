<?php

use App\Registros\Presentacion;

return [
    'required' => ':attribute es obligatorio.',
    'string' => ':attribute debe ser texto.',
    'numeric' => ':attribute debe ser un número.',
    'integer' => ':attribute debe ser un número entero.',
    'boolean' => ':attribute debe ser sí o no.',
    'date' => ':attribute no es una fecha válida (use DD/MM/AAAA).',
    'email' => ':attribute no es un correo válido.',
    'confirmed' => 'La confirmación de :attribute no coincide.',
    'exists' => ':attribute no está registrada.',
    'unique' => ':attribute ya existe en el sistema.',
    'in' => ':attribute tiene un valor no permitido.',
    'digits' => ':attribute debe tener :digits dígitos.',
    'regex' => ':attribute tiene un formato inválido (use AAAA-MM).',
    'different' => ':attribute no puede ser igual a la otra empresa.',
    'min' => [
        'numeric' => ':attribute no puede ser menor que :min.',
        'string' => ':attribute debe tener al menos :min caracteres.',
        'file' => ':attribute debe pesar al menos :min KB.',
        'array' => ':attribute debe tener al menos :min elementos.',
    ],
    'max' => [
        'numeric' => ':attribute no puede ser mayor que :max.',
        'string' => ':attribute no puede superar los :max caracteres.',
        'file' => ':attribute no puede pesar más de :max KB.',
        'array' => ':attribute no puede tener más de :max elementos.',
    ],
    'between' => [
        'numeric' => ':attribute debe estar entre :min y :max.',
        'string' => ':attribute debe tener entre :min y :max caracteres.',
        'file' => ':attribute debe pesar entre :min y :max KB.',
        'array' => ':attribute debe tener entre :min y :max elementos.',
    ],
    'file' => ':attribute debe ser un archivo.',
    'mimes' => ':attribute debe ser un archivo de tipo :values.',
    'uploaded' => 'No se pudo subir :attribute.',
    'attributes' => Presentacion::etiquetas() + ['archivo' => 'El archivo', 'email' => 'El correo', 'password' => 'La contraseña', 'name' => 'El nombre', 'role' => 'El perfil'],
];
