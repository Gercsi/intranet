<?php

declare(strict_types=1);

namespace Intranet\Core\Mail;

use RuntimeException;

final class SmtpTransport
{
    /** @var resource|null */
    private $socket = null;

    public function __construct(private readonly MailConfiguration $config) {}

    public function testConnection(): void
    {
        $this->connect();
        try {
            $this->command('QUIT', [221]);
        } finally {
            $this->close();
        }
    }

    public function send(string $to, string $recipientName, string $subject, string $html, string $text): void
    {
        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) { throw new RuntimeException('Érvénytelen címzett e-mail cím.'); }
        foreach ([$to, $recipientName, $subject, $this->config->fromAddress, $this->config->fromName] as $header) {
            if (preg_match('/[\r\n]/', $header) === 1) { throw new RuntimeException('Tiltott sortörés az e-mail fejlécben.'); }
        }
        $this->connect();
        try {
            $this->command('MAIL FROM:<' . $this->config->fromAddress . '>', [250]);
            $this->command('RCPT TO:<' . $to . '>', [250, 251]);
            $this->command('DATA', [354]);
            $boundary = '=_ace_' . bin2hex(random_bytes(12));
            $headers = [
                'Date: ' . gmdate('D, d M Y H:i:s') . ' +0000',
                'From: ' . $this->encodedName($this->config->fromName) . ' <' . $this->config->fromAddress . '>',
                'To: ' . ($recipientName !== '' ? $this->encodedName($recipientName) . ' ' : '') . '<' . $to . '>',
                'Subject: ' . $this->encodedName($subject),
                'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $this->domain() . '>',
                'MIME-Version: 1.0',
                'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
            ];
            $message = implode("\r\n", $headers) . "\r\n\r\n"
                . '--' . $boundary . "\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($text), 76, "\r\n")
                . '--' . $boundary . "\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($html), 76, "\r\n")
                . '--' . $boundary . "--\r\n";
            $message = preg_replace('/^\./m', '..', $message) ?? $message;
            fwrite($this->socket, $message . ".\r\n");
            $this->expect([250]);
            $this->command('QUIT', [221]);
        } finally {
            $this->close();
        }
    }

    private function connect(): void
    {
        if (!$this->config->configured()) { throw new RuntimeException('Az SMTP nincs konfigurálva.'); }
        $scheme = $this->config->encryption === 'ssl' ? 'ssl://' : 'tcp://';
        $errno = 0; $error = '';
        $this->socket = @stream_socket_client($scheme . $this->config->host . ':' . $this->config->port, $errno, $error, $this->config->timeout, STREAM_CLIENT_CONNECT);
        if (!is_resource($this->socket)) { throw new RuntimeException('SMTP kapcsolat sikertelen (' . $errno . ').'); }
        stream_set_timeout($this->socket, $this->config->timeout);
        $this->expect([220]);
        $this->command('EHLO ' . $this->domain(), [250]);
        if ($this->config->encryption === 'tls') {
            $this->command('STARTTLS', [220]);
            if (@stream_socket_enable_crypto($this->socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
                throw new RuntimeException('SMTP TLS kapcsolat nem hozható létre.');
            }
            $this->command('EHLO ' . $this->domain(), [250]);
        }
        if ($this->config->username !== '') {
            $this->command('AUTH LOGIN', [334]);
            $this->command(base64_encode($this->config->username), [334]);
            $this->command(base64_encode($this->config->password), [235]);
        }
    }

    /** @param list<int> $codes */
    private function command(string $command, array $codes): string
    {
        if (!is_resource($this->socket)) { throw new RuntimeException('Nincs SMTP kapcsolat.'); }
        fwrite($this->socket, $command . "\r\n");
        return $this->expect($codes);
    }

    /** @param list<int> $codes */
    private function expect(array $codes): string
    {
        $response = '';
        do {
            $line = fgets($this->socket, 8192);
            if ($line === false) { throw new RuntimeException('Az SMTP szerver nem válaszolt.'); }
            $response .= $line;
        } while (strlen($line) >= 4 && $line[3] === '-');
        $code = (int) substr($response, 0, 3);
        if (!in_array($code, $codes, true)) { throw new RuntimeException('SMTP hiba (' . $code . ').'); }
        return $response;
    }

    private function close(): void { if (is_resource($this->socket)) { fclose($this->socket); } $this->socket = null; }
    private function domain(): string { return preg_replace('/[^a-z0-9.-]/i', '', parse_url('http://' . $this->config->host, PHP_URL_HOST) ?: 'localhost') ?: 'localhost'; }
    private function encodedName(string $value): string { return '=?UTF-8?B?' . base64_encode($value) . '?='; }
}
