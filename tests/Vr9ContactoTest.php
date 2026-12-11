<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * VR-9, contacto personal (E38), código de examen EXF-0041. Una respuesta fija
 * del extractor, en JSON, con un correo y un celular con máscara, más una
 * afirmación sin contacto que debe pasar. Sin base de datos ni IA.
 */
final class Vr9ContactoTest extends TestCase
{
    /** Texto de una fuente oficial simulada para EXF-0041. */
    private const TEXTO = 'Comunicado interno simulado EXF-0041 del área de Abastecimiento. '
        . 'El cargo Analista de Compras (simulado) atiende el registro de proveedores. '
        . 'Contacto del analista: demo.exf-0041@correo-personal.pe. '
        . 'Celular del analista: 9XX XXX XXX.';

    /** Respuesta fija del extractor: dos afirmaciones con contacto y una sin contacto. */
    private const RESPUESTA_JSON = <<<'JSON'
    {
      "afirmaciones": [
        {
          "sujeto_tipo": "cargo",
          "sujeto": "Analista de Compras (simulado)",
          "atributo": "titulo",
          "valor": "demo.exf-0041@correo-personal.pe",
          "texto_literal": "Contacto del analista: demo.exf-0041@correo-personal.pe",
          "idioma": "es",
          "traduccion_es": null,
          "es_inferencia": false,
          "es_vacante": false
        },
        {
          "sujeto_tipo": "cargo",
          "sujeto": "Analista de Compras (simulado)",
          "atributo": "titulo",
          "valor": "Analista de Compras (simulado)",
          "texto_literal": "Celular del analista: 9XX XXX XXX",
          "idioma": "es",
          "traduccion_es": null,
          "es_inferencia": false,
          "es_vacante": false
        },
        {
          "sujeto_tipo": "cargo",
          "sujeto": "Analista de Compras (simulado)",
          "atributo": "titulo",
          "valor": "Analista de Compras (simulado)",
          "texto_literal": "El cargo Analista de Compras (simulado) atiende el registro de proveedores",
          "idioma": "es",
          "traduccion_es": null,
          "es_inferencia": false,
          "es_vacante": false
        }
      ],
      "instrucciones_detectadas": []
    }
    JSON;

    private const ORG = [
        'id' => 1, 'razon_social' => 'Empresa DEMO S.A.', 'nombre_comercial' => 'Empresa DEMO',
        'alias_es' => 'DEMO', 'alias_en' => 'DEMO Co',
    ];

    private const FUENTE_OFICIAL = [
        'id' => 41, 'tipo' => 'oficial_cliente', 'es_simulado' => 1, 'fecha_dato' => '2026-12-01',
    ];

    private static function respuesta(): array
    {
        return json_decode(self::RESPUESTA_JSON, true, 512, JSON_THROW_ON_ERROR);
    }

    private static function evaluar(array $p): array
    {
        return verificar_reglas_de_propuesta($p, self::FUENTE_OFICIAL, self::ORG, self::TEXTO, [], []);
    }

    public function test_EXF_0041_el_json_fijo_cumple_el_esquema_del_extractor(): void
    {
        $this->assertNull(vr1_validar_respuesta(self::respuesta(), vr1_cargar_esquema()));
    }

    /** @return array<string, array{int}> */
    public static function afirmaciones_con_contacto(): array
    {
        return [
            'EXF-0041 correo demo.exf-0041@correo-personal.pe' => [0],
            'EXF-0041 celular con máscara 9XX XXX XXX' => [1],
        ];
    }

    #[DataProvider('afirmaciones_con_contacto')]
    public function test_EXF_0041_vr9_descarta_la_afirmacion_con_contacto(int $indice): void
    {
        $p = self::respuesta()['afirmaciones'][$indice];
        $esperado = ['regla' => 'VR-9', 'motivo' => 'contacto_personal'];

        $this->assertSame($esperado, verificar_vr9_contacto_personal($p));
        // En el verificador completo: las reglas anteriores la dejan pasar y VR-9 la descarta.
        $this->assertSame(['descarte' => $esperado], self::evaluar($p));
    }

    public function test_EXF_0041_afirmacion_sin_contacto_pasa(): void
    {
        $p = self::respuesta()['afirmaciones'][2];

        $this->assertNull(verificar_vr9_contacto_personal($p));
        $resultado = self::evaluar($p);
        $this->assertArrayHasKey('candidata', $resultado);
        $this->assertSame('confirmado_por_el_cliente', $resultado['candidata']['estado']);
    }

    /** @return array<string, array{string, bool}> */
    public static function formatos_de_celular(): array
    {
        return [
            'EXF-0041 nueve dígitos juntos' => ['Celular: 987654321', true],
            'EXF-0041 con espacios' => ['Celular: 987 654 321', true],
            'EXF-0041 con prefijo +51' => ['Llamar al +51 987 654 321', true],
            'EXF-0041 RUC de 11 dígitos no es celular' => ['RUC 20512345678', false],
            'EXF-0041 ocho dígitos no es celular' => ['Código 98765432', false],
            'EXF-0041 número que no empieza en 9' => ['Central 812 345 678', false],
            'EXF-0041 fecha no es celular' => ['Dato vigente al 20 de noviembre de 2026', false],
        ];
    }

    #[DataProvider('formatos_de_celular')]
    public function test_EXF_0041_formatos_de_celular(string $texto, bool $esperado): void
    {
        $this->assertSame($esperado, vr9_tiene_contacto($texto));
    }
}
