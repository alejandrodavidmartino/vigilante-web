<?php

declare(strict_types=1);

namespace Vigilante\Notify;

use PHPMailer\PHPMailer\Exception as MailerException;
use PHPMailer\PHPMailer\PHPMailer;

final class EmailNotifier implements Notifier
{
    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly string $username,
        private readonly string $password,
        private readonly string $encryption, // tls, ssl o vacío
        private readonly string $fromAddress,
        private readonly string $fromName = 'Vigilante web',
    ) {
    }

    public function supports(array $watch): bool
    {
        return $this->host !== '' && (bool) $watch['notify_email'] && !empty($watch['user_email']);
    }

    public function send(array $watch, Message $message): void
    {
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host = $this->host;
            $mail->Port = $this->port;
            $mail->CharSet = PHPMailer::CHARSET_UTF8;
            if ($this->username !== '') {
                $mail->SMTPAuth = true;
                $mail->Username = $this->username;
                $mail->Password = $this->password;
            }
            $mail->SMTPSecure = match ($this->encryption) {
                'ssl' => PHPMailer::ENCRYPTION_SMTPS,
                'tls' => PHPMailer::ENCRYPTION_STARTTLS,
                default => '',
            };
            $mail->SMTPAutoTLS = $this->encryption !== '';
            $mail->setFrom($this->fromAddress, $this->fromName);
            $mail->addAddress((string) $watch['user_email']);
            $mail->Subject = $message->subject;
            $mail->isHTML(true);
            $mail->Body = self::html($message);
            $mail->AltBody = $message->text . "\n\n" . $message->link;
            $mail->send();
        } catch (MailerException $e) {
            throw new NotificationFailed('Email: ' . $e->getMessage(), 0, $e);
        }
    }

    private static function html(Message $message): string
    {
        $lines = '';
        foreach (explode("\n", $message->text) as $line) {
            $style = match (true) {
                str_starts_with($line, '+ ') => 'background:#e6ffec;color:#116329',
                str_starts_with($line, '- ') => 'background:#ffebe9;color:#a40e26',
                default => 'color:#444',
            };
            $lines .= sprintf('<div style="%s;padding:1px 6px">%s</div>', $style, htmlspecialchars($line, ENT_QUOTES, 'UTF-8') ?: '&nbsp;');
        }

        return sprintf(
            '<div style="font-family:system-ui,sans-serif"><h2 style="font-size:18px">%s</h2>'
            . '<div style="font-family:ui-monospace,Consolas,monospace;font-size:13px;white-space:pre-wrap">%s</div>'
            . '<p><a href="%s">Ver el cambio completo</a></p></div>',
            htmlspecialchars($message->subject, ENT_QUOTES, 'UTF-8'),
            $lines,
            htmlspecialchars($message->link, ENT_QUOTES, 'UTF-8')
        );
    }
}
