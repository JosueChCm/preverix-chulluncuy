<?php
declare(strict_types=1);

/*
 * VR-9 Contacto personal (enmienda E38). Regla de datos e INV-8: PREVERIX no
 * guarda correos ni teléfonos de personas. Se descarta toda afirmación cuyo
 * valor o cita literal contenga un correo electrónico o un número de celular
 * peruano: 9 dígitos que empiezan en 9, juntos o con espacios o guiones, o con
 * la máscara 9XX XXX XXX. El descarte se registra con VR-8, regla VR-9 y
 * motivo contacto_personal. Función pura: no lee ni escribe la base.
 */

/** Correo electrónico: usuario, arroba, dominio y extensión de dos letras o más. */
const VR9_PATRON_CORREO = '/[\p{L}\p{N}._%+\-]+@[\p{L}\p{N}\-]+(?:\.[\p{L}\p{N}\-]+)*\.\p{L}{2,}/u';

/**
 * Celular peruano: un 9 seguido de 8 dígitos o de la letra X de una máscara,
 * con un espacio o un guion opcional entre ellos. No puede estar pegado a otra
 * letra o cifra, para no marcar un RUC, un código ni parte de un número mayor.
 */
const VR9_PATRON_CELULAR = '/(?<![\p{L}\p{N}])9(?:[ \-]?[0-9Xx]){8}(?![\p{L}\p{N}])/u';

/**
 * Regla pura de VR-9: devuelve el descarte si el valor o la cita literal de la
 * propuesta contienen un correo o un celular peruano; null si no hay contacto.
 *
 * @param array $p Propuesta del extractor, con valor y texto_literal.
 * @return array{regla: string, motivo: string}|null
 */
function verificar_vr9_contacto_personal(array $p): ?array
{
    foreach (['valor', 'texto_literal'] as $campo) {
        $texto = (string) ($p[$campo] ?? '');
        if ($texto !== '' && vr9_tiene_contacto($texto)) {
            return ['regla' => 'VR-9', 'motivo' => 'contacto_personal'];
        }
    }
    return null;
}

/** true si el texto contiene un correo electrónico o un celular peruano. */
function vr9_tiene_contacto(string $texto): bool
{
    return preg_match(VR9_PATRON_CORREO, $texto) === 1
        || preg_match(VR9_PATRON_CELULAR, $texto) === 1;
}
