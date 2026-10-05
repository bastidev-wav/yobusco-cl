<?php

declare(strict_types=1);

namespace App\Services;

use App\Jobs\SendEmailJob;
use Config\Platform;
use Throwable;

/**
 * Envío de correos transaccionales con plantillas (app/Views/emails).
 *
 * Drivers (`platform.mailDriver`):
 *  - log:  guarda el HTML renderizado en writable/mail/ (desarrollo y tests; no envía nada).
 *  - smtp: envía con CodeIgniter\Email usando `email.*` de `.env`.
 */
class MailService
{
    /** @var list<array{to: string, subject: string, template: string, data: array<string, mixed>}> */
    public static array $sent = [];

    /** Plantillas disponibles (nombre => asunto por defecto). */
    public const TEMPLATES = [
        'welcome'          => '¡Bienvenido/a a YoBusco!',
        'verify_email'     => 'Confirma tu correo en YoBusco',
        'password_reset'   => 'Recupera tu contraseña de YoBusco',
        'password_changed' => 'Tu contraseña fue cambiada',
        'new_message'      => 'Tienes un nuevo mensaje en YoBusco',
        'new_quote'        => 'Recibiste una nueva cotización',
        'new_match'        => 'Hay una nueva coincidencia para ti',
        'payment_receipt'  => 'Recibo de tu pago en YoBusco',
        'tax_document'     => 'Tu documento tributario está disponible',
        'renewal'          => 'Tu suscripción se renovó',
        'security_alert'   => 'Alerta de seguridad en tu cuenta',
        'notification'     => 'Novedades en YoBusco',
        'ops_alert'        => 'Alerta del sistema',
    ];

    public function __construct(private readonly ?Platform $config = null)
    {
    }

    /**
     * Encola (o ejecuta según el driver de cola) el envío de un correo.
     *
     * @param array<string, mixed> $data
     */
    public function send(string $to, string $template, array $data = [], ?string $subject = null, bool $queue = true): void
    {
        $subject ??= self::TEMPLATES[$template] ?? 'YoBusco';
        $payload   = ['to' => $to, 'subject' => $subject, 'template' => $template, 'data' => $data];

        if ($queue) {
            service('queue')->dispatch(SendEmailJob::class, $payload, 'mail');

            return;
        }

        $this->deliver($payload);
    }

    /**
     * Entrega inmediata (usada por SendEmailJob).
     *
     * @param array{to: string, subject: string, template: string, data: array<string, mixed>} $payload
     */
    public function deliver(array $payload): void
    {
        $html = $this->render($payload['template'], $payload['data'], $payload['subject']);
        $text = $this->toText($html);

        self::$sent[] = ['to' => $payload['to'], 'subject' => $payload['subject'], 'template' => $payload['template'], 'data' => $payload['data']];

        if ($this->config()->mailDriver === 'smtp') {
            $this->sendSmtp($payload['to'], $payload['subject'], $html, $text);

            return;
        }

        $this->writeToLog($payload['to'], $payload['subject'], $payload['template'], $html);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function render(string $template, array $data, string $subject): string
    {
        $data += [
            'subject'     => $subject,
            'siteName'    => setting('site.name', 'YoBusco'),
            'footerText'  => setting('mail.footer_text'),
            'primary'     => setting('site.primary_color', '#FF8800'),
            'baseUrl'     => rtrim(base_url(), '/'),
            'url'         => rtrim(base_url(), '/'),   // las plantillas con botón siempre tienen a dónde enlazar
        ];

        $body = view('emails/' . $template, $data, ['saveData' => false]);

        return view('emails/layout', $data + ['body' => $body], ['saveData' => false]);
    }

    private function sendSmtp(string $to, string $subject, string $html, string $text): void
    {
        $email = service('email');
        $email->setFrom((string) setting('mail.from_address', 'no-reply@yobusco.cl'), (string) setting('mail.from_name', 'YoBusco'));
        $email->setTo($to);
        $email->setSubject($subject);
        $email->setMessage($html);
        $email->setAltMessage($text);
        $email->setMailType('html');

        if (! $email->send(false)) {
            throw new \RuntimeException('No se pudo enviar el correo: ' . $email->printDebugger(['headers']));
        }
    }

    private function writeToLog(string $to, string $subject, string $template, string $html): void
    {
        try {
            $dir = WRITEPATH . 'mail' . DIRECTORY_SEPARATOR;
            if (! is_dir($dir)) {
                mkdir($dir, 0775, true);
            }

            $name = date('Ymd-His') . '-' . substr(md5(uniqid('', true)), 0, 6) . '-' . $template . '.html';
            $meta = '<!-- To: ' . $to . ' | Subject: ' . $subject . " -->\n";
            file_put_contents($dir . $name, $meta . $html);
            log_message('info', "Email [{$template}] a {$to} guardado en writable/mail/{$name}");
        } catch (Throwable $e) {
            log_message('error', 'No se pudo registrar el email: ' . $e->getMessage());
        }
    }

    private function toText(string $html): string
    {
        $text = preg_replace('/<(style|script)\b[^>]*>.*?<\/\1>/is', '', $html) ?? $html;
        $text = preg_replace('/<br\s*\/?>|<\/p>|<\/h\d>|<\/tr>/i', "\n", $text) ?? $text;

        return trim(html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8'));
    }

    private function config(): Platform
    {
        return $this->config ?? config(Platform::class);
    }
}
