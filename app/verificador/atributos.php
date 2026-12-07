<?php
declare(strict_types=1);

/*
 * Enmienda E7: lista cerrada de atributos solo en PHP. Traduce el atributo del
 * extractor al nombre que usan el seed y las pantallas, según el sujeto.
 * 'area' es un sujeto organizacion que no es la organización del expediente.
 * Una combinación que no figura aquí se descarta (VR-1, esquema_invalido).
 */
const MAPA_ATRIBUTOS = [
    'cargo' => [
        'titulo'  => 'titulo_original',
        'familia' => 'familia',
        'nivel'   => 'nivel',
        'sede'    => 'sede',
        'funcion' => 'funcion',
    ],
    'persona' => [
        'titulo'      => 'titulo_declarado',
        'vinculo'     => 'ocupa_cargo',          // o responsable_de_area si el valor no es un cargo
        'experiencia' => 'experiencia',
    ],
    'organizacion' => [
        'canal' => 'canal_registro_proveedores',
    ],
    'area' => [
        'sede'    => 'area',                     // sobre la entidad sede
        'funcion' => 'funcion_de_area',          // sobre la organización
    ],
];

/** Atributos que el verificador deriva al guardar (enmienda E10). */
const ATRIBUTO_TITULO_IDIOMA      = 'titulo_declarado_idioma';
const ATRIBUTO_TITULO_TRADUCCION  = 'titulo_declarado_traduccion';
const ATRIBUTO_RESPONSABLE_AREA   = 'responsable_de_area';
const ATRIBUTO_VINCULO_SUGERIDO   = 'vinculo_sugerido';
const ATRIBUTO_CARGO_SUGERIDO     = 'cargo_sugerido';
const ATRIBUTO_AREA               = 'area';

/**
 * Palabra de la sede en el texto → valor del ENUM sedes.nombre (enmienda E10).
 * Se busca como palabra completa, sin distinguir mayúsculas.
 */
const MAPA_SEDES = [
    'mina' => 'operaciones',
    'lima' => 'corporativo',
];

/** Referencias explícitas a la organización del expediente, además de sus nombres. */
const REFERENCIAS_ORGANIZACION = ['la compañía', 'la empresa'];
