<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Enmienda E43. validar_fuente_nueva(), sin base de datos. Los datos de
 * prueba usan el caso del examen EXF-0041.
 */
final class FuenteTest extends TestCase
{
    private const HOY = '2026-12-10';

    private static function valida(array $cambios = []): array
    {
        return array_merge([
            'codigo'        => 'DEMO-F-EXF-0041',
            'es_simulado'   => '1',
            'tipo'          => 'tercero',
            'autor'         => 'Portal de empleo DEMO',
            'url'           => 'https://empleos.demo/las-bambas/exf-0041',
            'dominio'       => 'empleos.demo',
            'seccion'       => '',
            'fecha_dato'    => '',
            'consultado_en' => self::HOY,
        ], $cambios);
    }

    public function test_acepta_la_fuente_del_examen_y_normaliza_opcionales_vacios(): void
    {
        $r = validar_fuente_nueva(self::valida(), self::HOY);
        $this->assertSame([], $r['errores']);
        $this->assertSame(1, $r['valores']['es_simulado']);
        $this->assertNull($r['valores']['fecha_dato']);
        $this->assertNull($r['valores']['seccion']);
    }

    public function test_rechaza_simulada_sin_prefijo_demo(): void
    {
        $r = validar_fuente_nueva(self::valida(['codigo' => 'F-EXF-0041']), self::HOY);
        $this->assertArrayHasKey('codigo', $r['errores']);
        $r = validar_fuente_nueva(self::valida(['codigo' => 'demo-F-EXF-0041']), self::HOY);
        $this->assertArrayHasKey('codigo', $r['errores'], 'El prefijo DEMO- distingue mayúsculas, como chk_fuentes_codigo_demo');
    }

    public function test_rechaza_tercero_sin_url_o_sin_dominio(): void
    {
        $this->assertArrayHasKey('url', validar_fuente_nueva(self::valida(['url' => '']), self::HOY)['errores']);
        $this->assertArrayHasKey('dominio', validar_fuente_nueva(self::valida(['dominio' => '']), self::HOY)['errores']);
    }

    public function test_acepta_declaracion_profesional_sin_url_ni_dominio(): void
    {
        $r = validar_fuente_nueva(self::valida(['tipo' => 'declaracion_profesional', 'url' => '', 'dominio' => '']), self::HOY);
        $this->assertSame([], $r['errores']);
        $this->assertNull($r['valores']['url']);
        $this->assertNull($r['valores']['dominio']);
    }

    public function test_rechaza_dominio_distinto_del_host_de_la_url(): void
    {
        $r = validar_fuente_nueva(self::valida(['dominio' => 'otro.demo']), self::HOY);
        $this->assertArrayHasKey('dominio', $r['errores']);
        $r = validar_fuente_nueva(self::valida(['url' => 'https://www.empleos.demo/x']), self::HOY);
        $this->assertSame([], $r['errores'], 'Un subdominio del dominio indicado es válido');
    }

    public function test_rechaza_url_sin_http(): void
    {
        $r = validar_fuente_nueva(self::valida(['url' => 'ftp://empleos.demo/x']), self::HOY);
        $this->assertArrayHasKey('url', $r['errores']);
    }

    public function test_rechaza_consultado_en_vacio_invalido_o_futuro(): void
    {
        foreach (['', '2026-02-30', '10/12/2026', '2026-12-11', '1899-12-31'] as $fecha) {
            $r = validar_fuente_nueva(self::valida(['consultado_en' => $fecha]), self::HOY);
            $this->assertArrayHasKey('consultado_en', $r['errores'], "consultado_en = '$fecha'");
        }
    }

    public function test_rechaza_fecha_dato_posterior_a_la_consulta(): void
    {
        $r = validar_fuente_nueva(self::valida(['fecha_dato' => '2026-12-10', 'consultado_en' => '2026-12-09']), self::HOY);
        $this->assertArrayHasKey('fecha_dato', $r['errores']);
        $r = validar_fuente_nueva(self::valida(['fecha_dato' => '2024-01-31']), self::HOY);
        $this->assertSame([], $r['errores']);
    }

    public function test_rechaza_tipo_desconocido_y_autor_vacio(): void
    {
        $r = validar_fuente_nueva(self::valida(['tipo' => 'blog', 'autor' => '   ']), self::HOY);
        $this->assertArrayHasKey('tipo', $r['errores']);
        $this->assertArrayHasKey('autor', $r['errores']);
    }
}
