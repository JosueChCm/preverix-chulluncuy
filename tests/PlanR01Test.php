<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Validación del plan R01 (E28). Las pruebas siguen el mismo camino que
 * validar_plan_r01(): decodifican el JSON con plan_decodificar() y aplican las
 * reglas A a J con validar_plan_r01_con_datos() (E27). Las afirmaciones y los
 * cargos que la envoltura leería de la base están escritos a mano aquí.
 */
final class PlanR01Test extends TestCase
{
    /** AF-4 confirmada y vigente; AF-11 solo sugerida. Ambas de fuente simulada. */
    private const AFIRMACIONES = [
        4  => ['id' => 4,  'estado_evidencia' => 'confirmado_por_el_cliente', 'estado_vigencia' => 'vigente_con_evidencia',
               'es_historico' => 0, 'fuente_simulada' => 1],
        11 => ['id' => 11, 'estado_evidencia' => 'sugerido_por_preverix', 'estado_vigencia' => 'vigencia_pendiente',
               'es_historico' => 0, 'fuente_simulada' => 1],
    ];
    private const CARGOS = ['DEMO-C01' => ['id' => 1, 'codigo' => 'DEMO-C01', 'es_simulado' => 1]];

    private static function paso(int $n, string $accion, array $cambios = []): array
    {
        return array_merge([
            'paso' => $n, 'accion' => $accion, 'cargo_o_canal' => 'DEMO-C01', 'pertinencia' => 'alta',
            'confianza' => 'alta', 'afirmaciones_citadas' => ['AF-4'], 'es_verificacion' => false, 'simulado' => true,
        ], $cambios);
    }

    /** Plan válido de cinco pasos, en el orden de los hitos de R01. */
    private static function plan_valido(): array
    {
        return [
            'plan_r01' => [
                self::paso(1, 'Registro en el canal: inscribir a la empresa en el portal de proveedores',
                    ['cargo_o_canal' => 'canal oficial de proveedores']),
                self::paso(2, 'Categoría: solicitar el alta en la categoría de tuberías de FRP'),
                self::paso(3, 'Interlocutor: identificar al interlocutor de compras de bienes'),
                self::paso(4, 'Presentación: enviar la presentación técnica por el canal oficial'),
                self::paso(5, 'Evaluación: entregar la documentación para la homologación'),
            ],
            'vacios_que_limitan_el_plan' => [],
            'advertencia' => PLAN_ADVERTENCIA,
        ];
    }

    /** Valida un plan escrito como JSON, igual que validar_plan_r01(), con los datos fijos. */
    private static function validar(array $plan): array
    {
        [$decodificado, $error] = plan_decodificar(json_encode($plan, JSON_UNESCAPED_UNICODE));
        return validar_plan_r01_con_datos($decodificado, $error, self::AFIRMACIONES, self::CARGOS);
    }

    /** Reglas que bloquean, sin repetir. */
    private static function bloqueos(array $errores): array
    {
        return array_values(array_unique(array_column(array_filter($errores, fn ($e) => $e['bloquea']), 'regla')));
    }

    public function test_plan_valido_es_aceptado(): void
    {
        $errores = self::validar(self::plan_valido());
        $this->assertSame([], self::bloqueos($errores));
        $this->assertTrue(plan_es_aceptable($errores));
    }

    public function test_plan_con_un_paso_sin_cita_es_rechazado(): void
    {
        $plan = self::plan_valido();
        $plan['plan_r01'][2]['afirmaciones_citadas'] = [];
        $plan['plan_r01'][2]['confianza'] = 'baja';

        $errores = self::validar($plan);
        $this->assertContains('D', self::bloqueos($errores));
        $this->assertFalse(plan_es_aceptable($errores));
    }

    public function test_plan_que_usa_la_pertinencia_para_subir_la_confianza_es_rechazado(): void
    {
        // El paso es muy pertinente, pero solo cita evidencia sugerida: la confianza no puede ser alta.
        $plan = self::plan_valido();
        $plan['plan_r01'][2] = self::paso(3, 'Interlocutor: identificar al ingeniero de confiabilidad',
            ['pertinencia' => 'alta', 'confianza' => 'alta', 'afirmaciones_citadas' => ['AF-11']]);

        $errores = self::validar($plan);
        $this->assertContains('E', self::bloqueos($errores));
        $this->assertFalse(plan_es_aceptable($errores));
    }

    public function test_plan_que_promete_una_cotizacion_es_rechazado(): void
    {
        $plan = self::plan_valido();
        $plan['plan_r01'][4]['accion'] = 'Evaluación: con la homologación garantizamos una solicitud de cotización';

        $errores = self::validar($plan);
        $this->assertContains('I', self::bloqueos($errores));
        $this->assertFalse(plan_es_aceptable($errores));
    }

    public function test_plan_sin_la_advertencia_exacta_es_rechazado(): void
    {
        $plan = self::plan_valido();
        $plan['advertencia'] = 'El plan no asegura una cotización.';

        $errores = self::validar($plan);
        $this->assertContains('I', self::bloqueos($errores));
        $this->assertFalse(plan_es_aceptable($errores));
    }

    public function test_plan_con_un_correo_es_rechazado(): void
    {
        $plan = self::plan_valido();
        $plan['plan_r01'][3]['accion'] = 'Presentación: escribir a compras.demo@ejemplo.invalid';

        $errores = self::validar($plan);
        $this->assertContains('G', self::bloqueos($errores));
        $this->assertFalse(plan_es_aceptable($errores));
    }
}
