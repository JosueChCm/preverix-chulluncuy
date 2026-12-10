<?php
declare(strict_types=1);

/*
 * Función única de escape para HTML (S2). Toda salida de texto a una vista
 * pasa por e(): htmlspecialchars con ENT_QUOTES, ENT_SUBSTITUTE y UTF-8.
 */

if (!function_exists('e')) {
    function e(?string $texto): string
    {
        return htmlspecialchars((string) $texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
