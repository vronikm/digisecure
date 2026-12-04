<?php

declare(strict_types=1);

namespace DigiSecure\Aspirante\Infrastructure;

use DigiSecure\Notification\Application\RegistroEnvioFallido;
use DigiSecure\Notification\Infrastructure\Channel\EmailChannel;

/**
 * Correos transaccionales al aspirante / guardia sobre su propio proceso:
 * documento rechazado, ficha devuelta con observaciones, contratacion y
 * cierre de la postulacion.
 *
 * Igual que VerificationMailer: envio SINCRONO por EmailChannel (la cola de
 * notificaciones solo se despacha por cron) y con el logo embebido. Si el
 * envio falla se registra en var/logs/avisos.log; el cuerpo solo fuera de
 * produccion (RegistroEnvioFallido).
 *
 * Minimizacion (LOPDP): los correos no incluyen cedula, datos bancarios ni
 * archivos; solo el nombre del documento y el motivo escrito por el revisor.
 */
final class AvisosAspiranteMailer
{
    private const LOGO_CID = 'logoGemeseg';

    private readonly RegistroEnvioFallido $fallos;

    public function __construct(
        private readonly EmailChannel $email,
        string $logPath,
        private readonly string $logoPath = '',
        bool $registrarContenido = false,
    ) {
        $this->fallos = new RegistroEnvioFallido($logPath, $registrarContenido, 'AVISO');
    }

    public function documentoRechazado(string $correo, string $nombre, string $documento, string $motivo, string $urlAcceso): bool
    {
        return $this->enviar(
            $correo,
            $nombre,
            'GEMESEG · Debes corregir un documento',
            [
                'Revisamos tu documento <strong>' . self::e($documento) . '</strong> y necesitamos que lo cargues de nuevo.',
                self::cita('Motivo', $motivo),
                'Ingresa a la plataforma, abre tus documentos y usa <strong>Cargar nuevo</strong> en el documento marcado como rechazado.',
            ],
            'Corregir mi documento',
            $urlAcceso,
        );
    }

    public function fichaDevuelta(string $correo, string $nombre, string $observaciones, string $urlAcceso): bool
    {
        return $this->enviar(
            $correo,
            $nombre,
            'GEMESEG · Tu ficha necesita ajustes',
            [
                'Revisamos tu ficha de ingreso y encontramos datos que debes completar o corregir antes de continuar.',
                self::cita('Observaciones', $observaciones),
                'Cuando termines, vuelve a pulsar <strong>Enviar a revisión</strong> en tu ficha.',
            ],
            'Revisar mi ficha',
            $urlAcceso,
        );
    }

    public function contratado(string $correo, string $nombre, string $urlAcceso): bool
    {
        return $this->enviar(
            $correo,
            $nombre,
            'GEMESEG · ¡Bienvenido al equipo!',
            [
                'Nos alegra informarte que tu proceso de selección concluyó y ya formas parte de <strong>GEMESEG Seguridad</strong>.',
                'Con tu mismo correo y contraseña entra a tu <strong>portal del empleado</strong>: ahí verás tus documentos por renovar y el puesto que te asignen.',
                'Talento Humano se comunicará contigo para los siguientes pasos.',
            ],
            'Entrar a mi portal',
            $urlAcceso,
        );
    }

    public function postulacionCerrada(string $correo, string $nombre): bool
    {
        return $this->enviar(
            $correo,
            $nombre,
            'GEMESEG · Sobre tu postulación',
            [
                'Gracias por tu interés en formar parte de GEMESEG Seguridad y por el tiempo que dedicaste al proceso.',
                'Te informamos que en esta ocasión no continuaremos con tu postulación, por lo que tu acceso a la plataforma fue cerrado.',
                'Tus datos se conservan solo durante el plazo que exige la ley y puedes ejercer tus derechos de protección de datos escribiendo a Talento Humano.',
            ],
            null,
            null,
        );
    }

    /**
     * @param list<string> $parrafosHtml HTML ya escapado
     */
    private function enviar(string $correo, string $nombre, string $asunto, array $parrafosHtml, ?string $boton, ?string $url): bool
    {
        $notificacion = [
            'destinatario_email'  => $correo,
            'destinatario_nombre' => $nombre,
            'asunto'              => $asunto,
            'cuerpo_texto'        => self::texto($nombre, $parrafosHtml, $boton, $url),
            'cuerpo_html'         => $this->html($nombre, $asunto, $parrafosHtml, $boton, $url),
        ];
        if ($this->logoPath !== '' && is_file($this->logoPath)) {
            $notificacion['imagenes_embebidas'] = [['cid' => self::LOGO_CID, 'ruta' => $this->logoPath]];
        }

        $resultado = $this->email->send($notificacion);
        if (!$resultado->success) {
            $this->fallos->registrar($correo, $resultado->codigo, $resultado->mensaje, $asunto, $notificacion['cuerpo_texto']);
        }

        return $resultado->success;
    }

    /**
     * @param list<string> $parrafosHtml
     */
    public static function texto(string $nombre, array $parrafosHtml, ?string $boton, ?string $url): string
    {
        $lineas = [$nombre !== '' ? "Hola {$nombre}," : 'Hola,', ''];
        foreach ($parrafosHtml as $p) {
            $lineas[] = html_entity_decode(strip_tags(str_replace(['<br>', '</p>'], "\n", $p)), ENT_QUOTES, 'UTF-8');
            $lineas[] = '';
        }
        if ($boton !== null && $url !== null) {
            $lineas[] = "{$boton}: {$url}";
            $lineas[] = '';
        }
        $lineas[] = '— GEMESEG Seguridad · Plataforma DigiSecure';

        return implode("\n", $lineas);
    }

    /**
     * @param list<string> $parrafosHtml
     */
    private function html(string $nombre, string $asunto, array $parrafosHtml, ?string $boton, ?string $url): string
    {
        $saludo = $nombre !== '' ? 'Hola <strong>' . self::e($nombre) . '</strong>,' : 'Hola,';
        $titulo = self::e($asunto);
        $anio = date('Y');
        $marca = ($this->logoPath !== '' && is_file($this->logoPath))
            ? '<img src="cid:' . self::LOGO_CID . '" alt="GEMESEG Seguridad" width="210" style="display:inline-block;width:210px;max-width:80%;height:auto;border:0;color:#ffffff;font-size:20px;font-weight:bold">'
            : '<h2 style="margin:0;font-size:22px;letter-spacing:1px;color:#fff">GEMESEG</h2>';

        $cuerpo = '';
        foreach ($parrafosHtml as $p) {
            $cuerpo .= str_starts_with($p, '<div') ? $p : '<p style="margin:0 0 14px;line-height:1.5">' . $p . '</p>';
        }
        $accion = '';
        if ($boton !== null && $url !== null) {
            $urlEsc = self::e($url);
            $accion = '<p style="margin:26px 0;text-align:center"><a href="' . $urlEsc . '" style="display:inline-block;background:#e3b51b;color:#111;text-decoration:none;padding:14px 30px;border-radius:10px;font-weight:bold;font-size:15px">'
                . self::e($boton) . '</a></p>'
                . '<p style="color:#5f7288;font-size:12px;margin:0 0 6px">Si el botón no funciona, copia esta dirección en tu navegador:</p>'
                . '<p style="word-break:break-all;font-size:12px;background:#f1f5fb;padding:8px 12px;border-radius:6px;color:#1d4ed8;margin:0">' . $urlEsc . '</p>';
        }

        return <<<HTML
<!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"><title>{$titulo}</title></head>
<body style="font-family:'Segoe UI',system-ui,Arial,sans-serif;background:#0b1133;margin:0;padding:24px;color:#0f172a">
<div style="max-width:600px;margin:0 auto;background:#fff;border-radius:14px;overflow:hidden">
  <div style="background:#0d1f4f;padding:28px 24px;text-align:center">
    {$marca}
    <div style="color:rgba(255,255,255,.7);font-size:12px;margin-top:10px;letter-spacing:.08em;text-transform:uppercase">Plataforma DigiSecure</div>
  </div>
  <div style="padding:28px 24px;color:#0f172a;font-size:15px">
    <p style="margin:0 0 14px">{$saludo}</p>
    {$cuerpo}
    {$accion}
  </div>
  <div style="background:#f6f8fb;padding:14px 24px;font-size:11px;color:#5f7288;text-align:center">
    &copy; {$anio} GEMESEG Seguridad · Plataforma DigiSecure · Este es un mensaje automático, no respondas a este correo.
  </div>
</div>
</body>
</html>
HTML;
    }

    private static function cita(string $etiqueta, string $texto): string
    {
        return '<div style="margin:0 0 14px;padding:12px 14px;background:#fff7e6;border-left:4px solid #d97706;border-radius:8px;line-height:1.5">'
            . '<strong>' . self::e($etiqueta) . ':</strong><br>' . nl2br(self::e(trim($texto))) . '</div>';
    }

    private static function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }
}
