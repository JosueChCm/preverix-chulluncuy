<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Estado de las celdas, vacíos y frase de cierre del auditor (E28). Datos
 * escritos a mano, sin base de datos ni IA.
 */
final class AuditorTest extends TestCase
{
    private const CELDA = ['aplica' => 1, 'n_cargos' => 1];

    private static function afirmacion(string $evidencia, string $vigencia, int $historico = 0): array
    {
        return ['estado_evidencia' => $evidencia, 'estado_vigencia' => $vigencia, 'es_historico' => $historico];
    }

    /** Fila de celdas_matriz como la lee auditor_leer_celdas(). */
    private static function celda(int $id, string $familia, string $nivel, int $aplica = 1): array
    {
        return ['id' => $id, 'familia' => $familia, 'nivel' => $nivel, 'aplica' => $aplica,
                'prioridad' => 'alta', 'es_critica' => 0, 'consulta_es' => null, 'consulta_en' => null];
    }

    private static function cargo(int $id, string $familia, string $nivel): array
    {
        return ['id' => $id, 'codigo' => sprintf('DEMO-C%02d', $id), 'titulo_original' => "Cargo $id (simulado)",
                'familia' => $familia, 'nivel' => $nivel, 'es_simulado' => 1];
    }

    public function test_celda_sin_evidencia_es_vacio(): void
    {
        $sin_cargos = auditor_estado_celda(['aplica' => 1, 'n_cargos' => 0], []);
        $this->assertSame(['estado' => AUDITOR_SIN_EVIDENCIA, 'motivo' => 'sin_cargos_registrados'], $sin_cargos);

        // Una afirmación histórica no cuenta: la celda sigue sin evidencia.
        $solo_historica = auditor_estado_celda(self::CELDA,
            [self::afirmacion('confirmado_por_el_cliente', 'historico', 1)]);
        $this->assertSame(['estado' => AUDITOR_SIN_EVIDENCIA, 'motivo' => 'sin_afirmaciones_registradas'], $solo_historica);
        $this->assertTrue(auditor_es_vacio($solo_historica['estado']));
    }

    public function test_celda_solo_sugerida_es_vacio_aunque_el_usuario_la_valide(): void
    {
        $estado = auditor_estado_celda(self::CELDA, [
            self::afirmacion('sugerido_por_preverix', 'vigencia_pendiente'),
            self::afirmacion('validado_por_el_usuario', 'vigente_con_evidencia'),
            self::afirmacion('pendiente_o_en_conflicto', 'vigencia_pendiente'),
        ]);
        $this->assertSame(['estado' => AUDITOR_SOLO_SUGERIDA, 'motivo' => 'sin_evidencia_publica'], $estado);
        $this->assertTrue(auditor_es_vacio($estado['estado']));
    }

    public function test_celda_con_evidencia_del_cliente_no_es_vacio(): void
    {
        $estado = auditor_estado_celda(self::CELDA, [
            self::afirmacion('sugerido_por_preverix', 'vigencia_pendiente'),
            self::afirmacion('confirmado_por_el_cliente', 'vigente_con_evidencia'),
        ]);
        $this->assertSame(['estado' => AUDITOR_CON_EVIDENCIA, 'motivo' => 'confirmada_o_corroborada_vigente'], $estado);
        $this->assertFalse(auditor_es_vacio($estado['estado']));

        // Confirmada pero sin fecha del dato: evidencia parcial, sigue siendo vacío.
        $sin_fecha = auditor_estado_celda(self::CELDA, [self::afirmacion('confirmado_por_el_cliente', 'vigencia_pendiente')]);
        $this->assertSame(AUDITOR_PARCIAL, $sin_fecha['estado']);
        $this->assertTrue(auditor_es_vacio($sin_fecha['estado']));
    }

    public function test_celda_no_aplica_no_es_vacio(): void
    {
        $estado = auditor_estado_celda(['aplica' => 0, 'n_cargos' => 0], []);
        $this->assertSame(['estado' => AUDITOR_NO_APLICA, 'motivo' => 'celda_marcada_no_aplica'], $estado);
        $this->assertFalse(auditor_es_vacio($estado['estado']));
    }

    public function test_matriz_con_todas_las_celdas_cubiertas_muestra_la_frase_de_cierre_literal(): void
    {
        $celdas = [
            self::celda(1, 'compras_de_bienes', 'gerencia'),
            self::celda(2, 'compras_de_bienes', 'profesional'),
            self::celda(3, 'materiales_y_almacenes', 'gerencia', 0),
        ];
        $cargos = [self::cargo(1, 'compras_de_bienes', 'gerencia'), self::cargo(2, 'compras_de_bienes', 'profesional')];
        $confirmada = self::afirmacion('confirmado_por_el_cliente', 'vigente_con_evidencia') + ['fuente_simulada' => 1];
        $informe = auditor_armar_informe($celdas, $cargos, [1 => [$confirmada], 2 => [$confirmada]], false);

        $this->assertSame(0, $informe['celdas_con_vacios']);
        foreach ($informe['celdas'] as $c) {
            $this->assertFalse(auditor_es_vacio($c['estado']));
        }
        $this->assertSame(AUDITOR_FRASE_CIERRE, $informe['resumen']);
        $this->assertSame(AUDITOR_FRASE_CIERRE, auditor_resumen(0));

        // Con un solo vacío ya no aparece la frase.
        $informe = auditor_armar_informe($celdas, $cargos, [1 => [$confirmada]], false);
        $this->assertSame(1, $informe['celdas_con_vacios']);
        $this->assertStringNotContainsString(AUDITOR_FRASE_CIERRE, $informe['resumen']);
    }

    public function test_frase_de_cierre_nunca_contiene_cobertura_total(): void
    {
        $this->assertStringNotContainsString('cobertura total', mb_strtolower(AUDITOR_FRASE_CIERRE, 'UTF-8'));
        $this->assertTrue(auditor_texto_permitido(AUDITOR_FRASE_CIERRE));
        foreach ([0, 1, 5] as $vacios) {
            $this->assertStringNotContainsString('cobertura total', mb_strtolower(auditor_resumen($vacios), 'UTF-8'));
        }
        $this->assertFalse(auditor_texto_permitido('Se logró Cobertura Total del mapa'));
    }
}
