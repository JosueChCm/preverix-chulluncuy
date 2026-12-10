<?php
declare(strict_types=1);
require_once __DIR__ . '/escape.php';

/*
 * Iconos propios en SVG en línea (rediseno-interfaz-preverix.md §7).
 * 20 px, trazo de 1.75 px, esquinas redondeadas y color heredado del texto
 * (stroke="currentColor"). Sin emojis, sin imágenes ni librerías externas.
 */

/** Devuelve el SVG del icono indicado, o cadena vacía si no existe. */
function icono(string $nombre, string $clase = 'icono'): string
{
    static $trazos = [
        // Cuadrícula de cuatro paneles
        'inicio' => '<rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/>'
                  . '<rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/>',
        // Carpeta con una hoja asomando
        'expediente' => '<path d="M7 8V4.5A1.5 1.5 0 0 1 8.5 3H15l3 3v2"/>'
                      . '<path d="M3 9.5A1.5 1.5 0 0 1 4.5 8h4.2l1.8 2h9A1.5 1.5 0 0 1 21 11.5v7a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 18.5z"/>',
        // Organigrama de tres nodos conectados
        'directorio' => '<rect x="9" y="3" width="6" height="5" rx="1.2"/><rect x="3" y="16" width="6" height="5" rx="1.2"/>'
                      . '<rect x="15" y="16" width="6" height="5" rx="1.2"/><path d="M12 8v4M6 16v-2a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v2"/>',
        // Credencial con una franja superior
        'cargos' => '<rect x="4" y="3.5" width="16" height="17" rx="2"/><path d="M4 8h16"/>'
                  . '<circle cx="12" cy="12.5" r="2"/><path d="M8.5 17.5a3.5 3.5 0 0 1 7 0"/>',
        // Silueta de busto: círculo y arco
        'personas' => '<circle cx="12" cy="8" r="4"/><path d="M4.5 20.5a7.5 7.5 0 0 1 15 0"/>',
        // Escudo con marca de verificación
        'evidencias' => '<path d="M12 3l7.5 3v5.5c0 4.5-3.2 8.2-7.5 9.5-4.3-1.3-7.5-5-7.5-9.5V6z"/><path d="M8.5 12.2l2.4 2.4 4.6-4.8"/>',
        // Hoja con un signo más en la esquina
        'registrar' => '<path d="M13 3H7.5A1.5 1.5 0 0 0 6 4.5v15A1.5 1.5 0 0 0 7.5 21H12"/><path d="M13 3l5 5v3"/>'
                     . '<path d="M13 3v5h5"/><path d="M18 15v6M15 18h6"/>',
        // Reloj con flecha circular hacia atrás
        'historial' => '<path d="M3.5 12a8.5 8.5 0 1 0 2.5-6"/><path d="M3 4v4h4"/><path d="M12 7.5V12l3 2"/>',
        // Dos eslabones de cadena
        'fuentes' => '<path d="M10 13.5a4 4 0 0 0 5.7.3l3-3a4 4 0 0 0-5.7-5.6l-1.2 1.2"/>'
                   . '<path d="M14 10.5a4 4 0 0 0-5.7-.3l-3 3a4 4 0 0 0 5.7 5.6l1.2-1.2"/>',
        // Hoja con renglones (Ver ficha)
        'ficha' => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M8.5 8h7M8.5 12h7M8.5 16h4"/>',
        // Lápiz (Editar)
        'editar' => '<path d="M4 20h4L19 9a2.8 2.8 0 0 0-4-4L4 16z"/><path d="M13.5 6.5l4 4"/>',
        // Tres líneas
        'menu' => '<path d="M4 6.5h16M4 12h16M4 17.5h16"/>',
        // Flecha hacia abajo
        'chevron' => '<path d="M6.5 9.5L12 15l5.5-5.5"/>',
        // Triángulo con signo de exclamación
        'advertencia' => '<path d="M10.3 4.2L2.8 17.5A2 2 0 0 0 4.5 20.5h15a2 2 0 0 0 1.7-3L13.7 4.2a2 2 0 0 0-3.4 0z"/>'
                       . '<path d="M12 9.5v4.5"/><circle cx="12" cy="17" r=".6" fill="currentColor"/>',
        // Matriz de tres por tres con una celda marcada, para el mapa y la auditoría
        'mapa' => '<rect x="3.5" y="3.5" width="17" height="17" rx="2"/><path d="M9.2 3.5v17M14.8 3.5v17M3.5 9.2h17M3.5 14.8h17"/>',
        // Lupa, para la auditoría de vacíos
        'auditoria' => '<circle cx="10.5" cy="10.5" r="6"/><path d="M15 15l5.5 5.5"/>',
        // Bandera, para el plan R01
        'plan' => '<path d="M5 21V4"/><path d="M5 4h11l-2 4 2 4H5"/>',
        'reporte' => '<path d="M7 3.5h7l4 4v13H7z"/><path d="M14 3.5v4h4M10 12h5M10 15.5h5"/>',
        // Cerrar (para el panel móvil)
        'cerrar' => '<path d="M6 6l12 12M18 6L6 18"/>',
    ];
    if (!isset($trazos[$nombre])) {
        return '';
    }
    return '<svg class="' . e($clase) . '" width="20" height="20" viewBox="0 0 24 24"'
        . ' fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"'
        . ' aria-hidden="true" focusable="false">' . $trazos[$nombre] . '</svg>';
}
