<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Enmienda E41, hallazgo de la auditoría forense EXF-0041. Prueba estática,
 * sin base de datos: los scripts versionados no conceden UPDATE ni DELETE a
 * preverix_app sobre las tablas de auditoría, y la migración los revoca en
 * los dos hosts. La prueba sobre la base real es tests/permisos_auditoria.php.
 */
final class PermisosAuditoriaTest extends TestCase
{
    private const TABLAS = ['registro_descartes', 'llamadas_ia', 'prompts_usados'];
    private const HOSTS  = ['localhost', '127.0.0.1'];

    private static function leer(string $ruta): string
    {
        $texto = file_get_contents(dirname(__DIR__) . '/' . $ruta);
        self::assertIsString($texto, "No se pudo leer $ruta");
        return $texto;
    }

    public function test_despliegue_concede_solo_select_e_insert_en_auditoria(): void
    {
        $sql = self::leer('database/despliegue_usuario.sql');
        foreach (self::TABLAS as $tabla) {
            foreach (self::HOSTS as $host) {
                $patron = '/^GRANT (.+) ON preverix\.' . $tabla . " TO 'preverix_app'@'" . preg_quote($host, '/') . "';$/m";
                $this->assertSame(1, preg_match_all($patron, $sql, $m), "Un solo GRANT de $tabla para $host");
                $this->assertSame('SELECT, INSERT', $m[1][0], "$tabla en $host");
            }
        }
    }

    public function test_despliegue_mantiene_el_marcador_y_no_concede_update_ni_delete_en_auditoria(): void
    {
        $sql = self::leer('database/despliegue_usuario.sql');
        $this->assertSame(2, substr_count($sql, "IDENTIFIED BY 'CAMBIA_ESTA_CLAVE'"));
        $tablas = implode('|', self::TABLAS);
        $this->assertSame(0, preg_match("/^GRANT[^;]*(UPDATE|DELETE|ALL)[^;]*ON preverix\.($tablas) /m", $sql));
    }

    public function test_migracion_e41_revoca_update_y_delete_en_los_dos_hosts(): void
    {
        $sql = self::leer('database/migraciones/e41_permisos_auditoria.sql');
        foreach (self::TABLAS as $tabla) {
            foreach (self::HOSTS as $host) {
                foreach (['UPDATE', 'DELETE'] as $privilegio) {
                    $llamada = "CALL preverix.e41_revocar('$host', '$tabla', ";
                    $this->assertMatchesRegularExpression(
                        '/' . preg_quote($llamada, '/') . "\s*'$privilegio'\);/", $sql, "$privilegio de $tabla en $host");
                }
            }
        }
        $this->assertStringNotContainsString('GRANT ', $sql, 'La migración solo revoca');
        $this->assertStringNotContainsString('IDENTIFIED', $sql, 'La migración no toca claves');
    }
}
