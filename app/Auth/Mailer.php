<?php
declare(strict_types=1);
namespace Veltron\Auth;

final class Mailer
{
    public function send(string $to, string $subject, string $html, string $text): bool
    {
        $from = getenv('MAIL_FROM_ADDRESS') ?: '';
        $name = getenv('MAIL_FROM_NAME') ?: 'Veltron Digital';
        if ($from === '' || !filter_var($from, FILTER_VALIDATE_EMAIL) || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            error_log('Veltron mail not configured; message not sent.');
            return false;
        }
        $boundary = '=_veltron_' . bin2hex(random_bytes(12));
        $headers = [
            'MIME-Version: 1.0',
            'From: ' . sprintf('"%s" <%s>', addcslashes($name, '"\\'), $from),
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        ];
        $body = "--{$boundary}\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n{$text}\r\n";
        $body .= "--{$boundary}\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n{$html}\r\n";
        $body .= "--{$boundary}--";
        return mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, implode("\r\n", $headers));
    }
}
