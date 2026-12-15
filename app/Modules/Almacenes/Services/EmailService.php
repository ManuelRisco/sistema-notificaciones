<?php

declare(strict_types=1);

namespace App\Modules\Almacenes\Services;

use App\Modules\Almacenes\Templates\EmailTemplateBuilder;
use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;
use RuntimeException;

class EmailService
{
    private string $host;
    private int $port;
    private string $username;
    private string $password;
    private string $fromEmail;
    private string $fromName;
    private string $rutaLogoFooter;
    private EmailTemplateBuilder $templateBuilder;

    public function __construct()
    {
        $timezone = $this->obtenerVariable('APP_TIMEZONE');
        if (date_default_timezone_get() !== $timezone) {
            date_default_timezone_set($timezone);
        }

        $this->host = $this->obtenerVariable('SISTEMAS_MAIL_HOST');
        $this->port = (int) $this->obtenerVariable('SISTEMAS_MAIL_PORT');
        $this->username = $this->obtenerVariable('SISTEMAS_MAIL_USERNAME');
        // No aplicar trim a la contraseña: debe conservarse exactamente.
        $this->password = $this->obtenerVariable('SISTEMAS_MAIL_PASSWORD', false);
        $this->fromEmail = $this->obtenerVariable('SISTEMAS_MAIL_FROM');
        $this->fromName = $this->obtenerVariable('SISTEMAS_MAIL_FROM_NAME');

        if (function_exists('getAlmacenesSoportados')) {
            foreach (array_keys(getAlmacenesSoportados()) as $codAlm) {
                $this->obtenerVariable('SISTEMAS_MAIL_DESTINO_' . $codAlm);
            }
        }

        $this->rutaLogoFooter = public_path('img' . DIRECTORY_SEPARATOR . 'tecnofilm.png');
        $this->templateBuilder = new EmailTemplateBuilder($this->rutaLogoFooter);
    }

    private function obtenerVariable(string $nombre, bool $recortar = true): string
    {
        $valorConfig = match (true) {
            $nombre === 'APP_TIMEZONE' => config('app.timezone'),
            $nombre === 'SISTEMAS_MAIL_HOST' => config('sistemas_mail.host'),
            $nombre === 'SISTEMAS_MAIL_PORT' => config('sistemas_mail.port'),
            $nombre === 'SISTEMAS_MAIL_USERNAME' => config('sistemas_mail.username'),
            $nombre === 'SISTEMAS_MAIL_PASSWORD' => config('sistemas_mail.password'),
            $nombre === 'SISTEMAS_MAIL_FROM' => config('sistemas_mail.from'),
            $nombre === 'SISTEMAS_MAIL_FROM_NAME' => config('sistemas_mail.from_name'),
            str_starts_with($nombre, 'SISTEMAS_MAIL_DESTINO_') => config('sistemas_mail.destinos.' . substr($nombre, 22)),
            default => null,
        };

        if ($valorConfig !== null && $valorConfig !== '') {
            $texto = (string) $valorConfig;
            return $recortar ? trim($texto) : $texto;
        }

        return obtenerVariableEntorno($nombre, $recortar);
    }

    /**
     * Normaliza destinatarios (cadena separada por coma/punto y coma o arreglo).
     */
    public function normalizarDestinatarios(string|array|null $destinatarios): array
    {
        if ($destinatarios === null || $destinatarios === '') {
            return [];
        }
        if (is_string($destinatarios)) {
            $destinatarios = preg_split('/[,;]+/', $destinatarios) ?: [];
        }
        return $this->normalizarLista($destinatarios);
    }

    /**
     * Lee los destinatarios configurados para un almacén desde .env (SISTEMAS_MAIL_DESTINO_{CODIGO}).
     *
     * @throws RuntimeException Si falta configurar la variable o está vacía.
     */
    public function obtenerDestinatariosPorAlmacen(string $almCodigo): array
    {
        $almCodigo = trim($almCodigo);
        if ($almCodigo === '') {
            throw new RuntimeException('No se especificó un código de almacén para obtener los destinatarios.');
        }

        $variableAlmacen = 'SISTEMAS_MAIL_DESTINO_' . $almCodigo;
        $limpios = $this->normalizarLista(preg_split('/[,;]+/', $this->obtenerVariable($variableAlmacen)) ?: []);
        if (empty($limpios)) {
            throw new RuntimeException("La lista de destinatarios para el almacén {$almCodigo} ({$variableAlmacen}) en el archivo .env está vacía.");
        }
        return $limpios;
    }

    private function normalizarLista(array $correos): array
    {
        $limpios = [];
        foreach ($correos as $correo) {
            $correo = trim((string) $correo);
            if ($correo !== '') {
                $limpios[] = $correo;
            }
        }
        return array_values(array_unique($limpios));
    }

    public function enviarAlertasPorAlmacen(
        string $almCodigo,
        array $articulos,
        string|array|null $destinatarios = null,
        array $opciones = []
    ): bool {
        return $this->enviarAlertas($articulos, $destinatarios, $almCodigo, $opciones);
    }

    public function enviarAlertas(
        array $articulos,
        string|array|null $destinatarios = null,
        ?string $almCodigo = null,
        array $opciones = []
    ): bool {
        if (empty($articulos)) {
            throw new RuntimeException('No existen artículos para generar la alerta.');
        }
        if ($almCodigo === null || trim($almCodigo) === '') {
            $almCodigo = trim((string) ($articulos[0]['alm_codigo'] ?? ''));
        }
        if ($almCodigo === '') {
            throw new RuntimeException('No se especificó el almacén para el envío de alertas.');
        }

        $listaDestinatarios = $this->resolverDestinatariosParaEnvio($almCodigo, $destinatarios);
        $mensaje = $this->construirMensajeAlertas($almCodigo, $articulos, $opciones);

        return $this->enviarCorreo($listaDestinatarios, $mensaje['asunto'], $mensaje['cuerpo_html'], $mensaje['cuerpo_texto']);
    }

    public function enviarAlertaArticulosNuevos(
        string $almCodigo,
        array $articulosNuevos,
        string|array|null $destinatarios = null,
        array $opciones = []
    ): bool {
        if (empty($articulosNuevos)) {
            throw new RuntimeException('No existen artículos nuevos pendientes para generar la notificación.');
        }
        $almCodigo = trim($almCodigo);
        if ($almCodigo === '') {
            throw new RuntimeException('No se especificó el almacén para notificar artículos nuevos.');
        }

        $listaDestinatarios = $this->resolverDestinatariosParaEnvio($almCodigo, $destinatarios);
        $mensaje = $this->construirMensajeArticulosNuevos($almCodigo, $articulosNuevos, $opciones);

        return $this->enviarCorreo($listaDestinatarios, $mensaje['asunto'], $mensaje['cuerpo_html'], $mensaje['cuerpo_texto']);
    }

    /** @return array{asunto: string, cuerpo_html: string, cuerpo_texto: string} */
    public function construirMensajeArticulosNuevos(string $almCodigo, array $articulosNuevos, array $opciones = []): array
    {
        return $this->templateBuilder->construirMensajeArticulosNuevos($almCodigo, $articulosNuevos, $opciones);
    }

    /** @return array{asunto: string, cuerpo_html: string, cuerpo_texto: string} */
    public function construirMensajeAlertas(string $almCodigo, array $articulos, array $opciones = []): array
    {
        return $this->templateBuilder->construirMensajeAlertas($almCodigo, $articulos, $opciones);
    }

    /**
     * Envía un correo mediante SMTP de Microsoft 365 / Outlook.
     */
    public function enviarCorreo(
        string|array $destinatarios,
        string $asunto,
        string $cuerpoHtml,
        string $cuerpoTexto = ''
    ): bool {
        $listaDestinatarios = $this->normalizarDestinatarios($destinatarios);
        if (empty($listaDestinatarios)) {
            throw new RuntimeException('No hay destinatarios especificados para el envío.');
        }

        $mail = new PHPMailer(true);

        try {
            $mail->isSMTP();
            $mail->Host = $this->host;
            $mail->SMTPAuth = true;
            $mail->Username = $this->username;
            $mail->Password = $this->password;
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = $this->port;
            $mail->CharSet = 'UTF-8';
            $mail->Timeout = 20;
            $mail->SMTPDebug = 0;

            $mail->setFrom($this->fromEmail, $this->fromName);

            foreach ($listaDestinatarios as $correo) {
                if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
                    throw new RuntimeException("Dirección de correo no válida: {$correo}");
                }
                $mail->addAddress($correo);
            }

            $mail->isHTML(true);
            $mail->Subject = $asunto;
            $mail->Body = $cuerpoHtml;
            $mail->AltBody = $cuerpoTexto !== '' ? $cuerpoTexto : strip_tags($cuerpoHtml);

            if (is_file($this->rutaLogoFooter)) {
                $mail->addEmbeddedImage($this->rutaLogoFooter, 'tecnofilm', basename($this->rutaLogoFooter));
            }

            $mail->send();
            return true;
        } catch (PHPMailerException $e) {
            throw new RuntimeException('Error al enviar correo mediante Microsoft 365 / Outlook: ' . $mail->ErrorInfo, 0, $e);
        }
    }

    /** @return string[] */
    private function resolverDestinatariosParaEnvio(string $almCodigo, string|array|null $destinatarios): array
    {
        $lista = ($destinatarios === null || $destinatarios === '')
            ? $this->obtenerDestinatariosPorAlmacen($almCodigo)
            : $this->normalizarDestinatarios($destinatarios);

        if (empty($lista)) {
            throw new RuntimeException("No hay destinatarios configurados para el almacén {$almCodigo}.");
        }
        return $lista;
    }
}
