<?php

declare(strict_types=1);

namespace DigiSecure\Tests\Unit\Aspirante;

use DigiSecure\Aspirante\Infrastructure\AvisosAspiranteMailer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AvisosAspiranteMailerTest extends TestCase
{
    #[Test]
    public function la_version_texto_quita_el_html_y_agrega_el_enlace(): void
    {
        $texto = AvisosAspiranteMailer::texto(
            'Ana',
            ['Revisamos tu documento <strong>Cédula</strong>.', '<div><strong>Motivo:</strong><br>Foto &quot;borrosa&quot;</div>'],
            'Corregir mi documento',
            'https://app.test/login',
        );

        self::assertStringStartsWith("Hola Ana,\n", $texto);
        self::assertStringContainsString('Revisamos tu documento Cédula.', $texto);
        self::assertStringContainsString("Motivo:\nFoto \"borrosa\"", $texto);
        self::assertStringContainsString('Corregir mi documento: https://app.test/login', $texto);
        self::assertStringNotContainsString('<', $texto);
    }

    #[Test]
    public function sin_boton_no_hay_enlace(): void
    {
        $texto = AvisosAspiranteMailer::texto('', ['Gracias por tu interés.'], null, null);

        self::assertStringStartsWith("Hola,\n", $texto);
        self::assertStringNotContainsString('http', $texto);
    }
}
