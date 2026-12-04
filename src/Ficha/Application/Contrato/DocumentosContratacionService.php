<?php

declare(strict_types=1);

namespace DigiSecure\Ficha\Application\Contrato;

use DigiSecure\Ficha\Domain\Contrato\ContratoPlantilla;
use DigiSecure\Ficha\Domain\Contrato\MontoEnLetras;
use DigiSecure\Ficha\Infrastructure\ContratoLaboralRepository;
use DigiSecure\Ficha\Infrastructure\FichaRepository;
use DigiSecure\Security\Audit\AuditLogger;
use DigiSecure\Security\Crypto\Encryption;
use DigiSecure\Shared\Domain\DomainException;
use DigiSecure\Shared\Infrastructure\Pdf\PdfBuilder;

/**
 * Documentos de la contratacion, generados bajo demanda (no se guardan):
 *  - Contrato de trabajo: texto configurable con los datos rellenados.
 *  - Datos para el aviso de entrada al IESS: hoja con lo que pide el portal
 *    del IESS, para ingresarlo sin buscar en varias pantallas.
 *
 * Ambos contienen datos personales (cedula, sueldo): cada descarga se audita.
 */
final class DocumentosContratacionService
{
    /** Espacio vertical del bloque de firmas (linea + 3 renglones). */
    private const ALTO_FIRMAS = 110.0;

    private const MESES = [
        1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril', 5 => 'mayo', 6 => 'junio',
        7 => 'julio', 8 => 'agosto', 9 => 'septiembre', 10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre',
    ];

    private const ESTADO_CIVIL = [
        'SOLTERO' => 'soltero(a)', 'CASADO' => 'casado(a)', 'UNION_LIBRE' => 'unión de hecho',
        'DIVORCIADO' => 'divorciado(a)', 'VIUDO' => 'viudo(a)',
    ];

    private const GENERO = [
        'MASCULINO' => 'Masculino', 'FEMENINO' => 'Femenino', 'OTRO' => 'Otro', 'PREFIERO_NO_DECIR' => 'No indica',
    ];

    public function __construct(
        private readonly FichaRepository $fichas,
        private readonly ContratoLaboralRepository $contratos,
        private readonly ConfigurarContratoService $configuracion,
        private readonly Encryption $encryption,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * @return array{pdf: string, filename: string}
     * @throws DomainException
     */
    public function contrato(string $fichaId, string $usuarioId, string $ip): array
    {
        [$ficha, $contrato, $empresa] = $this->cargar($fichaId);
        $conf = $this->configuracion->vista();
        $valores = $this->valores($ficha, $contrato, $empresa, $conf);
        $texto = ContratoPlantilla::render($this->configuracion->textoVigente(), $valores);

        $pdf = new PdfBuilder();
        $pdf->addPage();
        $bloques = ContratoPlantilla::bloques($texto);
        $ultimo = count($bloques) - 1;
        foreach ($bloques as $i => $bloque) {
            // El parrafo final ("Para constancia...") nunca queda separado de las firmas.
            if ($i === $ultimo && $bloque['tipo'] === 'parrafo') {
                $pdf->setFont('Helvetica', 10);
                $ancho = PdfBuilder::PAGE_WIDTH - PdfBuilder::MARGIN_LEFT - PdfBuilder::MARGIN_RIGHT;
                $lineas = (int) ceil($pdf->textWidth($bloque['texto']) / $ancho) + 1;
                if ($pdf->y() - ($lineas * 13.5 + 7 + self::ALTO_FIRMAS) < PdfBuilder::MARGIN_BOTTOM) {
                    $pdf->addPage();
                }
            }
            if ($bloque['tipo'] === 'titulo') {
                $pdf->setFont('Helvetica-Bold', 13);
                $pdf->titleCentered($bloque['texto'], 12.0);
            } elseif ($bloque['tipo'] === 'subtitulo') {
                $pdf->setFont('Helvetica-Bold', 10);
                $pdf->writeLine($bloque['texto'], 14.0);
            } else {
                $pdf->setFont('Helvetica', 10);
                $pdf->paragraph($bloque['texto'], 13.5, 7.0);
            }
        }

        // Firmas: siempre juntas en la misma pagina.
        if ($pdf->y() - self::ALTO_FIRMAS < PdfBuilder::MARGIN_BOTTOM) {
            $pdf->addPage();
        }
        $pdf->advanceY(60);
        $y = $pdf->y();
        $pdf->setFont('Helvetica', 10);
        $pdf->text(PdfBuilder::MARGIN_LEFT, $y, '______________________________');
        $pdf->text(320, $y, '______________________________');
        $pdf->setFont('Helvetica-Bold', 9);
        $pdf->text(PdfBuilder::MARGIN_LEFT, $y - 14, 'EL EMPLEADOR');
        $pdf->text(320, $y - 14, 'EL TRABAJADOR');
        $pdf->setFont('Helvetica', 9);
        $pdf->text(PdfBuilder::MARGIN_LEFT, $y - 27, $this->corto($valores['empresa.representante_legal'] ?: ContratoPlantilla::VACIO, 40));
        $pdf->text(PdfBuilder::MARGIN_LEFT, $y - 40, $this->corto((string) $valores['empresa.razon_social'], 40));
        $pdf->text(320, $y - 27, $this->corto((string) $valores['trabajador.nombre_completo'], 40));
        $pdf->text(320, $y - 40, 'C.C. ' . ($valores['trabajador.cedula'] ?: ContratoPlantilla::VACIO));

        $this->pie($pdf, $ficha, 'Contrato de trabajo');

        $this->audit->log('contrato.pdf_descargado', $usuarioId, 'ficha', $fichaId,
            detalles: ['correlativo' => (string) $ficha['correlativo'], 'modelo_base' => $conf['usa_modelo_base']], ip: $ip);

        return ['pdf' => $pdf->output(), 'filename' => 'contrato-trabajo-' . $this->slug($ficha) . '.pdf'];
    }

    /**
     * @return array{pdf: string, filename: string}
     * @throws DomainException
     */
    public function avisoEntradaIess(string $fichaId, string $usuarioId, string $ip): array
    {
        [$ficha, $contrato, $empresa] = $this->cargar($fichaId);
        $cedula = $this->cedula($ficha);
        $horas = (int) $contrato['horas_semanales'];

        $pdf = new PdfBuilder();
        $pdf->addPage();
        $pdf->setFont('Helvetica-Bold', 13);
        $pdf->titleCentered('DATOS PARA EL AVISO DE ENTRADA AL IESS', 6.0);
        $pdf->setFont('Helvetica', 9);
        $pdf->paragraph('Ingresa estos datos en el portal del IESS (Empleadores > Aviso de entrada) al inicio de la '
            . 'relación laboral. Verifica cada dato contra la cédula del trabajador antes de registrarlo.', 12.0, 8.0);

        $seccion = function (string $titulo, array $filas) use ($pdf): void {
            $pdf->advanceY(4);
            $pdf->setFont('Helvetica-Bold', 10);
            $pdf->writeLine($titulo, 13.0);
            $pdf->horizontalRule(10.0);
            $pdf->setFont('Helvetica', 10);
            foreach ($filas as $etiqueta => $valor) {
                $pdf->labelValue($etiqueta, $this->corto($valor !== '' ? $valor : '—', 62), 170.0, 16.0);
            }
        };

        $seccion('EMPLEADOR', [
            'Razón social' => (string) ($empresa['razon_social'] ?? ''),
            'RUC' => (string) ($empresa['ruc'] ?? ''),
        ]);
        $seccion('TRABAJADOR', [
            'Cédula' => $cedula,
            'Apellidos' => (string) $ficha['apellidos'],
            'Nombres' => (string) $ficha['nombres'],
            'Fecha de nacimiento' => $this->fechaCorta($ficha['fecha_nacimiento'] ?? null),
            'Sexo' => self::GENERO[(string) ($ficha['genero'] ?? '')] ?? '',
            'Estado civil' => ucfirst(self::ESTADO_CIVIL[(string) ($ficha['estado_civil'] ?? '')] ?? ''),
            'Celular' => (string) ($ficha['celular'] ?? ''),
            'Correo electrónico' => (string) ($ficha['email'] ?? ''),
            'Domicilio' => $this->domicilio($ficha),
            'Ciudad' => (string) ($ficha['domicilio_ciudad'] ?? ''),
        ]);
        $seccion('RELACIÓN LABORAL', [
            'Fecha de ingreso' => $this->fechaCorta((string) $contrato['fecha_ingreso']),
            'Cargo' => (string) $contrato['cargo'],
            'Sueldo mensual' => 'USD ' . number_format((float) $contrato['sueldo'], 2, '.', ','),
            'Jornada' => $horas >= 40 ? 'Completa (40 horas semanales)' : "Parcial ({$horas} horas semanales)",
            'Tipo de contrato' => 'Plazo indefinido, periodo de prueba de ' . (int) $contrato['periodo_prueba_dias'] . ' días',
            'Lugar de trabajo' => (string) ($contrato['lugar_trabajo'] ?? ''),
        ]);

        $pdf->advanceY(10);
        $pdf->setFont('Helvetica', 8);
        $pdf->paragraph('Documento con datos personales (LOPDP): úsalo solo para el registro en el IESS y no lo compartas '
            . 'por canales no seguros.', 11.0, 4.0);
        $this->pie($pdf, $ficha, 'Datos para el aviso de entrada al IESS');

        $this->audit->log('contrato.aviso_iess_descargado', $usuarioId, 'ficha', $fichaId,
            detalles: ['correlativo' => (string) $ficha['correlativo']], ip: $ip);

        return ['pdf' => $pdf->output(), 'filename' => 'aviso-entrada-iess-' . $this->slug($ficha) . '.pdf'];
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: array<string, mixed>}
     */
    private function cargar(string $fichaId): array
    {
        $ficha = $this->fichas->findFichaById($fichaId);
        if ($ficha === null) {
            throw new DomainException('Ficha no encontrada.');
        }
        $contrato = $this->contratos->findPorFicha($fichaId);
        if ($contrato === null) {
            throw new DomainException('Primero registra los datos de contratación (fecha de ingreso, cargo y sueldo).');
        }

        return [$ficha, $contrato, $this->contratos->empresa() ?? []];
    }

    /**
     * @param array<string, mixed> $ficha
     * @param array<string, mixed> $contrato
     * @param array<string, mixed> $empresa
     * @param array<string, mixed> $conf
     * @return array<string, string>
     */
    private function valores(array $ficha, array $contrato, array $empresa, array $conf): array
    {
        $ciudadEmpresa = (string) ($empresa['ciudad'] ?? '');

        return [
            'empresa.razon_social' => (string) ($empresa['razon_social'] ?? ''),
            'empresa.ruc' => (string) ($empresa['ruc'] ?? ''),
            'empresa.direccion' => (string) ($empresa['direccion'] ?? ''),
            'empresa.ciudad' => $ciudadEmpresa,
            'empresa.representante_legal' => (string) $conf['representante_legal'],
            'empresa.representante_cedula' => (string) $conf['representante_cedula'],
            'trabajador.nombre_completo' => trim((string) $ficha['nombres'] . ' ' . (string) $ficha['apellidos']),
            'trabajador.cedula' => $this->cedula($ficha),
            'trabajador.estado_civil' => self::ESTADO_CIVIL[(string) ($ficha['estado_civil'] ?? '')] ?? '',
            'trabajador.domicilio' => $this->domicilio($ficha),
            'trabajador.ciudad' => (string) ($ficha['domicilio_ciudad'] ?? ''),
            'contrato.cargo' => (string) $contrato['cargo'],
            'contrato.fecha_ingreso' => self::fechaLarga((string) $contrato['fecha_ingreso']),
            'contrato.sueldo' => number_format((float) $contrato['sueldo'], 2, '.', ','),
            'contrato.sueldo_letras' => MontoEnLetras::dolares((string) $contrato['sueldo']),
            'contrato.horas_semanales' => (string) $contrato['horas_semanales'],
            'contrato.periodo_prueba_dias' => (string) $contrato['periodo_prueba_dias'],
            'contrato.lugar_trabajo' => (string) ($contrato['lugar_trabajo'] ?? $ciudadEmpresa),
            'contrato.ciudad_firma' => $ciudadEmpresa,
            'contrato.fecha_firma' => self::fechaLarga(date('Y-m-d')),
        ];
    }

    public static function fechaLarga(string $fecha): string
    {
        $t = strtotime($fecha);
        if ($t === false) {
            return '';
        }

        return (int) date('j', $t) . ' de ' . self::MESES[(int) date('n', $t)] . ' de ' . date('Y', $t);
    }

    private function fechaCorta(mixed $fecha): string
    {
        $t = is_string($fecha) && $fecha !== '' ? strtotime($fecha) : false;

        return $t !== false ? date('d/m/Y', $t) : '';
    }

    /** @param array<string, mixed> $ficha */
    private function cedula(array $ficha): string
    {
        $cifrada = (string) ($ficha['cedula_cifrada'] ?? '');
        if ($cifrada === '') {
            return '';
        }
        try {
            return $this->encryption->decrypt($cifrada);
        } catch (\Throwable) {
            return '';
        }
    }

    /** @param array<string, mixed> $ficha */
    private function domicilio(array $ficha): string
    {
        $calle = trim((string) ($ficha['domicilio_calle'] ?? '') . ' ' . (string) ($ficha['domicilio_numero'] ?? ''));
        $barrio = trim((string) ($ficha['domicilio_barrio'] ?? ''));

        return trim($calle . ($barrio !== '' ? ', barrio ' . $barrio : ''), ' ,');
    }

    private function corto(string $texto, int $max): string
    {
        return mb_strlen($texto) > $max ? rtrim(mb_substr($texto, 0, $max - 3)) . '...' : $texto;
    }

    /** @param array<string, mixed> $ficha */
    private function slug(array $ficha): string
    {
        return (string) preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $ficha['correlativo']);
    }

    /** @param array<string, mixed> $ficha */
    private function pie(PdfBuilder $pdf, array $ficha, string $documento): void
    {
        $pdf->setFont('Helvetica', 7);
        $pdf->text(PdfBuilder::MARGIN_LEFT, 30, sprintf('%s · Ficha %s · Generado el %s · DigiSecure', $documento, (string) $ficha['correlativo'], date('d/m/Y H:i')));
    }
}
