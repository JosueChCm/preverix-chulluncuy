<?php
/*
 * PREVERIX PMV - Configuración de ejemplo (enmienda E34).
 *
 * Copia este archivo como config.php y reemplaza los marcadores. La aplicación
 * busca config.php en este orden y usa el primero que exista:
 *   1. La ruta de la variable del servidor PREVERIX_CONFIG.
 *   2. preverix-config/config.php en la carpeta que contiene al proyecto,
 *      fuera del repositorio y, en un hosting, fuera de public_html. Es la opción recomendada.
 *   3. config/config.php dentro del proyecto. git lo ignora y config/.htaccess lo protege.
 * Si no hay ninguno, usa el archivo .env de la raíz, como en E32.
 *
 * Nunca subas config.php al repositorio ni escribas aquí valores reales.
 */

return [
    // Base de datos de la aplicación. Sin usuario por defecto: no uses root.
    'DB_HOST'    => 'CAMBIA_ESTE_HOST',
    'DB_PORT'    => '',
    'DB_NAME'    => 'CAMBIA_ESTE_NOMBRE_DE_BASE',
    'DB_USER'    => 'CAMBIA_ESTE_USUARIO',
    'DB_PASS'    => 'CAMBIA_ESTA_CLAVE',

    // Cuenta de solo lectura preverix_ro, de database/mcp_usuario.sql. En un
    // hosting que solo permite un usuario, crea uno aparte con solo SELECT.
    'DB_RO_USER' => 'CAMBIA_ESTE_USUARIO_DE_LECTURA',
    'DB_RO_PASS' => 'CAMBIA_ESTA_CLAVE',

    // Gemini, para la pantalla Extraer afirmaciones.
    'GEMINI_API_KEY'         => 'CAMBIA_ESTA_CLAVE',
    'GEMINI_MODEL'           => 'CAMBIA_ESTE_MODELO',
    'GEMINI_LIMITE_LLAMADAS' => '20',

    // Endpoints para n8n: token de 32 caracteres o más.
    'N8N_TOKEN'             => 'CAMBIA_ESTE_TOKEN',
    'AUDITORIA_EXIGE_TOKEN' => '1',

    // Carpeta del registro de errores, fuera de la carpeta pública. Vacío: carpeta temporal del sistema.
    'PREVERIX_LOG_DIR' => '',
];
