<?php

declare(strict_types=1);

namespace DigiSecure\Ficha\Domain\Contrato;

/**
 * Texto del contrato de trabajo con variables {{grupo.campo}}.
 *
 * Formato del texto (sencillo para que Talento Humano lo edite):
 *   - "# Titulo"   -> titulo centrado
 *   - "## Clausula" -> subtitulo en negrita
 *   - parrafos separados por una linea en blanco
 *
 * El MODELO_BASE es un punto de partida redactado sobre el Codigo del Trabajo
 * del Ecuador; la empresa debe hacerlo revisar por su abogado y puede
 * reemplazarlo en Configuracion -> Contrato de trabajo.
 */
final class ContratoPlantilla
{
    /** Valor impreso cuando un dato no esta registrado (se completa a mano). */
    public const VACIO = '____________________';

    /** @var array<string, string> variable => descripcion para la pantalla de configuracion */
    public const VARIABLES = [
        'empresa.razon_social' => 'Razón social de la empresa',
        'empresa.ruc' => 'RUC de la empresa',
        'empresa.direccion' => 'Dirección de la empresa',
        'empresa.ciudad' => 'Ciudad de la empresa',
        'empresa.representante_legal' => 'Nombre del representante legal',
        'empresa.representante_cedula' => 'Cédula del representante legal',
        'trabajador.nombre_completo' => 'Nombres y apellidos del trabajador',
        'trabajador.cedula' => 'Cédula del trabajador',
        'trabajador.estado_civil' => 'Estado civil del trabajador',
        'trabajador.domicilio' => 'Dirección de domicilio del trabajador',
        'trabajador.ciudad' => 'Ciudad de domicilio del trabajador',
        'contrato.cargo' => 'Cargo',
        'contrato.fecha_ingreso' => 'Fecha de ingreso, en letras (4 de diciembre de 2026)',
        'contrato.sueldo' => 'Sueldo mensual en números (482.00)',
        'contrato.sueldo_letras' => 'Sueldo mensual en letras',
        'contrato.horas_semanales' => 'Horas de la jornada semanal',
        'contrato.periodo_prueba_dias' => 'Días del periodo de prueba',
        'contrato.lugar_trabajo' => 'Lugar de trabajo',
        'contrato.ciudad_firma' => 'Ciudad donde se firma (la de la empresa)',
        'contrato.fecha_firma' => 'Fecha de emisión del contrato, en letras',
    ];

    public const MODELO_BASE = <<<'TXT'
# CONTRATO INDIVIDUAL DE TRABAJO A PLAZO INDEFINIDO

Comparecen a la celebración del presente contrato, por una parte {{empresa.razon_social}}, con RUC {{empresa.ruc}}, representada legalmente por {{empresa.representante_legal}}, a quien en adelante se denominará "EL EMPLEADOR"; y, por otra parte, {{trabajador.nombre_completo}}, con cédula de ciudadanía N° {{trabajador.cedula}}, de estado civil {{trabajador.estado_civil}}, domiciliado en {{trabajador.domicilio}}, {{trabajador.ciudad}}, a quien en adelante se denominará "EL TRABAJADOR". Los comparecientes, capaces para contratar y obligarse, convienen libre y voluntariamente en celebrar el presente contrato individual de trabajo, al tenor de las siguientes cláusulas:

## PRIMERA.- ANTECEDENTES

EL EMPLEADOR es una compañía dedicada a la prestación de servicios de seguridad privada y requiere contratar personal para el cargo de {{contrato.cargo}}. EL TRABAJADOR declara reunir los requisitos y la capacitación exigidos para desempeñar dicho cargo.

## SEGUNDA.- OBJETO

EL TRABAJADOR se compromete a prestar sus servicios lícitos y personales bajo la dependencia de EL EMPLEADOR en calidad de {{contrato.cargo}}, cumpliendo las funciones propias del cargo, las consignas de los puestos que se le asignen y el reglamento interno de la empresa.

## TERCERA.- PLAZO Y PERIODO DE PRUEBA

El presente contrato es a plazo indefinido y rige desde el {{contrato.fecha_ingreso}}. Las partes acuerdan un periodo de prueba de {{contrato.periodo_prueba_dias}} días conforme al Código del Trabajo, durante el cual cualquiera de ellas podrá darlo por terminado libremente.

## CUARTA.- JORNADA DE TRABAJO

EL TRABAJADOR cumplirá una jornada ordinaria de {{contrato.horas_semanales}} horas semanales, en los horarios y turnos que EL EMPLEADOR determine según las necesidades del servicio, dentro de los límites del Código del Trabajo. Las horas suplementarias y extraordinarias se pagarán con los recargos de ley.

## QUINTA.- REMUNERACIÓN

EL EMPLEADOR pagará a EL TRABAJADOR una remuneración mensual de USD {{contrato.sueldo}} ({{contrato.sueldo_letras}}), más los beneficios sociales de ley, con las deducciones correspondientes a los aportes al Instituto Ecuatoriano de Seguridad Social (IESS) y demás descuentos legales o autorizados por EL TRABAJADOR.

## SEXTA.- LUGAR DE TRABAJO

EL TRABAJADOR prestará sus servicios en {{contrato.lugar_trabajo}}, en los puestos de los clientes que EL EMPLEADOR le asigne, y podrá ser reubicado según las necesidades del servicio sin que ello implique desmejora de sus condiciones.

## SÉPTIMA.- OBLIGACIONES

Las partes se sujetan a las obligaciones y prohibiciones establecidas en el Código del Trabajo, la normativa de seguridad privada vigente y el reglamento interno de EL EMPLEADOR. EL TRABAJADOR se obliga a guardar reserva sobre la información de la empresa y de sus clientes.

## OCTAVA.- AFILIACIÓN

EL EMPLEADOR afiliará a EL TRABAJADOR al Instituto Ecuatoriano de Seguridad Social desde el inicio de la relación laboral.

## NOVENA.- TERMINACIÓN

El presente contrato terminará por las causas previstas en el Código del Trabajo.

## DÉCIMA.- REGISTRO Y JURISDICCIÓN

EL EMPLEADOR registrará este contrato ante el Ministerio del Trabajo conforme a la normativa vigente. Para cualquier controversia, las partes se someten a los jueces del trabajo de {{contrato.ciudad_firma}}.

Para constancia, las partes firman el presente contrato en tres ejemplares de igual tenor y valor, en {{contrato.ciudad_firma}}, a {{contrato.fecha_firma}}.
TXT;

    private const PATRON = '/\{\{\s*([a-z_]+\.[a-z_]+)\s*\}\}/';

    /**
     * Reemplaza las variables. Las que no tienen valor quedan como una linea
     * para completar a mano; nunca se imprime "{{...}}".
     *
     * @param array<string, string|null> $valores
     */
    public static function render(string $plantilla, array $valores): string
    {
        return (string) preg_replace_callback(
            self::PATRON,
            static function (array $m) use ($valores): string {
                $valor = trim((string) ($valores[$m[1]] ?? ''));
                return $valor !== '' ? $valor : self::VACIO;
            },
            $plantilla,
        );
    }

    /**
     * Variables escritas en el texto que el sistema no conoce (errores de tipeo).
     *
     * @return list<string>
     */
    public static function variablesDesconocidas(string $plantilla): array
    {
        preg_match_all(self::PATRON, $plantilla, $m);
        $desconocidas = array_diff(array_unique($m[1]), array_keys(self::VARIABLES));

        // Tambien llaves mal cerradas: "{{empresa.ruc}" o "{empresa.ruc}}".
        $sinCerrar = preg_match_all('/\{\{(?![^{}]*\}\})|(?<!\{)\{[a-z_]+\.[a-z_]+\}\}/', $plantilla, $x);
        if ($sinCerrar > 0) {
            $desconocidas[] = 'llaves {{ }} mal cerradas';
        }

        return array_values($desconocidas);
    }

    /**
     * Divide el texto en bloques para el PDF.
     *
     * @return list<array{tipo: 'titulo'|'subtitulo'|'parrafo', texto: string}>
     */
    public static function bloques(string $texto): array
    {
        $texto = str_replace(["\r\n", "\r"], "\n", $texto);
        $bloques = [];
        foreach (preg_split('/\n\s*\n/', $texto) ?: [] as $crudo) {
            $lineas = array_values(array_filter(array_map('trim', explode("\n", $crudo)), static fn(string $l): bool => $l !== ''));
            if ($lineas === []) {
                continue;
            }
            // Un titulo puede ir pegado al parrafo siguiente sin linea en blanco.
            while ($lineas !== [] && str_starts_with($lineas[0], '#')) {
                $linea = array_shift($lineas);
                $tipo = str_starts_with($linea, '##') ? 'subtitulo' : 'titulo';
                $bloques[] = ['tipo' => $tipo, 'texto' => trim(ltrim($linea, '#'))];
            }
            if ($lineas !== []) {
                $bloques[] = ['tipo' => 'parrafo', 'texto' => implode(' ', $lineas)];
            }
        }

        return $bloques;
    }
}
